<?php

namespace App\Actions;

use App\Models\Society;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Trial balance and balance sheet as of a date, derived only from posted journal lines.
 * Until period-close entries exist, cumulative income less expenses is shown as current earnings within equity.
 */
class FinancialPosition
{
    public const PERMISSION = 'reports.financial-position.view';

    /**
     * @return list<array{id: int, code: string, name: string, name_en: ?string, type: string, debit: int, credit: int, balance: int}>
     */
    public function trialBalance(Society $society, CarbonImmutable $asOf): array
    {
        $rows = DB::table('ledger_accounts as account')
            ->leftJoin('journal_lines as line', 'line.ledger_account_id', '=', 'account.id')
            ->leftJoin('journal_entries as entry', function ($join) use ($asOf): void {
                $join->on('entry.id', '=', 'line.journal_entry_id')->where('entry.effective_on', '<=', $asOf->toDateString());
            })
            ->where('account.society_id', $society->id)
            ->groupBy('account.id', 'account.code', 'account.name', 'account.name_en', 'account.type')
            ->orderBy('account.code')
            ->get(['account.id', 'account.code', 'account.name', 'account.name_en', 'account.type',
                DB::raw("COALESCE(SUM(CASE WHEN entry.id IS NOT NULL AND line.side = 'debit' THEN line.amount_paisa ELSE 0 END), 0) as debit"),
                DB::raw("COALESCE(SUM(CASE WHEN entry.id IS NOT NULL AND line.side = 'credit' THEN line.amount_paisa ELSE 0 END), 0) as credit")]);

        $list = [];
        foreach ($rows as $row) {
            $debit = (int) $row->debit;
            $credit = (int) $row->credit;
            if ($debit === 0 && $credit === 0) {
                continue;
            }
            $list[] = ['id' => (int) $row->id, 'code' => (string) $row->code, 'name' => (string) $row->name, 'name_en' => $row->name_en,
                'type' => (string) $row->type, 'debit' => $debit, 'credit' => $credit, 'balance' => $debit - $credit];
        }

        return $list;
    }

    /**
     * Balances use natural signs: assets as debit balances, liabilities and equity as credit balances.
     *
     * @return array{assets: list<array<string, mixed>>, liabilities: list<array<string, mixed>>, equity: list<array<string, mixed>>,
     *     totals: array{assets: int, liabilities: int, equity: int, current_earnings: int, liabilities_and_equity: int}, balanced: bool}
     */
    public function balanceSheet(Society $society, CarbonImmutable $asOf): array
    {
        $groups = ['asset' => [], 'liability' => [], 'equity' => []];
        $earnings = 0;
        foreach ($this->trialBalance($society, $asOf) as $row) {
            if ($row['type'] === 'income' || $row['type'] === 'expense') {
                $earnings -= $row['balance'];

                continue;
            }
            $amount = $row['type'] === 'asset' ? $row['balance'] : -$row['balance'];
            $groups[$row['type']][] = [...$row, 'amount' => $amount];
        }
        $sum = fn (array $rows): int => array_sum(array_column($rows, 'amount'));
        $totals = [
            'assets' => $sum($groups['asset']),
            'liabilities' => $sum($groups['liability']),
            'equity' => $sum($groups['equity']) + $earnings,
            'current_earnings' => $earnings,
        ];
        $totals['liabilities_and_equity'] = $totals['liabilities'] + $totals['equity'];

        return ['assets' => $groups['asset'], 'liabilities' => $groups['liability'], 'equity' => $groups['equity'],
            'totals' => $totals, 'balanced' => $totals['assets'] === $totals['liabilities_and_equity']];
    }

    /** @return array{0: int, 1: int} Total debits and credits through the date. */
    public function postedTotals(Society $society, CarbonImmutable $asOf): array
    {
        /** @var stdClass $row */
        $row = DB::table('journal_lines as line')->join('journal_entries as entry', 'entry.id', '=', 'line.journal_entry_id')
            ->where('entry.society_id', $society->id)->where('entry.effective_on', '<=', $asOf->toDateString())
            ->selectRaw("COALESCE(SUM(CASE WHEN line.side = 'debit' THEN line.amount_paisa ELSE 0 END), 0) as debit, COALESCE(SUM(CASE WHEN line.side = 'credit' THEN line.amount_paisa ELSE 0 END), 0) as credit")
            ->first();

        return [(int) $row->debit, (int) $row->credit];
    }
}
