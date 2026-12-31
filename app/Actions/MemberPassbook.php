<?php

namespace App\Actions;

use App\Models\Member;
use Illuminate\Support\Facades\DB;

/**
 * Builds a member's passbook from posted subledger records. Each journal that touched the member's share,
 * savings or advance balances becomes one row; a reversed receipt adds a separate dated reversal row.
 * Deposits received differ from current balances, so both are shown.
 */
class MemberPassbook
{
    public const PERMISSION = 'members.passbook.view';

    private const LEDGERS = ['share' => 'share_transactions', 'savings' => 'savings_transactions', 'advance' => 'member_advance_movements'];

    /**
     * @return array{rows: list<array{date: string, receipt: ?string, kind: string, periods: list<string>, deposit: int, share: int, savings: int, advance: int, deposits_total: int, share_balance: int, savings_balance: int, advance_balance: int, officer: ?string}>,
     *     opening: array{deposits: int, share: int, savings: int, advance: int}, closing: array{deposits: int, share: int, savings: int, advance: int}, years: list<int>}
     */
    public function build(Member $member, ?int $year = null): array
    {
        $movements = [];
        foreach (self::LEDGERS as $column => $table) {
            foreach (DB::table($table)->where('member_id', $member->getKey())->get(['journal_entry_id', 'amount_paisa', 'reversal_journal_entry_id']) as $row) {
                $entry = (int) $row->journal_entry_id;
                $movements[$entry][$column] = ($movements[$entry][$column] ?? 0) + (int) $row->amount_paisa;
                if ($row->reversal_journal_entry_id !== null) {
                    $reversal = (int) $row->reversal_journal_entry_id;
                    $movements[$reversal][$column] = ($movements[$reversal][$column] ?? 0) - (int) $row->amount_paisa;
                    $movements[$reversal]['reverses'] = $entry;
                }
            }
        }
        foreach (DB::table('receipts')->where('member_id', $member->getKey())->get() as $receipt) {
            $movements[(int) $receipt->journal_entry_id]['receipt'] = $receipt;
            if ($receipt->reversal_journal_entry_id !== null) {
                $movements[(int) $receipt->reversal_journal_entry_id]['reversed_receipt'] = $receipt;
            }
        }
        if ($movements === []) {
            return ['rows' => [], 'opening' => $this->zero(), 'closing' => $this->zero(), 'years' => []];
        }

        $entries = DB::table('journal_entries as entry')->join('users', 'users.id', '=', 'entry.posted_by')
            ->whereIn('entry.id', array_keys($movements))->orderBy('entry.effective_on')->orderBy('entry.id')
            ->get(['entry.id', 'entry.effective_on', 'users.name']);
        $periods = DB::table('contribution_allocations as allocation')
            ->join('contribution_obligations as obligation', 'obligation.id', '=', 'allocation.contribution_obligation_id')
            ->where('allocation.member_id', $member->getKey())->orderBy('obligation.period')
            ->get(['allocation.journal_entry_id', 'obligation.period'])->groupBy('journal_entry_id');

        $rows = [];
        $balance = $this->zero();
        $opening = null;
        $years = [];
        foreach ($entries as $entry) {
            $movement = $movements[(int) $entry->id];
            $receipt = $movement['receipt'] ?? null;
            $reversed = $movement['reversed_receipt'] ?? null;
            $deposit = $receipt !== null ? (int) $receipt->amount_paisa : ($reversed !== null ? -(int) $reversed->amount_paisa : 0);
            $entryYear = (int) substr((string) $entry->effective_on, 0, 4);
            $years[$entryYear] = true;
            if ($year !== null && $entryYear > $year) {
                continue;
            }
            if ($year !== null && $entryYear === $year && $opening === null) {
                $opening = $balance;
            }
            $balance = [
                'deposits' => $balance['deposits'] + $deposit,
                'share' => $balance['share'] + ($movement['share'] ?? 0),
                'savings' => $balance['savings'] + ($movement['savings'] ?? 0),
                'advance' => $balance['advance'] + ($movement['advance'] ?? 0),
            ];
            if ($year !== null && $entryYear < $year) {
                continue;
            }
            $rows[] = [
                'date' => (string) $entry->effective_on,
                'receipt' => ($receipt ?? $reversed) === null ? null : (string) ($receipt ?? $reversed)->receipt_number,
                'kind' => $reversed !== null ? 'reversal' : ($receipt !== null ? (string) $receipt->category : 'advance_applied'),
                'periods' => array_values(array_unique(array_map(fn ($period): string => substr((string) $period, 0, 7), $periods->get($entry->id, collect())->pluck('period')->all()))),
                'deposit' => $deposit,
                'share' => $movement['share'] ?? 0,
                'savings' => $movement['savings'] ?? 0,
                'advance' => $movement['advance'] ?? 0,
                'deposits_total' => $balance['deposits'],
                'share_balance' => $balance['share'],
                'savings_balance' => $balance['savings'],
                'advance_balance' => $balance['advance'],
                'officer' => $entry->name,
            ];
        }
        $years = array_keys($years);
        sort($years);

        return ['rows' => $rows, 'opening' => $year === null ? $this->zero() : ($opening ?? $balance), 'closing' => $balance, 'years' => $years];
    }

    /** @return array{deposits: int, share: int, savings: int, advance: int} */
    private function zero(): array
    {
        return ['deposits' => 0, 'share' => 0, 'savings' => 0, 'advance' => 0];
    }
}
