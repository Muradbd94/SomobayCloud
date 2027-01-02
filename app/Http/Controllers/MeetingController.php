<?php

namespace App\Http\Controllers;

use App\Models\Society;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/**
 * Meetings, attendance, minutes and resolutions. The system records what the meeting decided; quorum and voting
 * rules come from the approved bylaws and are not enforced here. Digital voting is not provided.
 */
class MeetingController extends Controller
{
    public const PERMISSION = 'governance.manage';

    private const DIGITS = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    public function index(): Response
    {
        return Inertia::render('governance/meetings', [
            'copy' => __('governance'),
            'meetings' => DB::table('meetings')->where('society_id', $this->society()->id)->orderByDesc('scheduled_at')->orderByDesc('id')->paginate(15)
                ->through(fn (stdClass $row): array => $this->summary($row) + ['url' => route('meetings.show', $row->id), 'agenda' => $row->agenda]),
        ]);
    }

    public function show(int $meeting): Response
    {
        $row = $this->meeting($meeting);

        return Inertia::render('governance/meeting', [
            'copy' => __('governance'),
            'meeting' => $this->summary($row) + ['agenda' => $row->agenda, 'minutes' => $row->minutes],
            'attendees' => DB::table('meeting_attendances as attendance')->join('members as member', 'member.id', '=', 'attendance.member_id')
                ->join('membership_applications as application', 'application.id', '=', 'member.membership_application_id')
                ->where('attendance.meeting_id', $meeting)->orderBy('member.member_number')
                ->get(['member.member_number', 'application.name_bn'])->map(fn (stdClass $a): array => ['number' => $a->member_number, 'name' => $a->name_bn]),
            'resolutions' => DB::table('resolutions')->where('meeting_id', $meeting)->orderBy('id')->get()
                ->map(fn (stdClass $r): array => ['number' => $r->number, 'text' => $r->text, 'for' => (int) $r->votes_for,
                    'against' => (int) $r->votes_against, 'abstain' => (int) $r->votes_abstain, 'outcome' => $r->outcome]),
            'activeMembers' => DB::table('members')->where('society_id', $row->society_id)->where('status', 'active')->count(),
            'printUrl' => route('meetings.print', $meeting),
        ]);
    }

    public function print(int $meeting): HttpResponse
    {
        $row = $this->meeting($meeting);
        $society = $this->society();

        return response()->view('governance.minutes-print', [
            'meeting' => $row,
            'societyName' => app()->isLocale('en') ? ($society->name_en ?? $society->name_bn) : $society->name_bn,
            'attendees' => DB::table('meeting_attendances as attendance')->join('members as member', 'member.id', '=', 'attendance.member_id')
                ->join('membership_applications as application', 'application.id', '=', 'member.membership_application_id')
                ->where('attendance.meeting_id', $meeting)->orderBy('member.member_number')->get(['member.member_number', 'application.name_bn'])->all(),
            'resolutions' => DB::table('resolutions')->where('meeting_id', $meeting)->orderBy('id')->get()->all(),
            'activeMembers' => DB::table('members')->where('society_id', $row->society_id)->where('status', 'active')->count(),
        ], headers: ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    public function store(Request $request): RedirectResponse
    {
        $id = DB::table('meetings')->insertGetId($this->meetingDetails($request) + [
            'society_id' => $this->society()->id, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return to_route('meetings.show', $id);
    }

    public function update(Request $request, int $meeting): RedirectResponse
    {
        $data = $this->meetingDetails($request);
        $row = $this->meeting($meeting);
        $changed = DB::table('meetings')->where('id', $row->id)->where('status', 'scheduled')
            ->update($data + ['updated_at' => now()]);
        abort_if($changed === 0 && $this->meeting($meeting)->status !== 'scheduled', 409);

        return back();
    }

    /** @return array<string, mixed> */
    private function meetingDetails(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['general', 'special', 'executive'])],
            'title' => ['required', 'string', 'max:255'],
            'scheduled_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'venue' => ['required', 'string', 'max:255'],
            'agenda' => ['required', 'string', 'max:5000'],
        ]);

        return [
            'kind' => $data['kind'], 'title' => trim($data['title']),
            'scheduled_at' => CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['scheduled_at']), 'venue' => trim($data['venue']),
            'agenda' => trim($data['agenda']),
        ];
    }

    public function attendance(Request $request, int $meeting): RedirectResponse
    {
        $row = $this->meeting($meeting);
        $data = $request->validate(['members' => ['required', 'string', 'max:20000']]);
        $numbers = array_values(array_unique(array_filter(array_map(fn (string $n): string => strtoupper(trim($n)),
            preg_split('/[\s,]+/', strtr($data['members'], self::DIGITS)) ?: []))));
        $members = DB::table('members')->where('society_id', $row->society_id)->whereIn('member_number', $numbers)->pluck('id', 'member_number');
        $unknown = array_diff($numbers, $members->keys()->all());
        if ($unknown !== []) {
            throw ValidationException::withMessages(['members' => __('governance.unknown_members', ['numbers' => implode(', ', $unknown)])]);
        }
        DB::table('meeting_attendances')->insertOrIgnore($members->values()->map(fn ($id): array => [
            'meeting_id' => $meeting, 'member_id' => (int) $id, 'recorded_by' => $request->user()->id, 'recorded_at' => now(),
        ])->all());

        return to_route('meetings.show', $meeting);
    }

    public function minutes(Request $request, int $meeting): RedirectResponse
    {
        $row = $this->meeting($meeting);
        $data = $request->validate(['status' => ['required', Rule::in(['held', 'cancelled'])], 'minutes' => ['required_if:status,held', 'nullable', 'string', 'max:20000']]);
        $changed = DB::table('meetings')->where('id', $row->id)->where('status', 'scheduled')->update([
            'status' => $data['status'], 'minutes' => $data['minutes'] ?? null, 'minutes_recorded_by' => $request->user()->id, 'updated_at' => now(),
        ]);
        abort_unless($changed === 1, 409);

        return to_route('meetings.show', $meeting);
    }

    public function resolution(Request $request, int $meeting): RedirectResponse
    {
        $row = $this->meeting($meeting);
        abort_unless($row->status === 'held', 409);
        foreach (['for', 'against', 'abstain'] as $field) {
            $request->merge([$field => strtr((string) $request->input($field, ''), self::DIGITS)]);
        }
        $data = $request->validate([
            'text' => ['required', 'string', 'max:5000'],
            'for' => ['required', 'integer', 'min:0', 'max:100000'],
            'against' => ['required', 'integer', 'min:0', 'max:100000'],
            'abstain' => ['required', 'integer', 'min:0', 'max:100000'],
            'outcome' => ['required', Rule::in(['passed', 'rejected'])],
        ]);
        DB::transaction(function () use ($row, $meeting, $data, $request): void {
            DB::table('meetings')->where('id', $meeting)->lockForUpdate()->first();
            $year = CarbonImmutable::parse($row->scheduled_at)->format('Y');
            $count = DB::table('resolutions')->where('number', 'like', "R-{$year}-%")->lockForUpdate()->count();
            DB::table('resolutions')->insert([
                'meeting_id' => $meeting, 'number' => sprintf('R-%s-%03d', $year, $count + 1), 'text' => trim($data['text']),
                'votes_for' => (int) $data['for'], 'votes_against' => (int) $data['against'], 'votes_abstain' => (int) $data['abstain'],
                'outcome' => $data['outcome'], 'recorded_by' => $request->user()->id, 'recorded_at' => now(),
            ]);
        });

        return to_route('meetings.show', $meeting);
    }

    /** @return list<array{title: string, kind: string, scheduledAt: string, venue: string, status: string}> */
    public static function upcomingFor(int $societyId): array
    {
        return array_values(DB::table('meetings')->where('society_id', $societyId)->where('status', 'scheduled')->where('scheduled_at', '>=', now())
            ->orderBy('scheduled_at')->limit(5)->get()
            ->map(fn (stdClass $row): array => ['title' => (string) $row->title, 'kind' => (string) $row->kind,
                'scheduledAt' => substr((string) $row->scheduled_at, 0, 16), 'venue' => (string) $row->venue, 'status' => (string) $row->status])->all());
    }

    /** @return array{id: int, title: string, kind: string, scheduledAt: string, venue: string, status: string} */
    private function summary(stdClass $row): array
    {
        return ['id' => (int) $row->id, 'title' => (string) $row->title, 'kind' => (string) $row->kind,
            'scheduledAt' => substr((string) $row->scheduled_at, 0, 16), 'venue' => (string) $row->venue, 'status' => (string) $row->status];
    }

    private function meeting(int $id): stdClass
    {
        $row = DB::table('meetings')->where('society_id', $this->society()->id)->where('id', $id)->first();
        abort_if($row === null, 404);

        return $row;
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
