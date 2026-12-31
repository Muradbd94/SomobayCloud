<?php

namespace App\Actions;

use App\Models\Society;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;

/**
 * Independently reviewed opening balances. Only balance-sheet accounts can carry an opening balance;
 * earlier results belong in retained earnings or opening equity.
 */
class OpeningBalances
{
    public const SUBMIT = 'accounting.opening.submit';

    public const REVIEW = 'accounting.opening.review';

    public function __construct(private PostJournal $journal) {}

    /**
     * @param  list<array{ledger_account_id: int, side: string, amount_paisa: int}>  $lines
     */
    public function submit(Society $society, User $actor, CarbonImmutable $date, array $lines, string $evidence): int
    {
        $this->authorize($actor, self::SUBMIT);
        $evidence = $this->text($evidence);
        if ($date->greaterThan(now()->startOfDay())) {
            throw new DomainException('Opening balances cannot be dated in the future.');
        }
        $lines = $this->balanced($lines);

        return DB::transaction(function () use ($society, $actor, $date, $lines, $evidence): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $this->checkAccounts($society, $lines);
            if (DB::table('opening_balance_batches')->where('society_id', $society->id)->whereNull('reviewed_at')->exists()) {
                throw new DomainException('Another opening balance submission is waiting for review.');
            }
            $this->checkNoActiveOpening($society);

            $id = DB::table('opening_balance_batches')->insertGetId([
                'society_id' => $society->id,
                'effective_on' => $date->toDateString(),
                'evidence_reference' => $evidence,
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
            ]);
            DB::table('opening_balance_lines')->insert(array_map(
                fn (array $line): array => [...$line, 'opening_balance_batch_id' => $id], $lines,
            ));

            return $id;
        }, attempts: 3);
    }

    public function review(Society $society, User $actor, int $batchId, bool $approved, string $decision): ?int
    {
        $this->authorize($actor, self::REVIEW);
        if ($approved && ! $actor->hasPermission(PostJournal::PERMISSION)) {
            throw new AuthorizationException;
        }
        $decision = $this->text($decision);

        return DB::transaction(function () use ($society, $actor, $batchId, $approved, $decision): ?int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $batch = DB::table('opening_balance_batches')->where('society_id', $society->id)
                ->where('id', $batchId)->lockForUpdate()->first();
            if ($batch === null || $batch->reviewed_at !== null) {
                throw new DomainException('This opening balance submission has already been decided.');
            }
            if ((int) $batch->submitted_by === $actor->id) {
                throw new AuthorizationException;
            }

            $entry = null;
            if ($approved) {
                $entry = $this->post($society, $actor, $batch);
            }
            DB::table('opening_balance_batches')->where('id', $batchId)->update([
                'approved' => $approved,
                'reviewed_by' => $actor->id,
                'decision_reference' => $decision,
                'reviewed_at' => now(),
                'journal_entry_id' => $entry,
            ]);

            return $entry;
        }, attempts: 3);
    }

    private function post(Society $society, User $actor, stdClass $batch): int
    {
        $lines = [];
        foreach (DB::table('opening_balance_lines')->where('opening_balance_batch_id', $batch->id)->orderBy('id')->get() as $line) {
            $lines[] = ['ledger_account_id' => (int) $line->ledger_account_id, 'side' => (string) $line->side, 'amount_paisa' => (int) $line->amount_paisa];
        }
        $this->checkAccounts($society, $lines);
        $this->checkNoActiveOpening($society);
        // Opening balances must precede all other activity so no earlier result is counted twice.
        if (DB::table('journal_entries')->where('society_id', $society->id)->where('effective_on', '<', $batch->effective_on)->exists()) {
            throw new DomainException('Opening balances must be dated on or before the earliest posted entry.');
        }

        return $this->journal->handle($society, $actor, CarbonImmutable::parse($batch->effective_on), 'opening:'.$batch->id, $lines);
    }

    private function checkNoActiveOpening(Society $society): void
    {
        $active = DB::table('opening_balance_batches as batch')
            ->leftJoin('journal_entries as reversal', 'reversal.reverses_journal_entry_id', '=', 'batch.journal_entry_id')
            ->where('batch.society_id', $society->id)->whereNotNull('batch.journal_entry_id')->whereNull('reversal.id')->exists();
        if ($active) {
            throw new DomainException('Opening balances are already posted. Reverse them before posting a replacement.');
        }
    }

    /** @param list<array{ledger_account_id: int, side: string, amount_paisa: int}> $lines */
    private function checkAccounts(Society $society, array $lines): void
    {
        $count = DB::table('ledger_accounts')->where('society_id', $society->id)->where('is_active', true)
            ->whereIn('type', ['asset', 'liability', 'equity'])->whereIn('id', array_column($lines, 'ledger_account_id'))->count();
        if ($count !== count($lines)) {
            throw new DomainException('Opening balances require active asset, liability or equity accounts.');
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array{ledger_account_id: int, side: string, amount_paisa: int}>
     */
    private function balanced(array $lines): array
    {
        if (count($lines) < 2 || count($lines) > 1000) {
            throw new InvalidArgumentException('Opening balances need between 2 and 1000 lines.');
        }
        $seen = [];
        $totals = ['debit' => 0, 'credit' => 0];
        $clean = [];
        foreach ($lines as $line) {
            $account = $line['ledger_account_id'] ?? null;
            $side = $line['side'] ?? null;
            $amount = $line['amount_paisa'] ?? null;
            if (! is_int($account) || isset($seen[$account]) || ! in_array($side, ['debit', 'credit'], true)
                || ! is_int($amount) || $amount < 1 || $amount > Money::MAX_PAISA) {
                throw new InvalidArgumentException('Each line needs a distinct account and a positive amount.');
            }
            $seen[$account] = true;
            $totals[$side] += $amount;
            $clean[] = ['ledger_account_id' => $account, 'side' => $side, 'amount_paisa' => $amount];
        }
        if ($totals['debit'] !== $totals['credit']) {
            throw new InvalidArgumentException('Opening debits and credits must balance.');
        }

        return $clean;
    }

    private function text(string $value): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 255) {
            throw new InvalidArgumentException('A reference of up to 255 characters is required.');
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
