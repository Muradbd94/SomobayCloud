<?php

namespace App\Actions;

use App\Models\Society;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Per-project investment results from posted records only.
 * Outstanding principal = disbursed − recovered − impaired. Net profit = project-tagged income − expenses
 * (impairment is already an expense, so it is not subtracted twice). Simple ROI = net profit ÷ disbursed × 100.
 */
class ProjectResults
{
    /** @return list<array{id: int, name: string, disbursed: int, recovered: int, impaired: int, outstanding: int, revenue: int, expenses: int, net: int, roi_basis_points: ?int}> */
    public function all(Society $society, CarbonImmutable $through): array
    {
        $date = $through->toDateString();
        $disbursed = DB::table('investment_disbursements as disbursement')
            ->join('investment_proposals as proposal', 'proposal.id', '=', 'disbursement.investment_proposal_id')
            ->join('journal_entries as entry', 'entry.id', '=', 'disbursement.journal_entry_id')
            ->where('entry.effective_on', '<=', $date)->groupBy('proposal.investment_project_id')
            ->get(['proposal.investment_project_id as project', DB::raw('SUM(disbursement.amount_paisa) as amount')])
            ->mapWithKeys(fn (object $row): array => [(int) $row->project => (int) $row->amount]);
        $movements = DB::table('investment_principal_movements as movement')
            ->join('investment_disbursements as disbursement', 'disbursement.id', '=', 'movement.investment_disbursement_id')
            ->join('investment_proposals as proposal', 'proposal.id', '=', 'disbursement.investment_proposal_id')
            ->whereNotNull('movement.journal_entry_id')->where('movement.effective_on', '<=', $date)
            ->groupBy('proposal.investment_project_id', 'movement.kind')
            ->get(['proposal.investment_project_id as project', 'movement.kind', DB::raw('SUM(movement.amount_paisa) as amount')]);
        $report = app(SocietyProfitLoss::class);

        $rows = [];
        foreach (DB::table('investment_projects')->where('society_id', $society->id)->orderBy('name')->get(['id', 'name']) as $project) {
            $id = (int) $project->id;
            $recovered = (int) $movements->where('project', $id)->where('kind', 'recovery')->sum('amount');
            $impaired = (int) $movements->where('project', $id)->where('kind', 'impairment')->sum('amount');
            $out = (int) ($disbursed[$id] ?? 0);
            $pl = $report->forProject($society, $id, CarbonImmutable::parse('1900-01-01'), $through);
            $net = (int) $pl['net'];
            $rows[] = [
                'id' => $id, 'name' => (string) $project->name, 'disbursed' => $out, 'recovered' => $recovered, 'impaired' => $impaired,
                'outstanding' => $out - $recovered - $impaired, 'revenue' => (int) $pl['revenue'], 'expenses' => (int) $pl['expenses'], 'net' => $net,
                // Basis points rounded toward zero; null when nothing has been disbursed.
                'roi_basis_points' => $out === 0 ? null : intdiv($net * 10_000, $out),
            ];
        }

        return $rows;
    }
}
