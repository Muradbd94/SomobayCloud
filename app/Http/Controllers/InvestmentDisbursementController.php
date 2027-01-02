<?php

namespace App\Http\Controllers;

use App\Actions\InvestmentDisbursement;
use App\Actions\PostJournal;
use App\Models\Society;
use App\Support\TakaInput;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class InvestmentDisbursementController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();
        $canSubmit = $actor->hasPermission(InvestmentDisbursement::SUBMIT);
        $canPost = $actor->hasPermission(InvestmentDisbursement::POST) && $actor->hasPermission(PostJournal::PERMISSION);
        abort_unless($canSubmit || $canPost, 403);
        $societyId = $this->society()->id;
        $accounts = DB::table('ledger_accounts')->where('society_id', $societyId)
            ->where('type', 'asset')->where('is_active', true)->orderBy('code');

        return Inertia::render('projects/disbursements', [
            'copy' => __('investment-disbursement'),
            'canSubmit' => $canSubmit,
            'projects' => $canSubmit ? DB::table('investment_proposals as proposal')
                ->join('investment_projects as project', 'project.id', '=', 'proposal.investment_project_id')
                ->where('project.society_id', $societyId)->where('proposal.status', 'approved')
                ->orderBy('project.name')->get(['proposal.id', 'project.name']) : [],
            'cashAccounts' => $canSubmit ? (clone $accounts)->where('enforce_nonnegative_balance', true)->get(['id', 'name']) : [],
            'investmentAccounts' => $canSubmit ? $accounts->where('enforce_nonnegative_balance', false)->get(['id', 'name']) : [],
            'records' => DB::table('investment_disbursements as record')
                ->join('investment_proposals as proposal', 'proposal.id', '=', 'record.investment_proposal_id')
                ->join('investment_projects as project', 'project.id', '=', 'proposal.investment_project_id')
                ->join('ledger_accounts as cash', 'cash.id', '=', 'record.cash_account_id')
                ->join('ledger_accounts as investment', 'investment.id', '=', 'record.investment_account_id')
                ->where('project.society_id', $societyId)->latest('record.id')
                ->paginate(20, ['record.*', 'project.name as project_name', 'cash.name as cash_name', 'investment.name as investment_name'])
                ->through(fn (stdClass $row): array => [
                    'id' => $row->id,
                    'project' => $row->project_name,
                    'cash' => $row->cash_name,
                    'investment' => $row->investment_name,
                    'date' => $row->effective_on,
                    'amount' => (string) $row->amount_paisa,
                    'funding' => array_map(strval(...), json_decode($row->funding, true, flags: JSON_THROW_ON_ERROR)),
                    'reference' => $row->funding_reference,
                    'paymentReference' => $row->payment_reference,
                    'journalId' => $row->journal_entry_id,
                    'canPost' => $canPost && $row->journal_entry_id === null && (int) $row->submitted_by !== $actor->id,
                ]),
        ]);
    }

    public function store(Request $request, InvestmentDisbursement $workflow): RedirectResponse
    {
        TakaInput::normalize($request, ['amount', 'restricted', 'committed', 'budget_committed', 'concentration_base', 'exposure']);

        $data = $request->validate([
            'proposal' => ['required', 'integer', 'min:1'],
            'cash' => ['required', 'integer', 'min:1'],
            'investment' => ['required', 'integer', 'min:1', 'different:cash'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'integer', 'between:1,1000000000000'],
            'reference' => ['required', 'string', 'max:255'],
            'restricted' => ['required', 'integer', 'min:0'],
            'committed' => ['required', 'integer', 'min:0'],
            'budget_committed' => ['required', 'integer', 'min:0'],
            'concentration_base' => ['required', 'integer', 'min:0'],
            'exposure' => ['required', 'integer', 'min:0'],
        ]);

        try {
            $workflow->submit($this->society(), $request->user(), (int) $data['proposal'], (int) $data['cash'],
                (int) $data['investment'], CarbonImmutable::parse($data['date']), (int) $data['amount'], [
                    'restricted' => (int) $data['restricted'],
                    'committed' => (int) $data['committed'],
                    'budget_committed' => (int) $data['budget_committed'],
                    'concentration_base' => (int) $data['concentration_base'],
                    'exposure' => (int) $data['exposure'],
                ], $data['reference']);
        } catch (DomainException) {
            throw ValidationException::withMessages(['funding' => __('investment-disbursement.blocked')]);
        }

        return to_route('investment-disbursements.index');
    }

    public function post(Request $request, int $disbursement, InvestmentDisbursement $workflow): RedirectResponse
    {
        $data = $request->validate([
            'decision_reference' => ['required', 'string', 'max:255'],
            'payment_reference' => ['required', 'string', 'max:255'],
        ]);

        try {
            $workflow->post($this->society(), $request->user(), $disbursement, $data['decision_reference'], $data['payment_reference']);
        } catch (DomainException) {
            throw ValidationException::withMessages(['funding' => __('investment-disbursement.blocked')]);
        }

        return to_route('investment-disbursements.index');
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
