<?php

namespace App\Http\Controllers;

use App\Actions\FinancialPosition;
use App\Http\Controllers\Settings\MembershipReviewController;
use App\Models\Member;
use App\Models\MembershipApplication;
use App\Models\Society;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('dashboard', [
            'membershipOverview' => fn (): ?array => $request->user()->can(MembershipReviewController::VIEW)
                ? $this->membershipOverview()
                : null,
            'financialOverview' => fn (): ?array => $request->user()->hasPermission(FinancialPosition::PERMISSION)
                ? $this->financialOverview()
                : null,
        ]);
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
        $cash = (int) collect($sheet['assets'])->filter(fn (array $row): bool => (bool) DB::table('ledger_accounts')
            ->where('id', $row['id'])->value('enforce_nonnegative_balance'))->sum('amount');
        $allocated = DB::table('contribution_allocations')->whereNull('reversal_journal_entry_id')
            ->selectRaw('contribution_obligation_id, SUM(amount_paisa) as paid')->groupBy('contribution_obligation_id');
        $obligations = DB::table('contribution_obligations as obligation')->leftJoinSub($allocated, 'paid', 'paid.contribution_obligation_id', '=', 'obligation.id')
            ->where('obligation.society_id', $society->id);

        return array_map(fn (int $value): string => (string) $value, [
            'cash' => $cash,
            'shares' => $live('share_transactions'),
            'savings' => $live('savings_transactions'),
            'advances' => $live('member_advance_movements'),
            'monthCollections' => (int) DB::table('receipts')->where('society_id', $society->id)->whereNull('reversal_journal_entry_id')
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
