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

/**
 * Daily collector register and cash handover. Unsettled cash per collector and account is derived from the
 * collector's cash receipts less confirmed handovers; it is never stored as a mutable balance.
 */
class CollectorCash
{
    public const SUBMIT = 'collections.handover.submit';

    public const CONFIRM = 'collections.handover.confirm';

    public const VIEW_ALL = 'collections.register.view';

    public function __construct(private PostJournal $journal) {}

    public function submit(Society $society, User $collector, int $fromAccount, int $toAccount, int $amount, CarbonImmutable $date, ?string $note): int
    {
        $this->authorize($collector, self::SUBMIT);
        $note = $note === null || trim($note) === '' ? null : trim($note);
        if ($amount < 1 || $amount > Money::MAX_PAISA || $fromAccount === $toAccount || ($note !== null && mb_strlen($note) > 255)) {
            throw new InvalidArgumentException('A positive amount and two different accounts are required.');
        }
        if ($date->greaterThan(now()->startOfDay())) {
            throw new DomainException('A handover cannot be dated in the future.');
        }

        return DB::transaction(function () use ($society, $collector, $fromAccount, $toAccount, $amount, $date, $note): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $this->checkAccounts($society, $fromAccount, $toAccount);
            if ($amount > $this->unsettled($society, $collector->id, $fromAccount, $date, includePending: true)) {
                throw new DomainException('The handover exceeds the cash this collector holds.');
            }

            return DB::table('cash_handovers')->insertGetId([
                'society_id' => $society->id, 'collector_id' => $collector->id, 'from_account_id' => $fromAccount, 'to_account_id' => $toAccount,
                'amount_paisa' => $amount, 'handover_on' => $date->toDateString(), 'note' => $note, 'submitted_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function confirm(Society $society, User $receiver, int $handoverId, bool $approved, string $decision): ?int
    {
        $this->authorize($receiver, self::CONFIRM);
        if ($approved && ! $receiver->hasPermission(PostJournal::PERMISSION)) {
            throw new AuthorizationException;
        }
        $decision = trim($decision);
        if ($decision === '' || mb_strlen($decision) > 255) {
            throw new InvalidArgumentException('A decision reference is required.');
        }

        return DB::transaction(function () use ($society, $receiver, $handoverId, $approved, $decision): ?int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $handover = DB::table('cash_handovers')->where('society_id', $society->id)->where('id', $handoverId)->lockForUpdate()->first();
            if ($handover === null || $handover->reviewed_at !== null) {
                throw new DomainException('This handover has already been decided.');
            }
            if ((int) $handover->collector_id === $receiver->id) {
                throw new AuthorizationException;
            }

            $entry = null;
            if ($approved) {
                $this->checkAccounts($society, (int) $handover->from_account_id, (int) $handover->to_account_id);
                $date = CarbonImmutable::parse($handover->handover_on);
                if ((int) $handover->amount_paisa > $this->unsettled($society, (int) $handover->collector_id, (int) $handover->from_account_id, $date)) {
                    throw new DomainException('The handover exceeds the cash this collector holds.');
                }
                $entry = $this->journal->handle($society, $receiver, $date, 'handover:'.$handover->id, [
                    ['ledger_account_id' => (int) $handover->to_account_id, 'side' => 'debit', 'amount_paisa' => (int) $handover->amount_paisa],
                    ['ledger_account_id' => (int) $handover->from_account_id, 'side' => 'credit', 'amount_paisa' => (int) $handover->amount_paisa],
                ]);
            }
            DB::table('cash_handovers')->where('id', $handoverId)->update([
                'approved' => $approved, 'received_by' => $receiver->id, 'decision_reference' => $decision, 'reviewed_at' => now(), 'journal_entry_id' => $entry,
            ]);

            return $entry;
        }, attempts: 3);
    }

    /**
     * Cash a collector holds in an account through a date: cash receipts they issued, less reversals and confirmed
     * handovers. Optionally also deducts handovers still waiting for confirmation.
     */
    public function unsettled(Society $society, int $collector, int $account, CarbonImmutable $through, bool $includePending = false): int
    {
        $date = $through->toDateString();
        $received = (int) DB::table('receipts')->where('society_id', $society->id)->where('issued_by', $collector)
            ->where('cash_account_id', $account)->where('method', 'cash')->where('effective_on', '<=', $date)->sum('amount_paisa');
        $reversed = (int) DB::table('receipts')->join('journal_entries as reversal', 'reversal.id', '=', 'receipts.reversal_journal_entry_id')
            ->where('receipts.society_id', $society->id)->where('receipts.issued_by', $collector)->where('receipts.cash_account_id', $account)
            ->where('receipts.method', 'cash')->where('reversal.effective_on', '<=', $date)->sum('receipts.amount_paisa');
        $handed = (int) DB::table('cash_handovers')->where('society_id', $society->id)->where('collector_id', $collector)
            ->where('from_account_id', $account)->where('handover_on', '<=', $date)
            ->where(fn ($query) => $includePending
                ? $query->where('approved', true)->orWhereNull('reviewed_at')
                : $query->where('approved', true))
            ->sum('amount_paisa');

        return $received - $reversed - $handed;
    }

    /**
     * @return array{opening: int, cash: int, cash_count: int, noncash: int, noncash_count: int, reversals: int, handed_over: int, pending: int, closing: int}
     */
    public function register(Society $society, int $collector, int $account, CarbonImmutable $date): array
    {
        $day = $date->toDateString();
        $receipts = DB::table('receipts')->where('society_id', $society->id)->where('issued_by', $collector)->where('effective_on', $day);
        $reversals = (int) DB::table('receipts')->join('journal_entries as reversal', 'reversal.id', '=', 'receipts.reversal_journal_entry_id')
            ->where('receipts.society_id', $society->id)->where('receipts.issued_by', $collector)->where('reversal.effective_on', $day)->sum('receipts.amount_paisa');
        $handovers = DB::table('cash_handovers')->where('society_id', $society->id)->where('collector_id', $collector)
            ->where('from_account_id', $account)->where('handover_on', $day);

        return [
            'opening' => $this->unsettled($society, $collector, $account, $date->subDay()),
            'cash' => (int) (clone $receipts)->where('method', 'cash')->where('cash_account_id', $account)->sum('amount_paisa'),
            'cash_count' => (clone $receipts)->where('method', 'cash')->where('cash_account_id', $account)->count(),
            'noncash' => (int) (clone $receipts)->where('method', '!=', 'cash')->sum('amount_paisa'),
            'noncash_count' => (clone $receipts)->where('method', '!=', 'cash')->count(),
            'reversals' => $reversals,
            'handed_over' => (int) (clone $handovers)->where('approved', true)->sum('amount_paisa'),
            'pending' => (int) (clone $handovers)->whereNull('reviewed_at')->sum('amount_paisa'),
            'closing' => $this->unsettled($society, $collector, $account, $date),
        ];
    }

    private function checkAccounts(Society $society, int $from, int $to): void
    {
        $count = DB::table('ledger_accounts')->where('society_id', $society->id)->whereIn('id', [$from, $to])
            ->where('type', 'asset')->where('is_active', true)->where('enforce_nonnegative_balance', true)->count();
        if ($count !== 2) {
            throw new DomainException('Choose active cash, bank or wallet accounts.');
        }
    }

    private function authorize(User $actor, string $permission): void
    {
        if ($actor->isSuspended() || $actor->must_change_password || ! $actor->hasPermission($permission)) {
            throw new AuthorizationException;
        }
    }
}
