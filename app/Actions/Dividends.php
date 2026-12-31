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
 * Dividend declaration from retained earnings, allocation by share balance on the record date, and settlement
 * by cash payment or conversion to shares. Each step needs an independent decision; nothing is automatic.
 */
class Dividends
{
    public const REQUEST = 'dividends.request';

    public const REVIEW = 'dividends.review';

    public function __construct(private PostJournal $journal) {}

    public function declare(Society $society, User $actor, CarbonImmutable $recordDate, int $total, int $retained, int $payable, string $resolution): int
    {
        $this->authorize($actor, self::REQUEST);
        $resolution = $this->text($resolution);
        if ($total < 1 || $total > Money::MAX_PAISA || $recordDate->greaterThan(now()->startOfDay())) {
            throw new InvalidArgumentException('A positive amount and a past record date are required.');
        }

        return DB::transaction(function () use ($society, $actor, $recordDate, $total, $retained, $payable, $resolution): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $this->checkAccount($society, $retained, 'equity');
            $this->checkAccount($society, $payable, 'liability');

            return DB::table('dividend_declarations')->insertGetId([
                'society_id' => $society->id, 'record_date' => $recordDate->toDateString(), 'total_paisa' => $total,
                'retained_account_id' => $retained, 'payable_account_id' => $payable, 'resolution_reference' => $resolution,
                'requested_by' => $actor->id, 'requested_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function reviewDeclaration(Society $society, User $actor, int $id, bool $approved, string $decision): ?int
    {
        [$decision] = $this->reviewer($actor, $approved, $decision);

        return DB::transaction(function () use ($society, $actor, $id, $approved, $decision): ?int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $declaration = $this->pending(DB::table('dividend_declarations')->where('society_id', $society->id)->where('id', $id), $actor);
            $entry = null;
            if ($approved) {
                $allocations = $this->allocate($society, CarbonImmutable::parse($declaration->record_date), (int) $declaration->total_paisa);
                $available = -$this->balance((int) $declaration->retained_account_id);
                if ((int) $declaration->total_paisa > $available) {
                    throw new DomainException('The dividend exceeds the retained earnings available.');
                }
                $entry = $this->journal->handle($society, $actor, now()->toImmutable()->startOfDay(), 'dividend:'.$declaration->id, [
                    ['ledger_account_id' => (int) $declaration->retained_account_id, 'side' => 'debit', 'amount_paisa' => (int) $declaration->total_paisa],
                    ['ledger_account_id' => (int) $declaration->payable_account_id, 'side' => 'credit', 'amount_paisa' => (int) $declaration->total_paisa],
                ]);
                DB::table('dividend_allocations')->insert(array_map(fn (array $row): array => [...$row, 'dividend_declaration_id' => $declaration->id], $allocations));
            }
            DB::table('dividend_declarations')->where('id', $id)->update([
                'approved' => $approved, 'reviewed_by' => $actor->id, 'decision_reference' => $decision, 'reviewed_at' => now(), 'journal_entry_id' => $entry,
            ]);

            return $entry;
        }, attempts: 3);
    }

    public function requestSettlement(Society $society, User $actor, int $declarationId, string $kind, int $targetAccount, string $reason): int
    {
        $this->authorize($actor, self::REQUEST);
        $reason = $this->text($reason);
        if (! in_array($kind, ['pay', 'convert'], true)) {
            throw new InvalidArgumentException('Choose payment or conversion to shares.');
        }

        return DB::transaction(function () use ($society, $actor, $declarationId, $kind, $targetAccount, $reason): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $declaration = DB::table('dividend_declarations')->where('society_id', $society->id)->where('id', $declarationId)->where('approved', true)->first();
            if ($declaration === null) {
                throw new DomainException('Only an approved declaration can be settled.');
            }
            $this->checkTarget($society, $kind, $targetAccount);
            if (DB::table('dividend_settlements')->where('dividend_declaration_id', $declarationId)->whereNull('reviewed_at')->exists()) {
                throw new DomainException('A settlement for this dividend is already pending.');
            }

            return DB::table('dividend_settlements')->insertGetId([
                'dividend_declaration_id' => $declarationId, 'kind' => $kind, 'target_account_id' => $targetAccount, 'reason' => $reason,
                'requested_by' => $actor->id, 'requested_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function reviewSettlement(Society $society, User $actor, int $id, bool $approved, string $decision): ?int
    {
        [$decision] = $this->reviewer($actor, $approved, $decision);

        return DB::transaction(function () use ($society, $actor, $id, $approved, $decision): ?int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $settlement = $this->pending(DB::table('dividend_settlements as settlement')
                ->join('dividend_declarations as declaration', 'declaration.id', '=', 'settlement.dividend_declaration_id')
                ->where('declaration.society_id', $society->id)->where('settlement.id', $id)
                ->select(['settlement.*', 'declaration.payable_account_id']), $actor);
            $entry = null;
            $total = 0;
            if ($approved) {
                $this->checkTarget($society, $settlement->kind, (int) $settlement->target_account_id);
                $open = DB::table('dividend_allocations')->where('dividend_declaration_id', $settlement->dividend_declaration_id)
                    ->whereNull('dividend_settlement_id')->lockForUpdate()->get();
                $total = (int) $open->sum('amount_paisa');
                if ($total === 0) {
                    throw new DomainException('Every member allocation has already been settled.');
                }
                $date = now()->toImmutable()->startOfDay();
                $entry = $this->journal->handle($society, $actor, $date, 'dividend-settlement:'.$settlement->id, [
                    ['ledger_account_id' => (int) $settlement->payable_account_id, 'side' => 'debit', 'amount_paisa' => $total],
                    ['ledger_account_id' => (int) $settlement->target_account_id, 'side' => 'credit', 'amount_paisa' => $total],
                ]);
                DB::table('dividend_allocations')->whereIn('id', $open->pluck('id'))->update(['dividend_settlement_id' => $settlement->id]);
                if ($settlement->kind === 'convert') {
                    foreach ($open as $allocation) {
                        DB::table('share_transactions')->insert([
                            'society_id' => $society->id, 'member_id' => $allocation->member_id, 'kind' => 'dividend_conversion',
                            'units' => null, 'unit_paisa' => null, 'amount_paisa' => (int) $allocation->amount_paisa,
                            'ledger_account_id' => (int) $settlement->target_account_id, 'journal_entry_id' => $entry,
                            'receipt_id' => null, 'effective_on' => $date->toDateString(), 'created_at' => now(),
                        ]);
                    }
                }
            }
            DB::table('dividend_settlements')->where('id', $id)->update([
                'approved' => $approved, 'reviewed_by' => $actor->id, 'decision_reference' => $decision, 'reviewed_at' => now(),
                'journal_entry_id' => $entry, 'total_paisa' => $total,
            ]);

            return $entry;
        }, attempts: 3);
    }

    /**
     * Splits the total by each member's share balance on the record date. Floors each share, then gives the
     * remaining paisa to the largest fractional remainders (ties to the lowest member ID), so parts sum exactly.
     *
     * @return list<array{member_id: int, share_basis_paisa: int, amount_paisa: int}>
     */
    public function allocate(Society $society, CarbonImmutable $recordDate, int $total): array
    {
        $balances = DB::table('share_transactions')->where('society_id', $society->id)->whereNull('reversal_journal_entry_id')
            ->where('effective_on', '<=', $recordDate->toDateString())->groupBy('member_id')->orderBy('member_id')
            ->havingRaw('SUM(amount_paisa) > 0')->get(['member_id', DB::raw('SUM(amount_paisa) as basis')]);
        $base = (int) $balances->sum('basis');
        if ($base === 0) {
            throw new DomainException('No member held shares on the record date.');
        }
        $members = [];
        $amounts = [];
        $remainders = [];
        foreach ($balances as $index => $row) {
            $product = $total * (int) $row->basis;
            $members[$index] = ['member_id' => (int) $row->member_id, 'share_basis_paisa' => (int) $row->basis];
            $amounts[$index] = intdiv($product, $base);
            $remainders[$index] = $product % $base;
        }
        $order = array_keys($members);
        usort($order, fn (int $a, int $b): int => [$remainders[$b], $members[$a]['member_id']] <=> [$remainders[$a], $members[$b]['member_id']]);
        $left = $total - array_sum($amounts);
        foreach (array_slice($order, 0, $left) as $index) {
            $amounts[$index]++;
        }

        $result = [];
        foreach ($members as $index => $member) {
            $result[] = [...$member, 'amount_paisa' => $amounts[$index]];
        }

        return $result;
    }

    /** @return array{0: string} */
    private function reviewer(User $actor, bool $approved, string $decision): array
    {
        $this->authorize($actor, self::REVIEW);
        if ($approved && ! $actor->hasPermission(PostJournal::PERMISSION)) {
            throw new AuthorizationException;
        }

        return [$this->text($decision)];
    }

    private function pending(Builder $query, User $actor): stdClass
    {
        $row = $query->lockForUpdate()->first();
        if ($row === null || $row->reviewed_at !== null) {
            throw new DomainException('This request has already been decided.');
        }
        if ((int) $row->requested_by === $actor->id) {
            throw new AuthorizationException;
        }

        return $row;
    }

    private function checkTarget(Society $society, string $kind, int $account): void
    {
        $query = DB::table('ledger_accounts')->where('society_id', $society->id)->where('id', $account)->where('is_active', true);
        $valid = $kind === 'pay'
            ? $query->where('type', 'asset')->where('enforce_nonnegative_balance', true)->exists()
            : $query->where('type', 'equity')->exists();
        if (! $valid) {
            throw new DomainException('Choose a cash account for payment or the share capital account for conversion.');
        }
    }

    private function checkAccount(Society $society, int $account, string $type): void
    {
        if (! DB::table('ledger_accounts')->where('society_id', $society->id)->where('id', $account)->where('type', $type)->where('is_active', true)->exists()) {
            throw new DomainException('Choose an equity account for retained earnings and a liability account for dividends payable.');
        }
    }

    private function balance(int $account): int
    {
        return (int) DB::table('journal_lines')->where('ledger_account_id', $account)
            ->selectRaw("COALESCE(SUM(CASE WHEN side = 'debit' THEN amount_paisa ELSE -amount_paisa END), 0) as net")->value('net');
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
