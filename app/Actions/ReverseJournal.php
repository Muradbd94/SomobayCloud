<?php

namespace App\Actions;

use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Corrects a posted journal entry with a linked, opposite entry. The original is never changed.
 */
class ReverseJournal
{
    public const REQUEST = 'accounting.reversals.request';

    public const REVIEW = 'accounting.reversals.review';

    /** Operational records whose subledgers must be corrected through their own workflows. */
    private const WORKFLOW_SOURCES = [
        'investment_disbursements', 'investment_principal_movements', 'receipts', 'share_transactions',
        'contribution_allocations', 'savings_transactions', 'member_advance_movements', 'year_end_closings',
        'dividend_declarations', 'dividend_settlements', 'profit_appropriations',
    ];

    public function __construct(private PostJournal $journal) {}

    public function request(Society $society, User $actor, string $sourceReference, CarbonImmutable $date, string $reason): int
    {
        $this->authorize($actor, self::REQUEST);
        $reason = $this->text($reason);
        if ($date->greaterThan(now()->startOfDay())) {
            throw new DomainException('A reversal cannot be dated in the future.');
        }

        return DB::transaction(function () use ($society, $actor, $sourceReference, $date, $reason): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $entry = DB::table('journal_entries')->where('society_id', $society->id)
                ->where('source_reference', strtolower(trim($sourceReference)))->lockForUpdate()->first();
            if ($entry === null) {
                throw new DomainException('The journal entry was not found.');
            }
            $this->assertReversible((int) $entry->id, $entry->reverses_journal_entry_id);
            if ($date->toDateString() < $entry->effective_on) {
                throw new DomainException('A reversal cannot be dated before the original entry.');
            }
            if (DB::table('journal_reversal_requests')->where('journal_entry_id', $entry->id)->whereNull('reviewed_at')->exists()) {
                throw new DomainException('A reversal request for this entry is already pending.');
            }

            return DB::table('journal_reversal_requests')->insertGetId([
                'society_id' => $society->id,
                'journal_entry_id' => $entry->id,
                'effective_on' => $date->toDateString(),
                'reason' => $reason,
                'requested_by' => $actor->id,
                'requested_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function review(Society $society, User $actor, int $requestId, bool $approved, string $decision): ?int
    {
        $this->authorize($actor, self::REVIEW);
        if ($approved && ! $actor->hasPermission(PostJournal::PERMISSION)) {
            throw new AuthorizationException;
        }
        $decision = $this->text($decision);

        return DB::transaction(function () use ($society, $actor, $requestId, $approved, $decision): ?int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $request = DB::table('journal_reversal_requests')->where('society_id', $society->id)
                ->where('id', $requestId)->lockForUpdate()->first();
            if ($request === null || $request->reviewed_at !== null) {
                throw new DomainException('This reversal request has already been decided.');
            }
            if ((int) $request->requested_by === $actor->id) {
                throw new AuthorizationException;
            }

            $reversal = null;
            if ($approved) {
                $entry = DB::table('journal_entries')->where('id', $request->journal_entry_id)->lockForUpdate()->first();
                $this->assertReversible((int) $entry->id, $entry->reverses_journal_entry_id);
                $lines = [];
                foreach (DB::table('journal_lines')->where('journal_entry_id', $entry->id)->get() as $line) {
                    $lines[] = [
                        'ledger_account_id' => (int) $line->ledger_account_id,
                        'side' => $line->side === 'debit' ? 'credit' : 'debit',
                        'amount_paisa' => (int) $line->amount_paisa,
                    ];
                }
                $reversal = $this->journal->handle(
                    $society, $actor, CarbonImmutable::parse($request->effective_on), 'reversal:'.$entry->id, $lines,
                    $entry->investment_project_id === null ? null : (int) $entry->investment_project_id, (int) $entry->id,
                );
            }

            DB::table('journal_reversal_requests')->where('id', $requestId)->update([
                'approved' => $approved,
                'reviewed_by' => $actor->id,
                'decision_reference' => $decision,
                'reviewed_at' => now(),
                'reversal_entry_id' => $reversal,
            ]);

            return $reversal;
        }, attempts: 3);
    }

    private function assertReversible(int $entryId, mixed $reverses): void
    {
        if ($reverses !== null) {
            throw new DomainException('A reversal entry cannot itself be reversed. Post a new entry instead.');
        }
        if (DB::table('journal_entries')->where('reverses_journal_entry_id', $entryId)->exists()) {
            throw new DomainException('This entry has already been reversed.');
        }
        foreach (self::WORKFLOW_SOURCES as $table) {
            if (DB::table($table)->where('journal_entry_id', $entryId)->exists()) {
                throw new DomainException('This entry belongs to a workflow record and must be corrected there.');
            }
        }
    }

    private function text(string $value): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 255) {
            throw new InvalidArgumentException('A reason of up to 255 characters is required.');
        }

        return $value;
    }

    private function authorize(User $actor, string $permission): void
    {
        if ($actor->isSuspended() || $actor->must_change_password || ! $actor->hasPermission($permission)) {
            throw new AuthorizationException;
        }
    }
}
