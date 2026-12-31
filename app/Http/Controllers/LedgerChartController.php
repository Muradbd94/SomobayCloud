<?php

namespace App\Http\Controllers;

use App\Actions\ManageLedgerChart;
use App\Models\Society;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use stdClass;

class LedgerChartController extends Controller
{
    private const ERRORS = [
        'An account with this code already exists.' => 'exists',
        'The account was not found.' => 'not_found',
        'The account is already inactive.' => 'inactive',
        'The account is already active.' => 'active',
        'Only an account with a zero balance can be deactivated.' => 'balance',
    ];

    public function index(Request $request, ManageLedgerChart $chart): Response
    {
        $actor = $request->user();
        $canPropose = $actor->hasPermission(ManageLedgerChart::PROPOSE);
        $canReview = $actor->hasPermission(ManageLedgerChart::REVIEW);
        abort_unless($canPropose || $canReview, 403);
        $society = $this->society();
        $english = app()->isLocale('en');
        $label = fn (?string $bn, ?string $en): string => (string) ($english ? ($en ?? $bn) : ($bn ?? $en));

        $proposals = DB::table('ledger_chart_proposals as proposal')
            ->join('users as submitter', 'submitter.id', '=', 'proposal.submitted_by')
            ->leftJoin('users as reviewer', 'reviewer.id', '=', 'proposal.reviewed_by')
            ->where('proposal.society_id', $society->id)->latest('proposal.id')
            ->paginate(10, ['proposal.*', 'submitter.name as submitter_name', 'reviewer.name as reviewer_name']);
        $items = DB::table('ledger_chart_proposal_items as item')
            ->leftJoin('ledger_accounts as account', 'account.id', '=', 'item.ledger_account_id')
            ->whereIn('item.ledger_chart_proposal_id', $proposals->pluck('id'))->orderBy('item.id')
            ->get(['item.*', 'account.code as account_code', 'account.name as account_name', 'account.name_en as account_name_en'])
            ->groupBy('ledger_chart_proposal_id');

        return Inertia::render('accounting/chart', [
            'copy' => __('ledger-chart'),
            'canPropose' => $canPropose,
            'starterCount' => $canPropose ? count($chart->starterItems($society)) : 0,
            'accounts' => DB::table('ledger_accounts')->where('society_id', $society->id)->orderBy('code')->get()
                ->map(fn (stdClass $account): array => [
                    'id' => $account->id, 'code' => $account->code, 'name' => $label($account->name, $account->name_en),
                    'type' => $account->type, 'active' => (bool) $account->is_active,
                    'nonnegative' => (bool) $account->enforce_nonnegative_balance,
                ]),
            'proposals' => $proposals->through(fn (stdClass $proposal): array => [
                'id' => $proposal->id,
                'evidence' => $proposal->evidence_reference,
                'submitter' => $proposal->submitter_name,
                'reviewer' => $proposal->reviewer_name,
                'decision' => $proposal->decision_reference,
                'approved' => $proposal->approved === null ? null : (bool) $proposal->approved,
                'canReview' => $canReview && $proposal->reviewed_at === null && (int) $proposal->submitted_by !== $actor->id,
                'items' => $items->get($proposal->id, collect())->map(fn (stdClass $item): array => [
                    'action' => $item->action,
                    'code' => $item->code ?? $item->account_code,
                    'name' => $item->name === null ? $label($item->account_name, $item->account_name_en) : $label($item->name, $item->name_en),
                    'type' => $item->type,
                    'nonnegative' => (bool) $item->enforce_nonnegative_balance,
                ])->values(),
            ]),
        ]);
    }

    public function store(Request $request, ManageLedgerChart $chart): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['create', 'rename', 'deactivate', 'reactivate', 'starter'])],
            'account' => ['exclude_if:action,create', 'exclude_if:action,starter', 'required', 'integer', 'min:1'],
            'code' => ['exclude_unless:action,create', 'required', 'string', 'max:32', 'regex:/\A[0-9A-Za-z][0-9A-Za-z._-]*\z/'],
            'type' => ['exclude_unless:action,create', 'required', Rule::in(['asset', 'liability', 'equity', 'income', 'expense'])],
            'nonnegative' => ['exclude_unless:action,create', 'boolean'],
            'name' => [Rule::requiredIf(in_array($request->input('action'), ['create', 'rename'], true)), 'nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'evidence' => ['required', 'string', 'max:255'],
        ]);
        $society = $this->society();
        $items = $data['action'] === 'starter' ? $chart->starterItems($society) : [[
            'action' => $data['action'],
            'ledger_account_id' => isset($data['account']) ? (int) $data['account'] : null,
            'code' => $data['code'] ?? null,
            'type' => $data['type'] ?? null,
            'enforce_nonnegative_balance' => (bool) ($data['nonnegative'] ?? false),
            'name' => $data['name'] ?? null,
            'name_en' => $data['name_en'] ?? null,
        ]];
        if ($items === []) {
            throw ValidationException::withMessages(['action' => __('ledger-chart.errors.starter_empty')]);
        }

        try {
            $chart->propose($society, $request->user(), $items, $data['evidence']);
        } catch (InvalidArgumentException $error) {
            if (str_contains($error->getMessage(), 'nonnegative')) {
                throw ValidationException::withMessages(['nonnegative' => __('ledger-chart.errors.nonnegative')]);
            }
            throw $error;
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['action' => __('ledger-chart.errors.'.(self::ERRORS[$error->getMessage()] ?? 'stale'))]);
        }

        return to_route('ledger-chart.index');
    }

    public function review(Request $request, int $proposal, ManageLedgerChart $chart): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'boolean'], 'decision' => ['required', 'string', 'max:255']]);
        try {
            $chart->review($this->society(), $request->user(), $proposal, (bool) $data['approved'], $data['decision']);
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['approved' => __('ledger-chart.errors.'.(self::ERRORS[$error->getMessage()] ?? 'stale'))]);
        }

        return to_route('ledger-chart.index');
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
