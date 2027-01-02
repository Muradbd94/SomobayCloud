<?php

namespace App\Http\Controllers;

use App\Actions\InvestmentPrincipalMovement;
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

class InvestmentPrincipalMovementController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();
        $canSubmit = $actor->hasPermission(InvestmentPrincipalMovement::SUBMIT);
        $canPost = $actor->hasPermission(InvestmentPrincipalMovement::POST) && $actor->hasPermission(PostJournal::PERMISSION);
        abort_unless($canSubmit || $canPost, 403);
        $society = $this->society();
        $disbursements = DB::table('investment_disbursements as disbursement')
            ->join('investment_proposals as proposal', 'proposal.id', '=', 'disbursement.investment_proposal_id')
            ->join('investment_projects as project', 'project.id', '=', 'proposal.investment_project_id')
            ->where('project.society_id', $society->id)->whereNotNull('disbursement.journal_entry_id');

        return Inertia::render('projects/principal-movements', [
            'copy' => __('investment-principal'),
            'canSubmit' => $canSubmit,
            'disbursements' => $canSubmit ? (clone $disbursements)->latest('disbursement.id')->get([
                'disbursement.id', 'disbursement.payment_reference as reference', 'project.name',
            ]) : [],
            'accounts' => $canSubmit ? DB::table('ledger_accounts')->where('society_id', $society->id)->where('is_active', true)
                ->where(fn ($query) => $query->where('type', 'expense')->orWhere(
                    fn ($assets) => $assets->where('type', 'asset')->where('enforce_nonnegative_balance', true),
                ))->orderBy('code')->get(['id', 'name', 'type']) : [],
            'records' => $disbursements->join('investment_principal_movements as movement', 'movement.investment_disbursement_id', '=', 'disbursement.id')
                ->join('ledger_accounts as offset', 'offset.id', '=', 'movement.offset_account_id')
                ->latest('movement.id')->paginate(20, ['movement.*', 'project.name as project_name', 'offset.name as offset_name',
                    'disbursement.payment_reference as payment_reference'])
                ->through(fn (stdClass $row): array => [
                    'id' => $row->id, 'disbursement' => $row->investment_disbursement_id,
                    'project' => $row->project_name, 'account' => $row->offset_name, 'kind' => $row->kind,
                    'date' => $row->effective_on, 'amount' => (string) $row->amount_paisa,
                    'evidence' => $row->evidence_reference, 'paymentReference' => $row->payment_reference,
                    'journalId' => $row->journal_entry_id,
                    'canPost' => $canPost && $row->journal_entry_id === null && (int) $row->submitted_by !== $actor->id,
                ]),
        ]);
    }

    public function store(Request $request, InvestmentPrincipalMovement $workflow): RedirectResponse
    {
        TakaInput::normalize($request, ['amount']);

        $data = $request->validate([
            'disbursement' => ['required', 'integer', 'min:1'],
            'kind' => ['required', 'in:recovery,impairment'],
            'account' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'integer', 'between:1,1000000000000'],
            'evidence' => ['required', 'string', 'max:255'],
        ]);

        try {
            $workflow->submit($this->society(), $request->user(), (int) $data['disbursement'], $data['kind'],
                (int) $data['account'], CarbonImmutable::parse($data['date']), (int) $data['amount'], $data['evidence']);
        } catch (DomainException) {
            throw ValidationException::withMessages(['principal' => __('investment-principal.blocked')]);
        }

        return to_route('investment-principal.index');
    }

    public function post(Request $request, int $disbursement, int $movement, InvestmentPrincipalMovement $workflow): RedirectResponse
    {
        $data = $request->validate(['decision_reference' => ['required', 'string', 'max:255']]);

        try {
            $workflow->post($this->society(), $request->user(), $disbursement, $movement, $data['decision_reference']);
        } catch (DomainException) {
            throw ValidationException::withMessages(['principal' => __('investment-principal.blocked')]);
        }

        return to_route('investment-principal.index');
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
