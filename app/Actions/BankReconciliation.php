<?php

namespace App\Actions;

use App\Models\Society;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;

/**
 * Matches bank or wallet statement lines to posted ledger lines. A statement is reconciled only when every line is
 * matched or explained and the ledger balance on the statement date equals the statement's closing balance.
 * Explained differences are corrected through vouchers; nothing here posts to the ledger.
 */
class BankReconciliation
{
    public const SUBMIT = 'reconciliation.statements.submit';

    public const REVIEW = 'reconciliation.statements.review';

    /** @param list<array{date: CarbonImmutable, description: string, amount: int}> $lines */
    public function create(Society $society, User $actor, int $account, CarbonImmutable $date, int $closing, string $reference, array $lines): int
    {
        $this->authorize($actor, self::SUBMIT);
        $reference = $this->text($reference);
        if ($lines === [] || count($lines) > 500 || abs($closing) > Money::MAX_PAISA || $date->greaterThan(now()->startOfDay())) {
            throw new InvalidArgumentException('Enter between 1 and 500 statement lines and a past statement date.');
        }
        foreach ($lines as $line) {
            if ($line['amount'] === 0 || abs($line['amount']) > Money::MAX_PAISA || $line['date']->greaterThan($date)) {
                throw new InvalidArgumentException('Each line needs a nonzero amount dated on or before the statement.');
            }
        }

        return DB::transaction(function () use ($society, $actor, $account, $date, $closing, $reference, $lines): int {
            if (! DB::table('ledger_accounts')->where('society_id', $society->id)->where('id', $account)->where('type', 'asset')
                ->where('enforce_nonnegative_balance', true)->exists()) {
                throw new DomainException('Choose a cash, bank or wallet account.');
            }
            $id = DB::table('bank_statements')->insertGetId([
                'society_id' => $society->id, 'ledger_account_id' => $account, 'statement_on' => $date->toDateString(),
                'closing_balance_paisa' => $closing, 'reference' => $reference, 'submitted_by' => $actor->id, 'submitted_at' => now(),
            ]);
            DB::table('bank_statement_lines')->insert(array_map(fn (array $line): array => [
                'bank_statement_id' => $id, 'line_on' => $line['date']->toDateString(),
                'description' => mb_substr(trim($line['description']), 0, 255), 'amount_paisa' => $line['amount'],
            ], $lines));

            return $id;
        });
    }

    /** Matches unmatched lines to the only or earliest unmatched ledger line with the same signed amount within three days. */
    public function autoMatch(Society $society, User $actor, int $statementId): int
    {
        $this->authorize($actor, self::SUBMIT);

        return DB::transaction(function () use ($society, $statementId): int {
            $statement = $this->open($society, $statementId);
            $matched = 0;
            foreach (DB::table('bank_statement_lines')->where('bank_statement_id', $statementId)->whereNull('journal_line_id')->whereNull('note')->orderBy('line_on')->orderBy('id')->get() as $line) {
                $date = CarbonImmutable::parse($line->line_on);
                $candidate = $this->candidates($statement, (int) $line->amount_paisa)
                    ->whereBetween('entry.effective_on', [$date->subDays(3)->toDateString(), $date->addDays(3)->toDateString()])
                    ->orderBy('entry.effective_on')->orderBy('line.id')->value('line.id');
                if ($candidate !== null) {
                    DB::table('bank_statement_lines')->where('id', $line->id)->update(['journal_line_id' => $candidate]);
                    $matched++;
                }
            }

            return $matched;
        });
    }

    public function match(Society $society, User $actor, int $lineId, ?int $journalLine, ?string $note): void
    {
        $this->authorize($actor, self::SUBMIT);
        $note = $note === null || trim($note) === '' ? null : mb_substr(trim($note), 0, 255);

        DB::transaction(function () use ($society, $lineId, $journalLine, $note): void {
            $line = DB::table('bank_statement_lines')->where('id', $lineId)->lockForUpdate()->first();
            if ($line === null) {
                throw new DomainException('The statement line was not found.');
            }
            $statement = $this->open($society, (int) $line->bank_statement_id);
            if ($journalLine !== null && ! $this->candidates($statement, (int) $line->amount_paisa)->where('line.id', $journalLine)->exists()) {
                throw new DomainException('The ledger line does not match this statement line.');
            }
            DB::table('bank_statement_lines')->where('id', $lineId)->update(['journal_line_id' => $journalLine, 'note' => $journalLine === null ? $note : null]);
        });
    }

    public function review(Society $society, User $actor, int $statementId, bool $approved, string $decision): void
    {
        $this->authorize($actor, self::REVIEW);
        $decision = $this->text($decision);

        DB::transaction(function () use ($society, $actor, $statementId, $approved, $decision): void {
            $statement = $this->open($society, $statementId);
            if ((int) $statement->submitted_by === $actor->id) {
                throw new AuthorizationException;
            }
            if ($approved) {
                if (DB::table('bank_statement_lines')->where('bank_statement_id', $statementId)->whereNull('journal_line_id')->whereNull('note')->exists()) {
                    throw new DomainException('Every statement line must be matched or explained.');
                }
                if ($this->ledgerBalance($statement) !== (int) $statement->closing_balance_paisa) {
                    throw new DomainException('The ledger balance does not equal the statement closing balance.');
                }
            }
            if (! $approved) {
                // A rejected statement releases its matches so the ledger lines can be matched again.
                DB::table('bank_statement_lines')->where('bank_statement_id', $statementId)->update(['journal_line_id' => null]);
            }
            DB::table('bank_statements')->where('id', $statementId)->update([
                'approved' => $approved, 'reviewed_by' => $actor->id, 'decision_reference' => $decision, 'reviewed_at' => now(),
            ]);
        });
    }

    public function ledgerBalance(stdClass $statement): int
    {
        return (int) DB::table('journal_lines as line')->join('journal_entries as entry', 'entry.id', '=', 'line.journal_entry_id')
            ->where('line.ledger_account_id', $statement->ledger_account_id)->where('entry.effective_on', '<=', $statement->statement_on)
            ->selectRaw("COALESCE(SUM(CASE WHEN line.side = 'debit' THEN line.amount_paisa ELSE -line.amount_paisa END), 0) as net")->value('net');
    }

    /** Unmatched ledger lines on the statement's account with the same signed amount, up to the statement date. */
    public function candidates(stdClass $statement, int $amount): Builder
    {
        return DB::table('journal_lines as line')->join('journal_entries as entry', 'entry.id', '=', 'line.journal_entry_id')
            ->where('line.ledger_account_id', $statement->ledger_account_id)->where('entry.effective_on', '<=', $statement->statement_on)
            ->where('line.side', $amount > 0 ? 'debit' : 'credit')->where('line.amount_paisa', abs($amount))
            ->whereNotIn('line.id', DB::table('bank_statement_lines')->whereNotNull('journal_line_id')->select('journal_line_id'));
    }

    private function open(Society $society, int $statementId): stdClass
    {
        $statement = DB::table('bank_statements')->where('society_id', $society->id)->where('id', $statementId)->lockForUpdate()->first();
        if ($statement === null || $statement->reviewed_at !== null) {
            throw new DomainException('This statement has already been decided.');
        }

        return $statement;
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
