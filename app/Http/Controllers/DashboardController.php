<?php

namespace App\Http\Controllers;

use App\Actions\CollectorCash;
use App\Actions\FinanceVouchers;
use App\Actions\FinancialPosition;
use App\Actions\InvestmentDisbursement;
use App\Actions\PostJournal;
use App\Actions\ReverseReceipt;
use App\Http\Controllers\Settings\MembershipReviewController;
use App\Models\Member;
use App\Models\MembershipApplication;
use App\Models\Society;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if ($user->member_number !== null && $user->isOrdinaryMemberAccount()
            && Member::query()->where('member_number', $user->member_number)
                ->whereIn('society_id', Society::query()->where('code', 'kalinagar')->select('id'))->exists()) {
            return to_route('portal.home');
        }

        return Inertia::render('dashboard', [
            'membershipOverview' => fn (): ?array => $request->user()->can(MembershipReviewController::VIEW)
                ? $this->membershipOverview()
                : null,
            'financialOverview' => fn (): ?array => $request->user()->hasPermission(FinancialPosition::PERMISSION)
                ? $this->financialOverview()
                : null,
            'pendingApprovals' => fn (): ?array => $this->pendingApprovals($request->user()),
            'collectionTrend' => fn (): ?array => $request->user()->hasPermission(FinancialPosition::PERMISSION)
                ? $this->collectionTrend() : null,
        ]);
    }

    /** @return list<array{period: string, received: string, expected: string}> */
    private function collectionTrend(): array
    {
        $society = Society::query()->where('code', 'kalinagar')->firstOrFail();
        $today = now()->toImmutable();
        $first = $today->startOfMonth()->subMonths(5);
        $received = DB::table('receipts')->where('society_id', $society->id)->where('category', 'contribution')
            ->whereNull('reversal_journal_entry_id')->whereBetween('effective_on', [$first->toDateString(), $today->toDateString()])
            ->selectRaw('SUBSTR(effective_on, 1, 7) AS month_key, SUM(amount_paisa) AS total')->groupBy('month_key')->pluck('total', 'month_key');
        $expected = DB::table('contribution_obligations')->where('society_id', $society->id)
            ->whereBetween('period', [$first->toDateString(), $today->startOfMonth()->toDateString()])
            ->selectRaw('SUBSTR(period, 1, 7) AS month_key, SUM(amount_paisa) AS total')->groupBy('month_key')->pluck('total', 'month_key');
        if ($received->isEmpty() && $expected->isEmpty()) {
            return [];
        }

        return array_map(function (int $offset) use ($first, $received, $expected): array {
            $period = $first->addMonths($offset)->format('Y-m');

            return ['period' => $period, 'received' => (string) ($received[$period] ?? 0), 'expected' => (string) ($expected[$period] ?? 0)];
        }, range(0, 5));
    }

    /** @return list<array{label: string, count: int, url: string}>|null */
    private function pendingApprovals(User $actor): ?array
    {
        $canPost = $actor->hasPermission(PostJournal::PERMISSION);
        $canReviewMembers = $actor->hasPermission(MembershipReviewController::PERMISSION);
        $canPostInvestments = $canPost && $actor->hasPermission(InvestmentDisbursement::POST);
        $reviewable = [
            ['vouchers', 'submitted_by', FinanceVouchers::REVIEW, 'finance-vouchers.index', 'finance-vouchers.title'],
            ['cash_handovers', 'collector_id', CollectorCash::CONFIRM, 'collector-register.index', 'collector-register.pending'],
            ['receipt_reversal_requests', 'requested_by', ReverseReceipt::REVIEW, 'receipt-reversals.index', 'receipt-reversals.title'],
        ];
        $items = null;
        $societyId = fn () => Society::query()->where('code', 'kalinagar')->firstOrFail()->id;
        $id = null;

        foreach ($reviewable as [$table, $owner, $permission, $route, $label]) {
            if (! $actor->hasPermission($permission) || ($table === 'cash_handovers' && ! $canPost)) {
                continue;
            }

            $id ??= $societyId();
            $items ??= [];
            $items[] = ['label' => __($label), 'url' => route($route), 'count' => DB::table($table)
                ->where('society_id', $id)->whereNull('reviewed_at')->where($owner, '<>', $actor->id)->count()];
        }
        if ($canReviewMembers) {
            $id ??= $societyId();
            $items ??= [];
            $count = MembershipApplication::query()->where('society_id', $id)
                ->where('submitted_by', '<>', $actor->id)
                ->where(fn ($query) => $query->where(fn ($pending) => $pending->where('status', 'pending')->has('documents'))
                    ->orWhere(fn ($verified) => $verified->where('status', 'verified')
                        ->whereDoesntHave('documents', fn ($documents) => $documents->where('uploaded_by', $actor->id))
                        ->whereDoesntHave('events', fn ($events) => $events->where('to_status', 'verified')->where('actor_id', $actor->id))))
                ->count();
            $items[] = ['label' => __('membership-applications.title'), 'url' => route('membership-applications.index'), 'count' => $count];
        }
        if ($canPostInvestments) {
            $id ??= $societyId();
            $items ??= [];
            $items[] = [
                'label' => __('investment-disbursement.title'),
                'url' => route('investment-disbursements.index'),
                'count' => DB::table('investment_disbursements as item')
                    ->join('investment_proposals as proposal', 'proposal.id', '=', 'item.investment_proposal_id')
                    ->join('investment_projects as project', 'project.id', '=', 'proposal.investment_project_id')
                    ->where('project.society_id', $id)->whereNull('item.journal_entry_id')->where('item.submitted_by', '<>', $actor->id)->count(),
            ];
        }

        return $items === null ? null : array_values(array_filter($items, fn (array $item): bool => $item['count'] > 0));
    }

    /**
     * Ledger and subledger figures as of today; no stored balances are used.
     *
     * @return array<string, string>
     */
    private function financialOverview(): array
    {
        $society = Society::query()->where('code', 'kalinagar')->firstOrFail();
        $today = now()->toImmutable();
        $sheet = app(FinancialPosition::class)->balanceSheet($society, $today);
        $live = fn (string $table): int => (int) DB::table($table)->where('society_id', $society->id)->whereNull('reversal_journal_entry_id')->sum('amount_paisa');
        $cashIds = DB::table('ledger_accounts')->where('society_id', $society->id)
            ->where('enforce_nonnegative_balance', true)->pluck('id')->flip();
        $cash = (int) collect($sheet['assets'])->filter(fn (array $row): bool => $cashIds->has($row['id']))->sum('amount');
        $allocated = DB::table('contribution_allocations')->whereNull('reversal_journal_entry_id')
            ->selectRaw('contribution_obligation_id, SUM(amount_paisa) as paid')->groupBy('contribution_obligation_id');
        $obligations = DB::table('contribution_obligations as obligation')->leftJoinSub($allocated, 'paid', 'paid.contribution_obligation_id', '=', 'obligation.id')
            ->where('obligation.society_id', $society->id);

        return array_map(fn (int $value): string => (string) $value, [
            'cash' => $cash,
            'shares' => $live('share_transactions'),
            'savings' => $live('savings_transactions'),
            'advances' => $live('member_advance_movements'),
            'monthCollections' => (int) DB::table('receipts')->where('society_id', $society->id)->where('category', 'contribution')
                ->whereNull('reversal_journal_entry_id')
                ->whereBetween('effective_on', [$today->startOfMonth()->toDateString(), $today->toDateString()])->sum('amount_paisa'),
            'monthExpected' => (int) (clone $obligations)->where('obligation.period', $today->startOfMonth()->toDateString())->sum('obligation.amount_paisa'),
            'overdue' => (int) (clone $obligations)->where('obligation.due_on', '<', $today->toDateString())
                ->sum(DB::raw('obligation.amount_paisa - COALESCE(paid.paid, 0)')),
            'assets' => $sheet['totals']['assets'],
            'liabilities' => $sheet['totals']['liabilities'],
            'equity' => $sheet['totals']['equity'],
            'earnings' => $sheet['totals']['current_earnings'],
        ]);
    }

    /** @return array{registered: int, awaitingVerification: int, awaitingDecision: int} */
    private function membershipOverview(): array
    {
        $society = Society::query()->where('code', 'kalinagar')->firstOrFail();
        $applicants = MembershipApplication::query()->where('society_id', $society->id);

        return [
            'registered' => Member::query()->where('society_id', $society->id)->count(),
            'awaitingVerification' => (clone $applicants)->where('status', 'pending')->count(),
            'awaitingDecision' => $applicants->where('status', 'verified')->count(),
        ];
    }
}
