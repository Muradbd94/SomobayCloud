<?php

namespace App\Actions;

use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;

/**
 * Closes a fiscal year by moving every income and expense balance to retained earnings in one flagged entry.
 * Retained earnings are recognized once; profit appropriation is a separate, later decision.
 */
class YearEndClose
{
    public const REQUEST = 'accounting.year-end.request';

    public const REVIEW = 'accounting.year-end.review';

    public function __construct(private PostJournal $journal) {}

    /** @return array{start: CarbonImmutable, end: CarbonImmutable} */
    public static function fiscalYear(Society $society, CarbonImmutable $end): array
    {
        $month = (int) ($society->fiscal_start_month ?? 1);
        $day = (int) ($society->fiscal_start_day ?? 1);
        $start = CarbonImmutable::create((int) $end->format('Y'), $month, $day)?->startOfDay();
        if ($start === null) {
            throw new InvalidArgumentException('The fiscal year start is invalid.');
        }
        if ($start->greaterThan($end)) {
            $start = $start->subYear();
        }

        return ['start' => $start, 'end' => $start->addYear()->subDay()];
    }

    public function request(Society $society, User $actor, CarbonImmutable $yearEnd, int $retainedEarnings, string $reason): int
    {
        $this->authorize($actor, self::REQUEST);
        $reason = $this->text($reason);
        $year = self::fiscalYear($society, $yearEnd);
        if (! $year['end']->isSameDay($yearEnd)) {
            throw new DomainException('Choose the last day of a fiscal year.');
        }
        if ($year['end']->greaterThan(now()->startOfDay())) {
            throw new DomainException('A fiscal year can be closed only after it ends.');
        }

        return DB::transaction(function () use ($society, $actor, $year, $retainedEarnings, $reason): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $this->checkAccount($society, $retainedEarnings);
            $this->checkNotClosed($society, $year['end']);
            if (DB::table('year_end_closings')->where('society_id', $society->id)->where('fiscal_year_end', $year['end']->toDateString())->whereNull('reviewed_at')->exists()) {
                throw new DomainException('A closing request for this year is already pending.');
            }

            return DB::table('year_end_closings')->insertGetId([
                'society_id' => $society->id, 'fiscal_year_start' => $year['start']->toDateString(), 'fiscal_year_end' => $year['end']->toDateString(),
                'retained_earnings_account_id' => $retainedEarnings, 'reason' => $reason, 'requested_by' => $actor->id, 'requested_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function review(Society $society, User $actor, int $closingId, bool $approved, string $decision): ?int
    {
        $this->authorize($actor, self::REVIEW);
        if ($approved && ! $actor->hasPermission(PostJournal::PERMISSION)) {
            throw new AuthorizationException;
        }
        $decision = $this->text($decision);

        return DB::transaction(function () use ($society, $actor, $closingId, $approved, $decision): ?int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $closing = DB::table('year_end_closings')->where('society_id', $society->id)->where('id', $closingId)->lockForUpdate()->first();
            if ($closing === null || $closing->reviewed_at !== null) {
                throw new DomainException('This closing request has already been decided.');
            }
            if ((int) $closing->requested_by === $actor->id) {
                throw new AuthorizationException;
            }
            $entry = $approved ? $this->post($society, $actor, $closing) : null;
            DB::table('year_end_closings')->where('id', $closingId)->update([
                'approved' => $approved, 'reviewed_by' => $actor->id, 'decision_reference' => $decision, 'reviewed_at' => now(), 'journal_entry_id' => $entry,
            ]);

            return $entry;
        }, attempts: 3);
    }

    /**
     * Income and expense balances for the year, excluding closing entries.
     *
     * @return list<array{ledger_account_id: int, type: string, balance: int}>
     */
    public function results(Society $society, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = DB::table('journal_lines as line')->join('journal_entries as entry', 'entry.id', '=', 'line.journal_entry_id')
            ->join('ledger_accounts as account', 'account.id', '=', 'line.ledger_account_id')
            ->where('entry.society_id', $society->id)->where('entry.is_closing', false)
            ->whereBetween('entry.effective_on', [$start->toDateString(), $end->toDateString()])
            ->whereIn('account.type', ['income', 'expense'])
            ->groupBy('account.id', 'account.type')->orderBy('account.id')
            ->get(['account.id', 'account.type', DB::raw("SUM(CASE WHEN line.side = 'debit' THEN line.amount_paisa ELSE -line.amount_paisa END) as balance")]);

        $list = [];
        foreach ($rows as $row) {
            if ((int) $row->balance !== 0) {
                $list[] = ['ledger_account_id' => (int) $row->id, 'type' => (string) $row->type, 'balance' => (int) $row->balance];
            }
        }

        return $list;
    }

    private function post(Society $society, User $actor, stdClass $closing): int
    {
        $start = CarbonImmutable::parse($closing->fiscal_year_start);
        $end = CarbonImmutable::parse($closing->fiscal_year_end);
        $this->checkAccount($society, (int) $closing->retained_earnings_account_id);
        $this->checkNotClosed($society, $end);
        // Earlier months of the year must be closed so the results cannot change after closing.
        if (DB::table('accounting_periods')->where('society_id', $society->id)
            ->whereBetween('month_start', [$start->startOfMonth()->toDateString(), $end->startOfMonth()->subMonth()->toDateString()])
            ->whereIn('status', ['open', 'review'])->exists()) {
            throw new DomainException('Close every earlier month of the fiscal year first.');
        }

        $lines = [];
        $net = 0;
        foreach ($this->results($society, $start, $end) as $row) {
            $lines[] = ['ledger_account_id' => $row['ledger_account_id'], 'side' => $row['balance'] > 0 ? 'credit' : 'debit', 'amount_paisa' => abs($row['balance'])];
            $net += $row['balance'];
        }
        if ($lines === []) {
            throw new DomainException('There are no income or expense balances to close.');
        }
        if ($net !== 0) {
            // A net debit balance is a loss; the offset reduces retained earnings.
            $lines[] = ['ledger_account_id' => (int) $closing->retained_earnings_account_id, 'side' => $net > 0 ? 'debit' : 'credit', 'amount_paisa' => abs($net)];
        }

        return $this->journal->handle($society, $actor, $end, 'closing:'.$end->toDateString(), $lines, null, null, true);
    }

    private function checkNotClosed(Society $society, CarbonImmutable $end): void
    {
        if (DB::table('year_end_closings')->where('society_id', $society->id)->where('fiscal_year_end', $end->toDateString())->where('approved', true)->exists()) {
            throw new DomainException('This fiscal year has already been closed.');
        }
    }

    private function checkAccount(Society $society, int $account): void
    {
        if (! DB::table('ledger_accounts')->where('society_id', $society->id)->where('id', $account)->where('type', 'equity')->where('is_active', true)->exists()) {
            throw new DomainException('Choose an active equity account for retained earnings.');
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
