<?php

namespace App\Http\Controllers;

use App\Actions\PostJournal;
use App\Actions\YearEndClose;
use App\Models\Society;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use stdClass;

class YearEndCloseController extends Controller
{
    private const ERRORS = [
        'Choose the last day of a fiscal year.' => 'year_end',
        'A fiscal year can be closed only after it ends.' => 'not_ended',
        'Choose an active equity account for retained earnings.' => 'account',
        'This fiscal year has already been closed.' => 'closed',
        'A closing request for this year is already pending.' => 'pending',
        'Close every earlier month of the fiscal year first.' => 'months_open',
        'There are no income or expense balances to close.' => 'nothing',
        'An open accounting period is required.' => 'period',
    ];

    public function index(Request $request, YearEndClose $close): Response
    {
        $actor = $request->user();
        $canRequest = $actor->hasPermission(YearEndClose::REQUEST);
        $canReview = $actor->hasPermission(YearEndClose::REVIEW);
        abort_unless($canRequest || $canReview, 403);
        $society = $this->society();
        $english = app()->isLocale('en');
        $latest = YearEndClose::fiscalYear($society, now()->toImmutable());
        $years = [];
        for ($year = $latest['start']->subYear(), $i = 0; $i < 3; $year = $year->subYear(), $i++) {
            $range = YearEndClose::fiscalYear($society, $year->addYear()->subDay());
            $results = $close->results($society, $range['start'], $range['end']);
            $years[] = ['end' => $range['end']->toDateString(), 'start' => $range['start']->toDateString(),
                'net' => (string) -array_sum(array_column($results, 'balance'))];
        }

        return Inertia::render('accounting/year-end', [
            'copy' => __('year-end'),
            'canRequest' => $canRequest,
            'canApprove' => $actor->hasPermission(PostJournal::PERMISSION),
            'years' => $years,
            'accounts' => DB::table('ledger_accounts')->where('society_id', $society->id)->where('type', 'equity')->where('is_active', true)
                ->orderBy('code')->get()->map(fn (stdClass $a): array => ['id' => (int) $a->id, 'name' => $a->code.' · '.($english ? ($a->name_en ?? $a->name) : $a->name)]),
            'closings' => DB::table('year_end_closings as closing')->join('users as requester', 'requester.id', '=', 'closing.requested_by')
                ->leftJoin('users as reviewer', 'reviewer.id', '=', 'closing.reviewed_by')
                ->where('closing.society_id', $society->id)->latest('closing.id')->limit(20)
                ->get(['closing.*', 'requester.name as requester_name', 'reviewer.name as reviewer_name'])
                ->map(fn (stdClass $row): array => [
                    'id' => (int) $row->id, 'start' => $row->fiscal_year_start, 'end' => $row->fiscal_year_end, 'reason' => $row->reason,
                    'requester' => $row->requester_name, 'reviewer' => $row->reviewer_name, 'decision' => $row->decision_reference,
                    'approved' => $row->approved === null ? null : (bool) $row->approved,
                    'canReview' => $canReview && $row->reviewed_at === null && (int) $row->requested_by !== $actor->id,
                ]),
        ]);
    }

    public function store(Request $request, YearEndClose $close): RedirectResponse
    {
        $data = $request->validate([
            'year_end' => ['required', 'date_format:Y-m-d'],
            'account' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $this->attempt(fn () => $close->request($this->society(), $request->user(), CarbonImmutable::parse($data['year_end']), (int) $data['account'], $data['reason']), 'year_end');

        return to_route('year-end.index');
    }

    public function review(Request $request, int $closing, YearEndClose $close): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'boolean'], 'decision' => ['required', 'string', 'max:255']]);
        $this->attempt(fn () => $close->review($this->society(), $request->user(), $closing, (bool) $data['approved'], $data['decision']), 'approved');

        return to_route('year-end.index');
    }

    private function attempt(callable $callback, string $field): void
    {
        try {
            $callback();
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([$field => __('year-end.errors.stale')]);
        } catch (DomainException $error) {
            throw ValidationException::withMessages([$field => __('year-end.errors.'.(self::ERRORS[$error->getMessage()] ?? 'stale'))]);
        }
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
