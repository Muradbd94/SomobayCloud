<?php

namespace App\Actions;

use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FundingReconciliation
{
    public const PROPOSE = 'investment.funding-reconciliation.propose';

    public const REVIEW = 'investment.funding-reconciliation.review';

    public function propose(Society $society, User $actor, int $accountId, CarbonImmutable $date, int $statementPaisa, string $reference): int
    {
        $this->authorize($actor, self::PROPOSE);
        $reference = $this->reference($reference);
        if ($statementPaisa < 0 || $date->toDateString() > today()->toDateString()) {
            throw new InvalidArgumentException('A nonnegative statement balance and a current or past date are required.');
        }

        return DB::transaction(function () use ($society, $actor, $accountId, $date, $statementPaisa, $reference): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $this->account($society, $accountId);

            return DB::table('funding_reconciliations')->insertGetId([
                'ledger_account_id' => $accountId,
                'statement_on' => $date->toDateString(),
                'statement_reference' => $reference,
                'statement_paisa' => $statementPaisa,
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function decide(Society $society, User $actor, int $accountId, int $id, bool $approved, string $reference): void
    {
        $this->authorize($actor, self::REVIEW);
        $reference = $this->reference($reference);

        DB::transaction(function () use ($society, $actor, $accountId, $id, $approved, $reference): void {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $this->account($society, $accountId);
            $query = DB::table('funding_reconciliations')->where('ledger_account_id', $accountId)->where('id', $id);
            $record = (clone $query)->lockForUpdate()->firstOrFail();

            if ((int) $record->submitted_by === $actor->id) {
                throw new AuthorizationException;
            }

            if ($record->reviewed_at !== null) {
                throw new DomainException('This reconciliation already has a decision.');
            }

            if ($approved && $this->ledgerBalance($society, $accountId, $record->statement_on) !== (string) $record->statement_paisa) {
                throw new DomainException('The statement balance differs from posted ledger activity.');
            }

            $query->update([
                'approved' => $approved,
                'decision_reference' => $reference,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function verifiedBalance(Society $society, int $accountId, CarbonImmutable $date): ?string
    {
        return DB::transaction(function () use ($society, $accountId, $date): ?string {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $this->account($society, $accountId);
            $statementOn = $date->toDateString();
            $approved = DB::table('funding_reconciliations')->where('ledger_account_id', $accountId)
                ->where('statement_on', $statementOn)->where('approved', true)->latest('id')->lockForUpdate()->first();

            if ($approved === null) {
                return null;
            }

            $balance = $this->ledgerBalance($society, $accountId, $statementOn);

            return $balance === (string) $approved->statement_paisa ? $balance : null;
        }, attempts: 3);
    }

    private function ledgerBalance(Society $society, int $accountId, string $date): string
    {
        $entries = DB::table('journal_lines as line')
            ->join('journal_entries as entry', 'entry.id', '=', 'line.journal_entry_id')
            ->where('entry.society_id', $society->id)->where('line.ledger_account_id', $accountId)
            ->where('entry.effective_on', '<=', $date)->lockForUpdate()
            ->select('line.side', 'line.amount_paisa');

        // The inner locking read avoids reusing an outer transaction's older snapshot.
        $total = DB::query()->fromSub($entries, 'lines')
            ->selectRaw("COALESCE(SUM(CASE WHEN side = 'debit' THEN CAST(amount_paisa AS DECIMAL(30, 0)) ELSE -CAST(amount_paisa AS DECIMAL(30, 0)) END), 0) AS balance")
            ->firstOrFail();

        return (string) $total->balance;
    }

    private function account(Society $society, int $accountId): void
    {
        DB::table('ledger_accounts')->where('society_id', $society->id)->where('id', $accountId)
            ->where('type', 'asset')->where('is_active', true)
            ->where('enforce_nonnegative_balance', true)->lockForUpdate()->firstOrFail();
    }

    private function reference(string $reference): string
    {
        $reference = trim($reference);
        if ($reference === '' || mb_strlen($reference) > 255) {
            throw new InvalidArgumentException('A valid reference is required.');
        }

        return $reference;
    }

    private function authorize(User $actor, string $permission): void
    {
        if ($actor->isSuspended() || $actor->must_change_password || ! $actor->hasPermission($permission)) {
            throw new AuthorizationException;
        }
    }
}
