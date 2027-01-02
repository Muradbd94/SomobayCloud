<?php

namespace App\Http\Controllers;

use App\Actions\InvestmentFundingControls;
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

class InvestmentFundingControlsController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();
        $canSubmit = $actor->hasPermission(InvestmentFundingControls::SUBMIT);
        $canReview = $actor->hasPermission(InvestmentFundingControls::REVIEW);
        abort_unless($canSubmit || $canReview, 403);
        $society = $this->society();

        return Inertia::render('projects/funding-controls', [
            'copy' => __('investment-funding-controls'),
            'canSubmit' => $canSubmit,
            'accounts' => $canSubmit ? DB::table('ledger_accounts')->where('society_id', $society->id)
                ->where('type', 'asset')->where('is_active', true)->where('enforce_nonnegative_balance', true)
                ->orderBy('code')->get(['id', 'name']) : [],
            'projects' => $canSubmit ? DB::table('investment_proposals as proposal')
                ->join('investment_projects as project', 'project.id', '=', 'proposal.investment_project_id')
                ->where('project.society_id', $society->id)->where('proposal.status', 'approved')
                ->orderBy('project.name')->get(['proposal.id', 'project.name']) : [],
            'records' => DB::table('investment_funding_controls as controls')
                ->leftJoin('ledger_accounts as account', 'account.id', '=', 'controls.cash_account_id')
                ->leftJoin('investment_proposals as proposal', 'proposal.id', '=', 'controls.proposal_id')
                ->leftJoin('investment_projects as project', 'project.id', '=', 'proposal.investment_project_id')
                ->where('controls.society_id', $society->id)->latest('controls.id')
                ->paginate(20, ['controls.*', 'account.name as account_name', 'project.name as project_name'])
                ->through(fn (stdClass $row): array => [
                    'id' => $row->id, 'name' => $row->account_name ?? $row->project_name,
                    'kind' => $row->cash_account_id === null ? 'project' : 'cash',
                    'date' => $row->effective_on, 'restricted' => (string) $row->restricted_paisa,
                    'committed' => (string) $row->committed_paisa, 'evidence' => $row->evidence_reference,
                    'approved' => $row->approved === null ? null : (bool) $row->approved,
                    'decision' => $row->decision_reference,
                    'canReview' => $canReview && $row->reviewed_at === null && (int) $row->submitted_by !== $actor->id,
                ]),
        ]);
    }

    public function store(Request $request, InvestmentFundingControls $controls): RedirectResponse
    {
        TakaInput::normalize($request, ['restricted', 'committed']);

        $data = $request->validate([
            'kind' => ['required', 'in:cash,project'],
            'scope' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d'],
            'restricted' => ['required_if:kind,cash', 'prohibited_if:kind,project', 'nullable', 'integer', 'between:0,1000000000000'],
            'committed' => ['required', 'integer', 'between:0,1000000000000'],
            'evidence' => ['required', 'string', 'max:255'],
        ]);
        $scope = (int) $data['scope'];
        $isCash = $data['kind'] === 'cash';
        $controls->submit($this->society(), $request->user(), $isCash ? $scope : null, $isCash ? null : $scope,
            CarbonImmutable::parse($data['date']), (int) ($data['restricted'] ?? 0), (int) $data['committed'], $data['evidence']);

        return to_route('investment-funding-controls.index');
    }

    public function review(Request $request, int $control, InvestmentFundingControls $controls): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'boolean'], 'reference' => ['required', 'string', 'max:255']]);
        try {
            $controls->review($this->society(), $request->user(), $control, (bool) $data['approved'], $data['reference']);
        } catch (DomainException) {
            throw ValidationException::withMessages(['approved' => __('investment-funding-controls.already_reviewed')]);
        }

        return to_route('investment-funding-controls.index');
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
