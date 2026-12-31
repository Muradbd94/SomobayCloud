<?php

namespace App\Actions;

use App\Models\Society;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SocietyProfitLoss
{
    public const PERMISSION = 'view_society_profit_loss';

    public const PROJECT_PERMISSION = 'view_project_profit_loss';

    /** @return array{revenue: string, expenses: string, net: string, entries: int} */
    public function forProject(Society $society, int $projectId, CarbonImmutable $from, CarbonImmutable $through): array
    {
        DB::table('investment_projects')->where('society_id', $society->id)->where('id', $projectId)->firstOrFail();

        return $this->totals($society, $from, $through, $projectId);
    }

    /** @return array{revenue: string, expenses: string, net: string, entries: int} */
    public function calculate(Society $society, CarbonImmutable $from, CarbonImmutable $through): array
    {
        return $this->totals($society, $from, $through, null);
    }

    /** @return array{revenue: string, expenses: string, net: string, entries: int} */
    private function totals(Society $society, CarbonImmutable $from, CarbonImmutable $through, ?int $projectId): array
    {
        if ($from->greaterThan($through)) {
            throw new InvalidArgumentException('The reporting start date must precede or equal the end date.');
        }

        $totals = DB::table('journal_entries as entry')
            ->join('journal_lines as line', 'line.journal_entry_id', '=', 'entry.id')
            ->join('ledger_accounts as account', function ($join): void {
                $join->on('account.id', '=', 'line.ledger_account_id')
                    ->on('account.society_id', '=', 'entry.society_id');
            })
            ->where('entry.society_id', $society->id)
            ->where('entry.is_closing', false)
            ->whereBetween('entry.effective_on', [$from->toDateString(), $through->toDateString()])
            ->whereIn('account.type', ['income', 'expense'])
            ->when($projectId !== null, fn ($query) => $query->where('entry.investment_project_id', $projectId))
            ->selectRaw(<<<'SQL'
                COALESCE(SUM(CASE WHEN account.type = 'income' THEN
                    CASE WHEN line.side = 'credit' THEN CAST(line.amount_paisa AS DECIMAL(30, 0))
                    ELSE -CAST(line.amount_paisa AS DECIMAL(30, 0)) END ELSE 0 END), 0) AS revenue,
                COALESCE(SUM(CASE WHEN account.type = 'expense' THEN
                    CASE WHEN line.side = 'debit' THEN CAST(line.amount_paisa AS DECIMAL(30, 0))
                    ELSE -CAST(line.amount_paisa AS DECIMAL(30, 0)) END ELSE 0 END), 0) AS expenses,
                COUNT(DISTINCT entry.id) AS entries
                SQL);

        $result = DB::query()->fromSub($totals, 'totals')
            ->selectRaw('revenue, expenses, revenue - expenses AS net, entries')->firstOrFail();

        return [
            'revenue' => (string) $result->revenue,
            'expenses' => (string) $result->expenses,
            'net' => (string) $result->net,
            'entries' => (int) $result->entries,
        ];
    }
}
