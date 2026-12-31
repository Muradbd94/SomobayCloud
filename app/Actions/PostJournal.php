<?php

namespace App\Actions;

use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PostJournal
{
    public const PERMISSION = 'accounting.post';

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    public function handle(Society $society, User $actor, CarbonImmutable $effectiveDate, string $sourceReference, array $lines, ?int $projectId = null, ?int $reversesEntryId = null, bool $closing = false): int
    {
        if ($actor->isSuspended() || $actor->must_change_password || ! $actor->hasPermission(self::PERMISSION)) {
            throw new AuthorizationException;
        }

        $reference = strtolower(trim($sourceReference));
        if (! preg_match('/\A[a-z0-9][a-z0-9:._-]{0,99}\z/', $reference)) {
            throw new InvalidArgumentException('A valid journal source reference is required.');
        }

        $lines = $this->balancedLines($lines);
        $date = $effectiveDate->toDateString();
        $month = $effectiveDate->startOfMonth()->toDateString();
        // Keep the original fingerprint for entries posted before project attribution existed.
        $payload = $projectId === null ? [$date, $lines] : [$date, $lines, $projectId];
        if ($reversesEntryId !== null) {
            $payload = [$date, $lines, $projectId, 'reverses' => $reversesEntryId];
        }
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($society, $actor, $lines, $date, $month, $reference, $hash, $projectId, $reversesEntryId, $closing): int {
            // Serialize posts for one society, including checks on cash affected by backdated entries.
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();

            $existing = DB::table('journal_entries')->where('society_id', $society->id)
                ->where('source_reference', $reference)->lockForUpdate()->first();
            if ($existing !== null) {
                if ($existing->payload_hash !== $hash) {
                    throw new DomainException('This source reference already belongs to a different journal entry.');
                }

                return (int) $existing->id;
            }

            if ($projectId !== null && ! DB::table('investment_projects')->where('society_id', $society->id)
                ->where('id', $projectId)->lockForUpdate()->first()) {
                throw new DomainException('The project must belong to this society.');
            }

            if ($reversesEntryId !== null && ! DB::table('journal_entries')->where('society_id', $society->id)
                ->where('id', $reversesEntryId)->whereNull('reverses_journal_entry_id')->lockForUpdate()->exists()) {
                throw new DomainException('A reversal must target an original entry in this society.');
            }

            $period = DB::table('accounting_periods')->where('society_id', $society->id)
                ->where('month_start', $month)->lockForUpdate()->first();
            if ($period === null || $period->status !== 'open') {
                throw new DomainException('An open accounting period is required.');
            }

            $accounts = DB::table('ledger_accounts')->where('society_id', $society->id)
                ->where('is_active', true)->whereIn('id', array_column($lines, 'ledger_account_id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($accounts->count() !== count($lines)) {
                throw new DomainException('Every line requires an active account belonging to this society.');
            }

            foreach ($lines as $line) {
                $account = $accounts->get($line['ledger_account_id']);
                if ($account->enforce_nonnegative_balance) {
                    $change = $line['side'] === 'debit' ? $line['amount_paisa'] : -$line['amount_paisa'];
                    $this->checkCashBalance($line['ledger_account_id'], $date, $change);
                }
            }

            $entryId = DB::table('journal_entries')->insertGetId([
                'society_id' => $society->id,
                'accounting_period_id' => $period->id,
                'investment_project_id' => $projectId,
                'reverses_journal_entry_id' => $reversesEntryId,
                'is_closing' => $closing,
                'posted_by' => $actor->id,
                'source_reference' => $reference,
                'payload_hash' => $hash,
                'effective_on' => $date,
                'posted_at' => now(),
            ]);
            DB::table('journal_lines')->insert(array_map(
                fn (array $line): array => [...$line, 'journal_entry_id' => $entryId],
                $lines,
            ));

            return $entryId;
        }, attempts: 3);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array{ledger_account_id: int, side: 'debit'|'credit', amount_paisa: int}>
     */
    private function balancedLines(array $lines): array
    {
        if (count($lines) < 2 || count($lines) > 1000) {
            throw new InvalidArgumentException('A journal entry must contain between 2 and 1000 lines.');
        }

        $amounts = ['debit' => 0, 'credit' => 0];
        $byAccount = [];
        foreach ($lines as $line) {
            $account = $line['ledger_account_id'] ?? null;
            $side = $line['side'] ?? null;
            $amount = $line['amount_paisa'] ?? null;
            if (! is_int($account) || $account < 1 || isset($byAccount[$account])
                || ($side !== 'debit' && $side !== 'credit')
                || ! is_int($amount) || $amount <= 0 || $amount > 1_000_000_000_000) {
                throw new InvalidArgumentException('Journal lines require distinct accounts and positive whole-paisa amounts.');
            }
            $byAccount[$account] = ['ledger_account_id' => $account, 'side' => $side, 'amount_paisa' => $amount];
            $amounts[$side] += $amount;
        }

        if ($amounts['debit'] !== $amounts['credit']) {
            throw new InvalidArgumentException('Journal debits and credits must balance.');
        }

        ksort($byAccount, SORT_NUMERIC);

        return array_values($byAccount);
    }

    private function checkCashBalance(int $account, string $date, int $change): void
    {
        $entries = DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('ledger_account_id', $account)
            ->orderBy('effective_on')->lockForUpdate()
            ->get(['effective_on', 'side', 'amount_paisa']);

        $dailyTotals = [];
        foreach ($entries as $entry) {
            $amount = (int) $entry->amount_paisa;
            $dailyTotals[$entry->effective_on] = ($dailyTotals[$entry->effective_on] ?? 0)
                + ($entry->side === 'debit' ? $amount : -$amount);
        }
        $dailyTotals[$date] = ($dailyTotals[$date] ?? 0) + $change;
        ksort($dailyTotals);

        $balance = 0;
        foreach ($dailyTotals as $net) {
            $balance += $net;
            if ($balance < 0) {
                throw new DomainException('The posting would create a negative cash balance.');
            }
        }

    }
}
