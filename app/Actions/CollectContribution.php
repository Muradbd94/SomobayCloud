<?php

namespace App\Actions;

use App\Enums\LiveActivity;
use App\Models\Member;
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
 * Collects monthly contributions. Money is applied to the oldest outstanding obligation first, any existing
 * advance before new cash. Amounts beyond the dues are held as an advance liability, never as revenue.
 */
class CollectContribution
{
    public const PERMISSION = 'contributions.collect';

    public function __construct(private ContributionAccounts $accounts, private PostJournal $journal, private ReceiptNumbers $numbers) {}

    /**
     * @return array{receipt_id: int, receipt_number: string, allocated_paisa: int, advance_paisa: int}
     */
    public function collect(Society $society, User $actor, Member $member, CarbonImmutable $date, int $cashAccount,
        string $method, ?string $reference, int $amount, string $idempotencyKey): array
    {
        $this->authorize($actor);
        $reference = $reference === null || trim($reference) === '' ? null : trim($reference);
        if ($amount < 1 || $amount > Money::MAX_PAISA || ! in_array($method, CollectAdmission::METHODS, true)
            || ($method !== 'cash' && $reference === null) || ($reference !== null && mb_strlen($reference) > 255)
            || ! preg_match('/\A[A-Za-z0-9-]{16,64}\z/', $idempotencyKey)) {
            throw new InvalidArgumentException('A valid amount, payment method, reference and request key are required.');
        }
        if ($date->greaterThan(now()->startOfDay())) {
            throw new DomainException('A receipt cannot be dated in the future.');
        }
        $hash = hash('sha256', json_encode(['contribution', $member->getKey(), $date->toDateString(), $cashAccount, $method, $reference, $amount], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($society, $actor, $member, $date, $cashAccount, $method, $reference, $amount, $idempotencyKey, $hash): array {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('receipts')->where('society_id', $society->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                if ($existing->payload_hash !== $hash) {
                    throw new DomainException('This request key was already used for a different payment.');
                }
                $advance = (int) DB::table('member_advance_movements')->where('receipt_id', $existing->id)->where('amount_paisa', '>', 0)->sum('amount_paisa');

                return ['receipt_id' => (int) $existing->id, 'receipt_number' => $existing->receipt_number,
                    'allocated_paisa' => (int) $existing->amount_paisa - $advance, 'advance_paisa' => $advance];
            }

            [$locked, $settings] = $this->prepare($society, $member, $date);
            if (! DB::table('ledger_accounts')->where('society_id', $society->id)->where('id', $cashAccount)->where('type', 'asset')
                ->where('is_active', true)->where('enforce_nonnegative_balance', true)->exists()) {
                throw new DomainException('Choose an active cash, bank or wallet account.');
            }

            $plan = $this->plan($locked, $this->advanceBalance($locked), $amount);
            $entry = $this->post($society, $actor, $date, 'contribution:'.$idempotencyKey, $settings, $plan,
                ['ledger_account_id' => $cashAccount, 'side' => 'debit', 'amount_paisa' => $amount]);
            $number = $this->numbers->next($society, $date);
            $receipt = DB::table('receipts')->insertGetId([
                'society_id' => $society->id, 'receipt_number' => $number, 'member_id' => $locked->getKey(), 'category' => 'contribution',
                'amount_paisa' => $amount, 'method' => $method, 'payment_reference' => $reference, 'cash_account_id' => $cashAccount,
                'journal_entry_id' => $entry, 'effective_on' => $date->toDateString(), 'idempotency_key' => $idempotencyKey,
                'payload_hash' => $hash, 'issued_by' => $actor->id, 'issued_at' => now(),
            ]);
            $this->record($society, $locked, $date, $settings, $plan, $entry, $receipt);

            return ['receipt_id' => $receipt, 'receipt_number' => $number, 'allocated_paisa' => $plan['cash_allocated'], 'advance_paisa' => $plan['new_advance']];
        }, attempts: 3);
    }

    /** Applies a member's existing advance to outstanding obligations without new money. Returns the applied amount. */
    public function applyAdvance(Society $society, User $actor, Member $member, CarbonImmutable $date, string $idempotencyKey): int
    {
        $this->authorize($actor);
        if (! preg_match('/\A[A-Za-z0-9-]{16,64}\z/', $idempotencyKey)) {
            throw new InvalidArgumentException('A valid request key is required.');
        }

        return DB::transaction(function () use ($society, $actor, $member, $date, $idempotencyKey): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $reference = 'advance:'.strtolower($idempotencyKey);
            if (($entry = DB::table('journal_entries')->where('society_id', $society->id)->where('source_reference', $reference)->value('id')) !== null) {
                return -(int) DB::table('member_advance_movements')->where('journal_entry_id', $entry)->sum('amount_paisa');
            }
            [$locked, $settings] = $this->prepare($society, $member, $date);
            $plan = $this->plan($locked, $this->advanceBalance($locked), 0);
            if ($plan['applied_advance'] === 0) {
                throw new DomainException('There is no advance to apply or nothing is outstanding.');
            }
            $entry = $this->post($society, $actor, $date, $reference, $settings, $plan, null);
            $this->record($society, $locked, $date, $settings, $plan, $entry, null);

            return $plan['applied_advance'];
        }, attempts: 3);
    }

    /**
     * Outstanding obligations for a member, oldest first, with the amount already allocated to each.
     *
     * @return list<array{id: int, period: string, due_on: string, amount: int, paid: int, share_basis_points: int}>
     */
    public static function obligations(int $memberId): array
    {
        $rows = DB::table('contribution_obligations as obligation')
            ->leftJoin('contribution_allocations as allocation', fn ($join) => $join
                ->on('allocation.contribution_obligation_id', '=', 'obligation.id')->whereNull('allocation.reversal_journal_entry_id'))
            ->where('obligation.member_id', $memberId)
            ->groupBy('obligation.id', 'obligation.period', 'obligation.due_on', 'obligation.amount_paisa', 'obligation.share_basis_points')
            ->orderBy('obligation.period')
            ->get(['obligation.id', 'obligation.period', 'obligation.due_on', 'obligation.amount_paisa', 'obligation.share_basis_points',
                DB::raw('COALESCE(SUM(allocation.amount_paisa), 0) as paid')]);

        $list = [];
        foreach ($rows as $row) {
            $list[] = ['id' => (int) $row->id, 'period' => (string) $row->period, 'due_on' => (string) $row->due_on,
                'amount' => (int) $row->amount_paisa, 'paid' => (int) $row->paid, 'share_basis_points' => (int) $row->share_basis_points];
        }

        return $list;
    }

    public function advanceBalance(Member $member): int
    {
        return (int) DB::table('member_advance_movements')->where('member_id', $member->getKey())
            ->whereNull('reversal_journal_entry_id')->sum('amount_paisa');
    }

    /** @return array{0: Member, 1: stdClass} */
    private function prepare(Society $society, Member $member, CarbonImmutable $date): array
    {
        if (! $society->hasVerifiedAuthorization(LiveActivity::Collection)) {
            throw new DomainException('Live collection is not authorized for this society.');
        }
        $locked = Member::query()->whereKey($member->getKey())->where('society_id', $society->id)->lockForUpdate()->first();
        if ($locked === null || $locked->status !== 'active') {
            throw new DomainException('Contributions can be collected only from active members.');
        }
        $settings = $this->accounts->effectiveAt($society, $date);
        if ($settings === null) {
            throw new DomainException('No approved contribution accounts are in effect on this date.');
        }

        return [$locked, $settings];
    }

    /**
     * @return array{allocations: list<array{obligation: int, source: string, amount: int, share: int, savings: int}>,
     *     applied_advance: int, cash_allocated: int, new_advance: int, share: int, savings: int}
     */
    private function plan(Member $member, int $advance, int $cash): array
    {
        $allocations = [];
        $available = ['advance' => $advance, 'receipt' => $cash];
        $totals = ['share' => 0, 'savings' => 0];
        foreach (self::obligations((int) $member->getKey()) as $obligation) {
            $paid = $obligation['paid'];
            foreach (['advance', 'receipt'] as $source) {
                $take = min($available[$source], $obligation['amount'] - $paid);
                if ($take <= 0) {
                    continue;
                }
                // Cumulative split keeps the parts of a partly paid obligation summing to its whole split.
                $bp = $obligation['share_basis_points'];
                $share = intdiv(($paid + $take) * $bp, 10_000) - intdiv($paid * $bp, 10_000);
                $allocations[] = ['obligation' => $obligation['id'], 'source' => $source, 'amount' => $take, 'share' => $share, 'savings' => $take - $share];
                $totals['share'] += $share;
                $totals['savings'] += $take - $share;
                $available[$source] -= $take;
                $paid += $take;
            }
        }

        return ['allocations' => $allocations, 'applied_advance' => $advance - $available['advance'],
            'cash_allocated' => $cash - $available['receipt'], 'new_advance' => $available['receipt'], ...$totals];
    }

    /**
     * @param  array{allocations: list<array<string, mixed>>, applied_advance: int, cash_allocated: int, new_advance: int, share: int, savings: int}  $plan
     * @param  array{ledger_account_id: int, side: string, amount_paisa: int}|null  $cashLine
     */
    private function post(Society $society, User $actor, CarbonImmutable $date, string $reference, stdClass $settings, array $plan, ?array $cashLine): int
    {
        $lines = $cashLine === null ? [] : [$cashLine];
        $advanceChange = $plan['new_advance'] - $plan['applied_advance'];
        foreach ([[(int) $settings->share_account_id, $plan['share']], [(int) $settings->savings_account_id, $plan['savings']]] as [$account, $credit]) {
            if ($credit > 0) {
                $lines[] = ['ledger_account_id' => $account, 'side' => 'credit', 'amount_paisa' => $credit];
            }
        }
        if ($advanceChange !== 0) {
            $lines[] = ['ledger_account_id' => (int) $settings->advance_account_id, 'side' => $advanceChange > 0 ? 'credit' : 'debit', 'amount_paisa' => abs($advanceChange)];
        }

        return $this->journal->handle($society, $actor, $date, $reference, $lines);
    }

    /**
     * @param  array{allocations: list<array{obligation: int, source: string, amount: int, share: int, savings: int}>, applied_advance: int, cash_allocated: int, new_advance: int, share: int, savings: int}  $plan
     */
    private function record(Society $society, Member $member, CarbonImmutable $date, stdClass $settings, array $plan, int $entry, ?int $receipt): void
    {
        $base = ['society_id' => $society->id, 'member_id' => $member->getKey(), 'journal_entry_id' => $entry, 'created_at' => now()];
        foreach ($plan['allocations'] as $allocation) {
            DB::table('contribution_allocations')->insert([...$base, 'contribution_obligation_id' => $allocation['obligation'],
                'source' => $allocation['source'], 'receipt_id' => $allocation['source'] === 'receipt' ? $receipt : null,
                'amount_paisa' => $allocation['amount'], 'share_paisa' => $allocation['share'], 'savings_paisa' => $allocation['savings']]);
        }
        $dated = [...$base, 'receipt_id' => $receipt, 'effective_on' => $date->toDateString()];
        if ($plan['share'] > 0) {
            DB::table('share_transactions')->insert([...$dated, 'kind' => 'contribution', 'units' => null, 'unit_paisa' => null,
                'amount_paisa' => $plan['share'], 'ledger_account_id' => (int) $settings->share_account_id]);
        }
        if ($plan['savings'] > 0) {
            DB::table('savings_transactions')->insert([...$dated, 'kind' => 'deposit', 'amount_paisa' => $plan['savings'],
                'ledger_account_id' => (int) $settings->savings_account_id]);
        }
        foreach ([$plan['new_advance'], -$plan['applied_advance']] as $movement) {
            if ($movement !== 0) {
                DB::table('member_advance_movements')->insert([...$dated, 'amount_paisa' => $movement, 'ledger_account_id' => (int) $settings->advance_account_id]);
            }
        }
    }

    private function authorize(User $actor): void
    {
        if ($actor->isSuspended() || $actor->must_change_password || ! $actor->hasPermission(self::PERMISSION)
            || ! $actor->hasPermission(PostJournal::PERMISSION)) {
            throw new AuthorizationException;
        }
    }
}
