<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\Society;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class NoticeController extends Controller
{
    public const PERMISSION = 'notices.publish';

    public const CATEGORIES = ['general', 'meeting', 'contribution', 'investment', 'report', 'individual'];

    public function index(): Response
    {
        $society = $this->society();

        return Inertia::render('notices/index', [
            'copy' => __('notices'),
            'categories' => self::CATEGORIES,
            'notices' => DB::table('notices as notice')->leftJoin('members as member', 'member.id', '=', 'notice.member_id')
                ->join('users as publisher', 'publisher.id', '=', 'notice.published_by')
                ->where('notice.society_id', $society->id)->latest('notice.id')->paginate(20)
                ->through(fn (stdClass $row): array => $this->present($row) + [
                    'member' => $row->member_number, 'publisher' => $row->name, 'withdrawn' => $row->withdrawn_at !== null,
                    'title_bn' => $row->title_bn, 'title_en' => $row->title_en, 'body_bn' => $row->body_bn, 'body_en' => $row->body_en,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $society = $this->society();
        DB::table('notices')->insert($this->content($request, $society) + [
            'society_id' => $society->id, 'published_by' => $request->user()->id, 'published_at' => now(),
        ]);

        return to_route('notices.index');
    }

    public function update(Request $request, int $notice): RedirectResponse
    {
        $society = $this->society();
        $data = $this->content($request, $society);
        DB::transaction(function () use ($society, $notice, $data): void {
            $query = DB::table('notices')->where('society_id', $society->id)->where('id', $notice);
            $record = $query->lockForUpdate()->first();
            abort_if($record === null, 404);
            abort_if($record->withdrawn_at !== null, 409);
            $query->update($data);
        });

        return back();
    }

    /** @return array<string, mixed> */
    private function content(Request $request, Society $society): array
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(self::CATEGORIES)],
            'member' => ['nullable', 'required_if:category,individual', 'string', 'max:64'],
            'title_bn' => ['required', 'string', 'max:255'],
            'title_en' => ['nullable', 'string', 'max:255'],
            'body_bn' => ['required', 'string', 'max:5000'],
            'body_en' => ['nullable', 'string', 'max:5000'],
        ]);
        $member = null;
        if ($data['category'] === 'individual') {
            $member = Member::query()->where('society_id', $society->id)->where('member_number', strtoupper(trim((string) $data['member'])))->value('id');
            if ($member === null) {
                throw ValidationException::withMessages(['member' => __('notices.member_not_found')]);
            }
        }

        return [
            'category' => $data['category'], 'member_id' => $member,
            'title_bn' => trim($data['title_bn']), 'title_en' => $data['title_en'] ?? null,
            'body_bn' => trim($data['body_bn']), 'body_en' => $data['body_en'] ?? null,
        ];
    }

    public function withdraw(int $notice): RedirectResponse
    {
        DB::table('notices')->where('society_id', $this->society()->id)->where('id', $notice)->whereNull('withdrawn_at')->update(['withdrawn_at' => now()]);

        return to_route('notices.index');
    }

    /** Notices a member may see: general notices and those addressed to the member, newest first. */
    /** @return list<array{id: int, category: string, title: string, body: string, date: string}> */
    public static function forMember(Member $member): array
    {
        $rows = DB::table('notices')->where('society_id', $member->society_id)->whereNull('withdrawn_at')
            ->where(fn ($query) => $query->whereNull('member_id')->orWhere('member_id', $member->getKey()))
            ->latest('published_at')->latest('id')->limit(20)->get()->map(fn (stdClass $row): array => (new self)->present($row))->all();

        return array_values($rows);
    }

    /** @return array{id: int, category: string, title: string, body: string, date: string} */
    private function present(stdClass $row): array
    {
        $english = app()->isLocale('en');

        return [
            'id' => (int) $row->id, 'category' => (string) $row->category,
            'title' => (string) ($english ? ($row->title_en ?? $row->title_bn) : $row->title_bn),
            'body' => (string) ($english ? ($row->body_en ?? $row->body_bn) : $row->body_bn),
            'date' => substr((string) $row->published_at, 0, 10),
        ];
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
