<?php

namespace App\Http\Middleware;

use App\Actions\AdmissionPolicy;
use App\Actions\BankReconciliation;
use App\Actions\CollectContribution;
use App\Actions\CollectorCash;
use App\Actions\ContributionAccounts;
use App\Actions\Dividends;
use App\Actions\FinanceVouchers;
use App\Actions\FinancialPosition;
use App\Actions\FundingReconciliation;
use App\Actions\InvestmentDisbursement;
use App\Actions\InvestmentFundingControls;
use App\Actions\InvestmentFundingPolicy;
use App\Actions\InvestmentPrincipalMovement;
use App\Actions\ManageAccountingPeriods;
use App\Actions\ManageLedgerChart;
use App\Actions\ManageMemberAccount;
use App\Actions\ManageRoleAccess;
use App\Actions\MemberImport;
use App\Actions\OpeningBalances;
use App\Actions\PostJournal;
use App\Actions\ProfitAppropriation;
use App\Actions\ProvisionAccount;
use App\Actions\ReverseJournal;
use App\Actions\ReverseReceipt;
use App\Actions\SocietyProfitLoss;
use App\Actions\ViewAs;
use App\Actions\YearEndClose;
use App\Http\Controllers\InvestmentProjectController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\Settings\ContributionPolicyController;
use App\Http\Controllers\Settings\MembershipApplicationController;
use App\Http\Controllers\Settings\MembershipReviewController;
use App\Http\Controllers\Settings\RegistrationReviewController;
use App\Http\Controllers\Settings\SocietyProfileController;
use App\Models\Society;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'localeCsrfToken' => fn () => $request->session()->token(),
            'societyBrand' => function (): array {
                $society = Society::query()->where('code', 'kalinagar')
                    ->first(['name_bn', 'name_en', 'logo_path']);

                return [
                    'name' => (app()->isLocale('bn') ? $society?->name_bn : $society?->name_en) ?? __('cooperative.name'),
                    'logoUrl' => $society?->logo_path === null ? null : route('society-logo.show'),
                ];
            },
            'appLocale' => app()->getLocale(),
            'ui' => __('interface'),
            'accountingPeriodsLabel' => ($request->user()?->hasPermission(ManageAccountingPeriods::MANAGE)
                || $request->user()?->hasPermission(ManageAccountingPeriods::REOPEN)) ? __('accounting-periods.title') : null,
            'dividendsLabel' => ($request->user()?->hasPermission(Dividends::REQUEST) || $request->user()?->hasPermission(Dividends::REVIEW)
                || $request->user()?->hasPermission(ProfitAppropriation::REQUEST) || $request->user()?->hasPermission(ProfitAppropriation::REVIEW))
                ? __('dividends.title') : null,
            'yearEndLabel' => ($request->user()?->hasPermission(YearEndClose::REQUEST) || $request->user()?->hasPermission(YearEndClose::REVIEW))
                ? __('year-end.title') : null,
            'projectResultsLabel' => $request->user()?->hasPermission(SocietyProfitLoss::PROJECT_PERMISSION) ? __('project-results.title') : null,
            'financialPositionLabel' => $request->user()?->hasPermission(FinancialPosition::PERMISSION) ? __('financial-position.title') : null,
            'financeVouchersLabel' => ($request->user()?->hasPermission(FinanceVouchers::SUBMIT)
                || $request->user()?->hasPermission(FinanceVouchers::REVIEW)) ? __('finance-vouchers.title') : null,
            'viewAs' => $request->attributes->get('view_as_actor') === null ? null : [
                'banner' => __('view-as.banner', ['name' => $request->user()?->name, 'actor' => $request->attributes->get('view_as_actor')->name]),
                'stop' => __('view-as.stop'),
            ],
            'viewAsLabel' => $request->attributes->get('view_as_actor') === null && $request->user()?->hasPermission(ViewAs::PERMISSION)
                ? __('view-as.title') : null,
            'bankReconciliationLabel' => ($request->user()?->hasPermission(BankReconciliation::SUBMIT) || $request->user()?->hasPermission(BankReconciliation::REVIEW))
                ? __('bank-reconciliation.title') : null,
            'memberImportLabel' => ($request->user()?->hasPermission(MemberImport::SUBMIT) || $request->user()?->hasPermission(MemberImport::REVIEW))
                ? __('member-import.title') : null,
            'meetingsLabel' => $request->user()?->hasPermission(MeetingController::PERMISSION) ? __('governance.title') : null,
            'noticesLabel' => $request->user()?->hasPermission(NoticeController::PERMISSION) ? __('notices.title') : null,
            'memberPortalLabel' => filled($request->user()?->member_number) ? __('member-portal.title') : null,
            'collectorRegisterLabel' => ($request->user()?->hasPermission(CollectorCash::SUBMIT) || $request->user()?->hasPermission(CollectorCash::CONFIRM)
                || $request->user()?->hasPermission(CollectorCash::VIEW_ALL)) ? __('collector-register.title') : null,
            'receiptReversalsLabel' => ($request->user()?->hasPermission(ReverseReceipt::REQUEST)
                || $request->user()?->hasPermission(ReverseReceipt::REVIEW)) ? __('receipt-reversals.title') : null,
            'contributionAccountsLabel' => ($request->user()?->hasPermission(ContributionAccounts::PROPOSE)
                || $request->user()?->hasPermission(ContributionAccounts::REVIEW)) ? __('contribution-accounts.title') : null,
            'admissionPolicyLabel' => ($request->user()?->hasPermission(AdmissionPolicy::PROPOSE)
                || $request->user()?->hasPermission(AdmissionPolicy::REVIEW)) ? __('admission-policy.title') : null,
            'ledgerChartLabel' => ($request->user()?->hasPermission(ManageLedgerChart::PROPOSE)
                || $request->user()?->hasPermission(ManageLedgerChart::REVIEW)) ? __('ledger-chart.title') : null,
            'openingBalancesLabel' => ($request->user()?->hasPermission(OpeningBalances::SUBMIT)
                || $request->user()?->hasPermission(OpeningBalances::REVIEW)) ? __('opening-balances.title') : null,
            'journalReversalsLabel' => ($request->user()?->hasPermission(ReverseJournal::REQUEST)
                || $request->user()?->hasPermission(ReverseJournal::REVIEW)) ? __('journal-reversals.title') : null,
            'investmentFundingControlsLabel' => ($request->user()?->hasPermission(InvestmentFundingControls::SUBMIT)
                || $request->user()?->hasPermission(InvestmentFundingControls::REVIEW)) ? __('investment-funding-controls.title') : null,
            'investmentPrincipalLabel' => ($request->user()?->hasPermission(InvestmentPrincipalMovement::SUBMIT)
                || ($request->user()?->hasPermission(InvestmentPrincipalMovement::POST) && $request->user()->hasPermission(PostJournal::PERMISSION)))
                ? __('investment-principal.title') : null,
            'investmentDisbursementLabel' => ($request->user()?->hasPermission(InvestmentDisbursement::SUBMIT)
                || ($request->user()?->hasPermission(InvestmentDisbursement::POST) && $request->user()->hasPermission(PostJournal::PERMISSION)))
                ? __('investment-disbursement.title') : null,
            'fundingReconciliationLabel' => ($request->user()?->hasPermission(FundingReconciliation::PROPOSE)
                || $request->user()?->hasPermission(FundingReconciliation::REVIEW)) ? __('funding-reconciliation.title') : null,
            'fundingPolicyLabel' => ($request->user()?->hasPermission(InvestmentFundingPolicy::PROPOSE)
                || $request->user()?->hasPermission(InvestmentFundingPolicy::REVIEW)) ? __('funding-policy.title') : null,
            'investmentProjectsLabel' => ($request->user()?->hasPermission(InvestmentProjectController::PERMISSION)
                || $request->user()?->hasPermission(InvestmentProjectController::REVIEW_PERMISSION))
                ? __('projects.title') : null,
            'profitLossLabel' => $request->user()?->hasPermission(SocietyProfitLoss::PERMISSION)
                ? __('profit-loss.title')
                : null,
            'accountPreferencesLabel' => __('account-preferences.title'),
            'membershipApplicationsLabel' => $request->user()?->can(MembershipReviewController::VIEW)
                ? __('membership-applications.title')
                : null,
            'taskAccess' => [
                'collect' => $request->user()?->can(MembershipReviewController::VIEW) === true
                    && $request->user()->hasPermission(CollectContribution::PERMISSION),
                'addMember' => $request->user()?->hasPermission(MembershipApplicationController::PERMISSION) === true,
                'recordExpense' => $request->user()?->hasPermission(FinanceVouchers::SUBMIT) === true,
                'startProject' => $request->user()?->hasPermission(InvestmentProjectController::PERMISSION) === true,
                'review' => $request->user()?->hasPermission(MembershipReviewController::PERMISSION) === true
                    || $request->user()?->hasPermission(FinanceVouchers::REVIEW) === true
                    || $request->user()?->hasPermission(CollectorCash::CONFIRM) === true
                    || $request->user()?->hasPermission(ReverseReceipt::REVIEW) === true
                    || $request->user()?->hasPermission(InvestmentDisbursement::POST) === true,
            ],
            'societyProfileLabel' => $request->user()?->hasPermission(SocietyProfileController::PERMISSION)
                ? __('society-profile.title')
                : null,
            'contributionPolicyLabel' => $request->user()?->hasPermission(ContributionPolicyController::PERMISSION)
                ? __('contribution-policy.title')
                : null,
            'registrationReviewLabel' => $request->user()?->hasPermission(RegistrationReviewController::PERMISSION)
                ? __('registration.title')
                : null,
            'auth' => [
                'user' => $request->user(),
                'manageMemberAccessLabel' => $request->user()?->hasPermission(ManageMemberAccount::PERMISSION)
                    ? __('account-access.title')
                    : null,
                'manageRoleAccessLabel' => $request->user()?->hasPermission(ManageRoleAccess::PERMISSION)
                    ? __('role-access.title')
                    : null,
                'provisionAccountLabel' => $request->user()?->hasPermission(ProvisionAccount::PERMISSION)
                    ? __('account-provision.title')
                    : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
