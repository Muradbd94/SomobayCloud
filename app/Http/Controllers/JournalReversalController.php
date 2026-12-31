<?php

namespace App\Http\Controllers;

use App\Actions\PostJournal;
use App\Actions\ReverseJournal;
use App\Models\Society;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class JournalReversalController extends Controller
{
    private const ERRORS = [
        'The journal entry was not found.' => 'not_found',
        'A reversal cannot be dated in the future.' => 'future',
        'A reversal cannot be dated before the original entry.' => 'before_original',
        'A reversal request for this entry is already pending.' => 'pending',
        'A reversal entry cannot itself be reversed. Post a new entry instead.' => 'is_reversal',
        'This entry has already been reversed.' => 'reversed',
        'This entry belongs to a workflow record and must be corrected there.' => 'workflow',
        'An open accounting period is required.' => 'period',
        'The posting would create a negative cash balance.' => 'negative_cash',
    ];

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $canRequest = $actor->hasPermission(ReverseJournal::REQUEST);
        $canReview = $actor->hasPermission(ReverseJournal::REVIEW);
        abort_unless($canRequest || $canReview, 403);
        $society = $this->society();
        $canApprove = $canReview && $actor->hasPermission(PostJournal::PERMISSION);

        $requests = DB::table('journal_reversal_requests as request')
            ->join('journal_entries as entry', 'entry.id', '=', 'request.journal_entry_id')
            ->join('users as requester', 'requester.id', '=', 'request.requested_by')
            ->leftJoin('users as reviewer', 'reviewer.id', '=', 'request.reviewed_by')
            ->where('request.society_id', $society->id)->latest('request.id')
            ->paginate(20, ['request.*', 'entry.source_reference', 'entry.effective_on as original_on',
                'requester.name as requester_name', 'reviewer.name as reviewer_name']);
        $lines = $this->lines($requests->pluck('journal_entry_id'));

        return Inertia::render('accounting/reversals', [
            'copy' => __('journal-reversals'),
            'canRequest' => $canRequest,
            'today' => now()->toDateString(),
            'recent' => $canRequest ? DB::table('journal_entries as entry')
                ->leftJoin('journal_entries as reversal', 'reversal.reverses_journal_entry_id', '=', 'entry.id')
                ->where('entry.society_id', $society->id)->whereNull('entry.reverses_journal_entry_id')->whereNull('reversal.id')
                ->latest('entry.id')->limit(10)->get(['entry.source_reference', 'entry.effective_on'])
                ->map(fn (stdClass $entry): array => ['reference' => $entry->source_reference, 'date' => $entry->effective_on]) : [],
            'requests' => $requests->through(fn (stdClass $row): array => [
                'id' => $row->id,
                'reference' => $row->source_reference,
                'originalOn' => $row->original_on,
                'date' => $row->effective_on,
                'reason' => $row->reason,
                'requester' => $row->requester_name,
                'reviewer' => $row->reviewer_name,
                'decision' => $row->decision_reference,
                'approved' => $row->approved === null ? null : (bool) $row->approved,
                'lines' => $lines->get($row->journal_entry_id, collect())->values(),
                'canReview' => $canReview && $row->reviewed_at === null && (int) $row->requested_by !== $actor->id,
                'canApprove' => $canApprove,
            ]),
        ]);
    }

    public function store(Request $request, ReverseJournal $reversals): RedirectResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:100'],
            'date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $this->attempt(fn () => $reversals->request($this->society(), $request->user(), $data['reference'],
            CarbonImmutable::parse($data['date']), $data['reason']), 'reference');

        return to_route('journal-reversals.index');
    }

    public function review(Request $request, int $reversal, ReverseJournal $reversals): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'boolean'], 'decision' => ['required', 'string', 'max:255']]);
        $this->attempt(fn () => $reversals->review($this->society(), $request->user(), $reversal,
            (bool) $data['approved'], $data['decision']), 'approved');

        return to_route('journal-reversals.index');
    }

    /**
     * @param  Collection<int, mixed>  $entryIds
     * @return Collection<array-key, Collection<int, array{entry: int, side: string, amount: string, account: string}>>
     */
    private function lines(Collection $entryIds): Collection
    {
        return DB::table('journal_lines as line')
            ->join('ledger_accounts as account', 'account.id', '=', 'line.ledger_account_id')
            ->whereIn('line.journal_entry_id', $entryIds)->orderByRaw("line.side = 'credit'")->orderBy('account.code')
            ->get(['line.journal_entry_id', 'line.side', 'line.amount_paisa', 'account.code', 'account.name'])
            ->map(fn (stdClass $line): array => [
                'entry' => (int) $line->journal_entry_id, 'side' => (string) $line->side, 'amount' => (string) $line->amount_paisa,
                'account' => $line->code.' · '.$line->name,
            ])->groupBy('entry');
    }

    private function attempt(callable $callback, string $field): void
    {
        try {
            $callback();
        } catch (DomainException $error) {
            $key = self::ERRORS[$error->getMessage()] ?? 'stale';

            throw ValidationException::withMessages([$field => __('journal-reversals.errors.'.$key)]);
        }
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
