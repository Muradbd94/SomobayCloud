<?php

namespace App\Http\Controllers;

use App\Actions\FundingReconciliation;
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

class FundingReconciliationController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();
        $canPropose = $actor->hasPermission(FundingReconciliation::PROPOSE);
        $canReview = $actor->hasPermission(FundingReconciliation::REVIEW);
        abort_unless($canPropose || $canReview, 403);
        $society = $this->society();

        return Inertia::render('projects/funding-reconciliation', [
            'copy' => __('funding-reconciliation'),
            'canPropose' => $canPropose,
            'accounts' => $canPropose ? DB::table('ledger_accounts')->where('society_id', $society->id)
                ->where('type', 'asset')->where('is_active', true)->where('enforce_nonnegative_balance', true)
                ->orderBy('code')->get(['id', 'code', 'name']) : [],
            'records' => DB::table('funding_reconciliations as record')
                ->join('ledger_accounts as account', 'account.id', '=', 'record.ledger_account_id')
                ->where('account.society_id', $society->id)
                ->latest('record.id')
                ->paginate(20, ['record.*', 'account.name as account_name'])
                ->through(fn (stdClass $record): array => [
                    'id' => $record->id,
                    'accountId' => $record->ledger_account_id,
                    'account' => $record->account_name,
                    'date' => $record->statement_on,
                    'reference' => $record->statement_reference,
                    'balance' => (string) $record->statement_paisa,
                    'approved' => $record->approved === null ? null : (bool) $record->approved,
                    'decisionReference' => $record->decision_reference,
                    'canReview' => $canReview && $record->reviewed_at === null && (int) $record->submitted_by !== $actor->id,
                ]),
        ]);
    }

    public function store(Request $request, FundingReconciliation $workflow): RedirectResponse
    {
        TakaInput::normalize($request, ['balance']);

        $data = $request->validate([
            'account' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'balance' => ['required', 'integer', 'min:0'],
            'reference' => ['required', 'string', 'max:255'],
        ]);
        $workflow->propose($this->society(), $request->user(), (int) $data['account'],
            CarbonImmutable::parse($data['date']), (int) $data['balance'], $data['reference']);

        return to_route('funding-reconciliation.index');
    }

    public function decide(Request $request, int $account, int $record, FundingReconciliation $workflow): RedirectResponse
    {
        $data = $request->validate([
            'approved' => ['required', 'boolean'],
            'decision_reference' => ['required', 'string', 'max:255'],
        ]);

        try {
            $workflow->decide($this->society(), $request->user(), $account, $record,
                (bool) $data['approved'], $data['decision_reference']);
        } catch (DomainException) {
            throw ValidationException::withMessages(['approved' => __('funding-reconciliation.review_error')]);
        }

        return to_route('funding-reconciliation.index');
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
