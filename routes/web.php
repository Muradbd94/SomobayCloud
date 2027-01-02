<?php

use App\Actions\AdmissionPolicy;
use App\Actions\BankReconciliation;
use App\Actions\CollectAdmission;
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
use App\Actions\MemberPassbook;
use App\Actions\OpeningBalances;
use App\Actions\ProfitAppropriation;
use App\Actions\ProvisionAccount;
use App\Actions\ReverseJournal;
use App\Actions\ReverseReceipt;
use App\Actions\SocietyProfitLoss;
use App\Actions\ViewAs;
use App\Actions\YearEndClose;
use App\Http\Controllers\AccountingPeriodController;
use App\Http\Controllers\AdmissionPolicyController;
use App\Http\Controllers\BankReconciliationController;
use App\Http\Controllers\CollectorRegisterController;
use App\Http\Controllers\ContributionAccountsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DividendController;
use App\Http\Controllers\FinanceVoucherController;
use App\Http\Controllers\FinancialPositionController;
use App\Http\Controllers\FundingReconciliationController;
use App\Http\Controllers\InvestmentDisbursementController;
use App\Http\Controllers\InvestmentFundingControlsController;
use App\Http\Controllers\InvestmentFundingPolicyController;
use App\Http\Controllers\InvestmentPrincipalMovementController;
use App\Http\Controllers\InvestmentProjectController;
use App\Http\Controllers\JournalReversalController;
use App\Http\Controllers\LedgerChartController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\MemberAdmissionController;
use App\Http\Controllers\MemberContributionController;
use App\Http\Controllers\MemberImportController;
use App\Http\Controllers\MemberPassbookController;
use App\Http\Controllers\MemberPortalController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\OpeningBalanceController;
use App\Http\Controllers\ProjectResultsController;
use App\Http\Controllers\ReceiptPrintController;
use App\Http\Controllers\ReceiptReversalController;
use App\Http\Controllers\Settings\AccountPreferencesController;
use App\Http\Controllers\Settings\MemberAccountAccessController;
use App\Http\Controllers\Settings\MemberProfileController;
use App\Http\Controllers\Settings\MemberRegisterController;
use App\Http\Controllers\Settings\MembershipApplicationController;
use App\Http\Controllers\Settings\MembershipPrintController;
use App\Http\Controllers\Settings\MembershipReviewController;
use App\Http\Controllers\Settings\MemberUndertakingController;
use App\Http\Controllers\Settings\ProvisionAccountController;
use App\Http\Controllers\Settings\RoleAccessController;
use App\Http\Controllers\Settings\SocietyProfileController;
use App\Http\Controllers\SocietyProfitLossController;
use App\Http\Controllers\ViewAsController;
use App\Http\Controllers\YearEndCloseController;
use App\Http\Middleware\EnsureAccountIsReady;
use App\Models\Society;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::get('society-logo', [SocietyProfileController::class, 'showLogo'])->name('society-logo.show');
Route::get('society-media/{slot}', [SocietyProfileController::class, 'showMedia'])
    ->whereIn('slot', SocietyProfileController::MEDIA)->name('society-media.show');

Route::get('help/{language?}', function (?string $language = null) {
    $language ??= app()->isLocale('bn') ? 'bn' : 'en';
    $guide = match ($language) {
        'bn' => 'USER_GUIDE_BN.md',
        'en' => 'USER_GUIDE_EN.md',
        default => abort(404),
    };

    return view('help', [
        'language' => $language,
        'guide' => Str::markdown(
            File::get(base_path('docs/'.$guide)),
            ['html_input' => 'strip', 'allow_unsafe_links' => false],
        ),
    ]);
})->whereIn('language', ['bn', 'en'])->name('help');

Route::get('/', fn () => inertia('welcome', [
    'title' => Society::query()->where('code', 'kalinagar')->value(app()->isLocale('bn') ? 'name_bn' : 'name_en')
        ?? __('cooperative.name'),
    'logoUrl' => Society::query()->where('code', 'kalinagar')->whereNotNull('logo_path')->exists()
        ? route('society-logo.show')
        : null,
    'landingImageUrl' => Society::query()->where('code', 'kalinagar')->whereNotNull('landing_image_path')->exists()
        ? route('society-media.show', 'landing_image')
        : null,
    'signIn' => __('cooperative.sign_in'),
    'dashboardLabel' => __('cooperative.dashboard'),
    'locale' => app()->getLocale(),
    'localeAction' => route('locale.update', ['locale' => app()->isLocale('bn') ? 'en' : 'bn']),
    'csrfToken' => csrf_token(),
]))->name('home');

Route::post('/locale/{locale}', [AccountPreferencesController::class, 'updateLocale'])
    ->whereIn('locale', ['bn', 'en'])->name('locale.update');

Route::middleware(['auth', EnsureAccountIsReady::class])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('workspace-setup', fn () => inertia('workspace-setup'))->name('workspace-setup');
    Route::get('collect-payment', [MemberRegisterController::class, 'index'])
        ->middleware(['can:'.MembershipReviewController::VIEW, "can:permission,'".CollectContribution::PERMISSION."'", RequirePassword::using('password.confirm', 600)])
        ->name('collect-payment');
    Route::post('view-as/stop', [ViewAsController::class, 'stop'])->name('view-as.stop');
    Route::middleware(["can:permission,'".ViewAs::PERMISSION."'", RequirePassword::using('password.confirm', 600)])
        ->prefix('view-as')->name('view-as.')->group(function () {
            Route::get('/', [ViewAsController::class, 'index'])->name('index');
            Route::post('{user}', [ViewAsController::class, 'start'])->whereNumber('user')->middleware('throttle:10,1')->name('start');
        });
    // The member portal resolves the member from the signed-in account only.
    Route::prefix('my')->name('portal.')->group(function () {
        Route::get('/', [MemberPortalController::class, 'home'])->name('home');
        Route::get('passbook', [MemberPortalController::class, 'passbook'])->name('passbook');
        Route::get('receipts/{receipt}', [MemberPortalController::class, 'receipt'])->whereNumber('receipt')->name('receipt');
        Route::get('section/{section}', [MemberPortalController::class, 'home'])
            ->whereIn('section', ['deposits', 'dues', 'receipts', 'notices'])->name('section');
    });

    Route::prefix('investment-projects')->name('investment-projects.')->group(function () {
        Route::get('/', [InvestmentProjectController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('/', [InvestmentProjectController::class, 'store'])
            ->middleware(["can:permission,'".InvestmentProjectController::PERMISSION."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('{project}/proposals', [InvestmentProjectController::class, 'propose'])
            ->whereNumber('project')->middleware(["can:permission,'".InvestmentProjectController::PERMISSION."'", RequirePassword::using('password.confirm', 600)])->name('propose');
        Route::post('{project}/proposals/{proposal}/review', [InvestmentProjectController::class, 'review'])
            ->whereNumber(['project', 'proposal'])->middleware(["can:permission,'".InvestmentProjectController::REVIEW_PERMISSION."'", RequirePassword::using('password.confirm', 600)])->name('review');
    });

    Route::prefix('investment-funding-policy')->name('investment-funding-policy.')->group(function () {
        Route::get('/', [InvestmentFundingPolicyController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('/', [InvestmentFundingPolicyController::class, 'store'])
            ->middleware(["can:permission,'".InvestmentFundingPolicy::PROPOSE."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('{policy}/decision', [InvestmentFundingPolicyController::class, 'decide'])
            ->whereNumber('policy')
            ->middleware(["can:permission,'".InvestmentFundingPolicy::REVIEW."'", RequirePassword::using('password.confirm', 600)])->name('decide');
    });

    Route::prefix('funding-reconciliation')->name('funding-reconciliation.')->group(function () {
        Route::get('/', [FundingReconciliationController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('/', [FundingReconciliationController::class, 'store'])
            ->middleware(["can:permission,'".FundingReconciliation::PROPOSE."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('{account}/{record}/decision', [FundingReconciliationController::class, 'decide'])
            ->whereNumber(['account', 'record'])
            ->middleware(["can:permission,'".FundingReconciliation::REVIEW."'", RequirePassword::using('password.confirm', 600)])->name('decide');
    });

    Route::prefix('investment-disbursements')->name('investment-disbursements.')->group(function () {
        Route::get('/', [InvestmentDisbursementController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('/', [InvestmentDisbursementController::class, 'store'])
            ->middleware(["can:permission,'".InvestmentDisbursement::SUBMIT."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('{disbursement}/post', [InvestmentDisbursementController::class, 'post'])
            ->whereNumber('disbursement')
            ->middleware(["can:permission,'".InvestmentDisbursement::POST."'", RequirePassword::using('password.confirm', 600)])->name('post');
    });

    Route::prefix('investment-principal')->name('investment-principal.')->group(function () {
        Route::get('/', [InvestmentPrincipalMovementController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('/', [InvestmentPrincipalMovementController::class, 'store'])
            ->middleware(["can:permission,'".InvestmentPrincipalMovement::SUBMIT."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('{disbursement}/{movement}/post', [InvestmentPrincipalMovementController::class, 'post'])
            ->whereNumber(['disbursement', 'movement'])
            ->middleware(["can:permission,'".InvestmentPrincipalMovement::POST."'", RequirePassword::using('password.confirm', 600)])->name('post');
    });

    Route::prefix('accounting-periods')->name('accounting-periods.')->group(function () {
        Route::get('/', [AccountingPeriodController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('/', [AccountingPeriodController::class, 'store'])
            ->middleware(["can:permission,'".ManageAccountingPeriods::MANAGE."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('{period}/transition', [AccountingPeriodController::class, 'transition'])
            ->whereNumber('period')
            ->middleware(["can:permission,'".ManageAccountingPeriods::MANAGE."'", RequirePassword::using('password.confirm', 600)])->name('transition');
        Route::post('{period}/reopen', [AccountingPeriodController::class, 'requestReopen'])
            ->whereNumber('period')
            ->middleware(["can:permission,'".ManageAccountingPeriods::REOPEN."'", RequirePassword::using('password.confirm', 600)])->name('reopen');
        Route::post('{period}/reopen-decision', [AccountingPeriodController::class, 'decideReopen'])
            ->whereNumber('period')
            ->middleware(["can:permission,'".ManageAccountingPeriods::REOPEN."'", RequirePassword::using('password.confirm', 600)])->name('reopen-decision');
    });

    Route::get('receipts/{receipt}', ReceiptPrintController::class)
        ->whereNumber('receipt')
        ->middleware(["can:permission,'".ReceiptPrintController::PERMISSION."'", RequirePassword::using('password.confirm', 600)])
        ->name('receipts.show');

    Route::get('receipts/{receipt}/print', ReceiptPrintController::class)
        ->whereNumber('receipt')
        ->middleware(["can:permission,'".ReceiptPrintController::PERMISSION."'", RequirePassword::using('password.confirm', 600)])
        ->name('receipts.print');

    Route::middleware(RequirePassword::using('password.confirm', 600))->prefix('finance/reconciliation')->name('bank-reconciliation.')->group(function () {
        Route::get('/', [BankReconciliationController::class, 'index'])->name('index');
        Route::get('{statement}', [BankReconciliationController::class, 'show'])->whereNumber('statement')->name('show');
        Route::post('/', [BankReconciliationController::class, 'store'])->middleware("can:permission,'".BankReconciliation::SUBMIT."'")->name('store');
        Route::post('{statement}/auto-match', [BankReconciliationController::class, 'autoMatch'])->whereNumber('statement')
            ->middleware("can:permission,'".BankReconciliation::SUBMIT."'")->name('auto-match');
        Route::post('lines/{line}', [BankReconciliationController::class, 'match'])->whereNumber('line')
            ->middleware("can:permission,'".BankReconciliation::SUBMIT."'")->name('match');
        Route::post('{statement}/review', [BankReconciliationController::class, 'review'])->whereNumber('statement')
            ->middleware("can:permission,'".BankReconciliation::REVIEW."'")->name('review');
    });

    Route::middleware(RequirePassword::using('password.confirm', 600))->prefix('membership/import')->name('member-import.')->group(function () {
        Route::get('/', [MemberImportController::class, 'index'])->name('index');
        Route::get('template', [MemberImportController::class, 'template'])->name('template');
        Route::post('/', [MemberImportController::class, 'store'])->middleware(["can:permission,'".MemberImport::SUBMIT."'", 'throttle:10,1'])->name('store');
        Route::post('{batch}/review', [MemberImportController::class, 'review'])->whereNumber('batch')
            ->middleware("can:permission,'".MemberImport::REVIEW."'")->name('review');
    });

    Route::middleware("can:permission,'".MeetingController::PERMISSION."'")->prefix('meetings')->name('meetings.')->group(function () {
        Route::get('/', [MeetingController::class, 'index'])->name('index');
        Route::post('/', [MeetingController::class, 'store'])->name('store');
        Route::get('{meeting}', [MeetingController::class, 'show'])->whereNumber('meeting')->name('show');
        Route::patch('{meeting}', [MeetingController::class, 'update'])->whereNumber('meeting')->name('update');
        Route::get('{meeting}/print', [MeetingController::class, 'print'])->whereNumber('meeting')->name('print');
        Route::post('{meeting}/attendance', [MeetingController::class, 'attendance'])->whereNumber('meeting')->name('attendance');
        Route::post('{meeting}/minutes', [MeetingController::class, 'minutes'])->whereNumber('meeting')->name('minutes');
        Route::post('{meeting}/resolutions', [MeetingController::class, 'resolution'])->whereNumber('meeting')->name('resolution');
    });

    Route::middleware("can:permission,'".NoticeController::PERMISSION."'")->prefix('notices')->name('notices.')->group(function () {
        Route::get('/', [NoticeController::class, 'index'])->name('index');
        Route::post('/', [NoticeController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::patch('{notice}', [NoticeController::class, 'update'])->whereNumber('notice')->middleware('throttle:20,1')->name('update');
        Route::post('{notice}/withdraw', [NoticeController::class, 'withdraw'])->whereNumber('notice')->name('withdraw');
    });

    Route::prefix('dividends')->name('dividends.')->group(function () {
        Route::get('/', [DividendController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('/', [DividendController::class, 'store'])
            ->middleware(["can:permission,'".Dividends::REQUEST."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('{declaration}/review', [DividendController::class, 'review'])->whereNumber('declaration')
            ->middleware(["can:permission,'".Dividends::REVIEW."'", RequirePassword::using('password.confirm', 600)])->name('review');
        Route::post('{declaration}/settle', [DividendController::class, 'settle'])->whereNumber('declaration')
            ->middleware(["can:permission,'".Dividends::REQUEST."'", RequirePassword::using('password.confirm', 600)])->name('settle');
        Route::post('appropriations', [DividendController::class, 'appropriate'])
            ->middleware(["can:permission,'".ProfitAppropriation::REQUEST."'", RequirePassword::using('password.confirm', 600)])->name('appropriate');
        Route::post('appropriations/{appropriation}/review', [DividendController::class, 'reviewAppropriation'])->whereNumber('appropriation')
            ->middleware(["can:permission,'".ProfitAppropriation::REVIEW."'", RequirePassword::using('password.confirm', 600)])->name('review-appropriation');
        Route::post('settlements/{settlement}/review', [DividendController::class, 'reviewSettlement'])->whereNumber('settlement')
            ->middleware(["can:permission,'".Dividends::REVIEW."'", RequirePassword::using('password.confirm', 600)])->name('review-settlement');
    });

    Route::prefix('year-end')->name('year-end.')->group(function () {
        Route::get('/', [YearEndCloseController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('/', [YearEndCloseController::class, 'store'])
            ->middleware(["can:permission,'".YearEndClose::REQUEST."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('{closing}/review', [YearEndCloseController::class, 'review'])
            ->whereNumber('closing')
            ->middleware(["can:permission,'".YearEndClose::REVIEW."'", RequirePassword::using('password.confirm', 600)])->name('review');
    });

    Route::prefix('finance/vouchers')->name('finance-vouchers.')->group(function () {
        Route::get('/', [FinanceVoucherController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('/', [FinanceVoucherController::class, 'store'])
            ->middleware(["can:permission,'".FinanceVouchers::SUBMIT."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('{voucher}/review', [FinanceVoucherController::class, 'review'])
            ->whereNumber('voucher')
            ->middleware(["can:permission,'".FinanceVouchers::REVIEW."'", RequirePassword::using('password.confirm', 600)])->name('review');
    });

    Route::prefix('collector-register')->name('collector-register.')->group(function () {
        Route::get('/', [CollectorRegisterController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('handovers', [CollectorRegisterController::class, 'store'])
            ->middleware(["can:permission,'".CollectorCash::SUBMIT."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('handovers/{handover}/confirm', [CollectorRegisterController::class, 'confirm'])
            ->whereNumber('handover')
            ->middleware(["can:permission,'".CollectorCash::CONFIRM."'", RequirePassword::using('password.confirm', 600)])->name('confirm');
    });

    Route::prefix('receipt-reversals')->name('receipt-reversals.')->group(function () {
        Route::get('/', [ReceiptReversalController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('/', [ReceiptReversalController::class, 'store'])
            ->middleware(["can:permission,'".ReverseReceipt::REQUEST."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('{reversal}/review', [ReceiptReversalController::class, 'review'])
            ->whereNumber('reversal')
            ->middleware(["can:permission,'".ReverseReceipt::REVIEW."'", RequirePassword::using('password.confirm', 600)])->name('review');
    });

    Route::prefix('contribution-accounts')->name('contribution-accounts.')->group(function () {
        Route::get('/', [ContributionAccountsController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('/', [ContributionAccountsController::class, 'store'])
            ->middleware(["can:permission,'".ContributionAccounts::PROPOSE."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('{setting}/review', [ContributionAccountsController::class, 'review'])
            ->whereNumber('setting')
            ->middleware(["can:permission,'".ContributionAccounts::REVIEW."'", RequirePassword::using('password.confirm', 600)])->name('review');
    });

    Route::prefix('admission-policy')->name('admission-policy.')->group(function () {
        Route::get('/', [AdmissionPolicyController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('/', [AdmissionPolicyController::class, 'store'])
            ->middleware(["can:permission,'".AdmissionPolicy::PROPOSE."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('{policy}/review', [AdmissionPolicyController::class, 'review'])
            ->whereNumber('policy')
            ->middleware(["can:permission,'".AdmissionPolicy::REVIEW."'", RequirePassword::using('password.confirm', 600)])->name('review');
    });

    Route::prefix('ledger-chart')->name('ledger-chart.')->group(function () {
        Route::get('/', [LedgerChartController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('/', [LedgerChartController::class, 'store'])
            ->middleware(["can:permission,'".ManageLedgerChart::PROPOSE."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('{proposal}/review', [LedgerChartController::class, 'review'])
            ->whereNumber('proposal')
            ->middleware(["can:permission,'".ManageLedgerChart::REVIEW."'", RequirePassword::using('password.confirm', 600)])->name('review');
    });

    Route::prefix('opening-balances')->name('opening-balances.')->group(function () {
        Route::get('/', [OpeningBalanceController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('/', [OpeningBalanceController::class, 'store'])
            ->middleware(["can:permission,'".OpeningBalances::SUBMIT."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('{batch}/review', [OpeningBalanceController::class, 'review'])
            ->whereNumber('batch')
            ->middleware(["can:permission,'".OpeningBalances::REVIEW."'", RequirePassword::using('password.confirm', 600)])->name('review');
    });

    Route::prefix('journal-reversals')->name('journal-reversals.')->group(function () {
        Route::get('/', [JournalReversalController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('/', [JournalReversalController::class, 'store'])
            ->middleware(["can:permission,'".ReverseJournal::REQUEST."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('{reversal}/review', [JournalReversalController::class, 'review'])
            ->whereNumber('reversal')
            ->middleware(["can:permission,'".ReverseJournal::REVIEW."'", RequirePassword::using('password.confirm', 600)])->name('review');
    });

    Route::prefix('investment-funding-controls')->name('investment-funding-controls.')->group(function () {
        Route::get('/', [InvestmentFundingControlsController::class, 'index'])
            ->middleware(RequirePassword::using('password.confirm', 600))->name('index');
        Route::post('/', [InvestmentFundingControlsController::class, 'store'])
            ->middleware(["can:permission,'".InvestmentFundingControls::SUBMIT."'", RequirePassword::using('password.confirm', 600)])->name('store');
        Route::post('{control}/review', [InvestmentFundingControlsController::class, 'review'])
            ->whereNumber('control')
            ->middleware(["can:permission,'".InvestmentFundingControls::REVIEW."'", RequirePassword::using('password.confirm', 600)])->name('review');
    });

    Route::get('reports/projects', ProjectResultsController::class)
        ->middleware(["can:permission,'".SocietyProfitLoss::PROJECT_PERMISSION."'", RequirePassword::using('password.confirm', 600)])
        ->name('reports.projects.index');

    Route::get('reports/financial-position', FinancialPositionController::class)
        ->middleware(["can:permission,'".FinancialPosition::PERMISSION."'", RequirePassword::using('password.confirm', 600)])
        ->name('reports.financial-position.index');

    Route::get('reports/profit-loss', SocietyProfitLossController::class)
        ->middleware(["can:permission,'".SocietyProfitLoss::PERMISSION."'", RequirePassword::using('password.confirm', 600)])
        ->name('reports.profit-loss.index');

    Route::get('membership/register', [MemberRegisterController::class, 'index'])
        ->middleware(['can:'.MembershipReviewController::VIEW, RequirePassword::using('password.confirm', 600)])
        ->name('member-register.index');
    Route::middleware(['can:'.MembershipReviewController::VIEW, RequirePassword::using('password.confirm', 600)])
        ->prefix('membership/register/{member}')->name('member-register.')->group(function () {
            Route::post('undertakings', [MemberUndertakingController::class, 'store'])
                ->middleware(['can:'.MembershipReviewController::PERMISSION, 'throttle:20,1'])->name('undertakings-store');
            Route::get('undertakings/{undertaking}', [MemberUndertakingController::class, 'download'])->name('undertakings-download');
            Route::post('undertakings/{undertaking}/decision', [MemberUndertakingController::class, 'decide'])
                ->middleware(['can:'.MembershipReviewController::PERMISSION, 'throttle:20,1'])->name('undertakings-decide');
            Route::get('/', [MemberProfileController::class, 'show'])->name('show');
            Route::get('print', [MembershipPrintController::class, 'member'])->name('print');
            Route::get('admission', [MemberAdmissionController::class, 'show'])
                ->middleware("can:permission,'".CollectAdmission::PERMISSION."'")->name('admission');
            Route::get('passbook', [MemberPassbookController::class, 'show'])
                ->middleware("can:permission,'".MemberPassbook::PERMISSION."'")->name('passbook');
            Route::get('passbook/print', [MemberPassbookController::class, 'print'])
                ->middleware("can:permission,'".MemberPassbook::PERMISSION."'")->name('passbook-print');
            Route::get('contributions', [MemberContributionController::class, 'show'])
                ->middleware("can:permission,'".CollectContribution::PERMISSION."'")->name('contributions');
            Route::post('contributions', [MemberContributionController::class, 'store'])
                ->middleware(["can:permission,'".CollectContribution::PERMISSION."'", 'throttle:30,1'])->name('contributions-store');
            Route::post('contributions/apply-advance', [MemberContributionController::class, 'applyAdvance'])
                ->middleware(["can:permission,'".CollectContribution::PERMISSION."'", 'throttle:30,1'])->name('contributions-advance');
            Route::post('admission', [MemberAdmissionController::class, 'store'])
                ->middleware(["can:permission,'".CollectAdmission::PERMISSION."'", 'throttle:20,1'])->name('admission-store');
            Route::post('nominees', [MemberProfileController::class, 'store'])
                ->middleware(['can:'.MembershipReviewController::PERMISSION, 'throttle:20,1'])->name('nominees-store');
            Route::post('nominees/{proposal}/decision', [MemberProfileController::class, 'decide'])
                ->middleware(['can:'.MembershipReviewController::PERMISSION, 'throttle:20,1'])->name('nominees-decide');
        });

    Route::middleware(['can:'.MembershipReviewController::VIEW, RequirePassword::using('password.confirm', 600)])
        ->prefix('membership/applications')->name('membership-applications.')->group(function () {
            Route::get('/', [MembershipApplicationController::class, 'index'])->name('index');
            Route::get('{application}/print', [MembershipPrintController::class, 'application'])->name('print');
            Route::post('/', [MembershipApplicationController::class, 'store'])
                ->middleware(['can:'.MembershipApplicationController::PERMISSION, 'throttle:20,1'])->name('store');
            Route::patch('{application}', [MembershipApplicationController::class, 'update'])
                ->middleware(['can:'.MembershipApplicationController::PERMISSION, 'throttle:20,1'])->name('update');
            Route::delete('{application}', [MembershipApplicationController::class, 'destroy'])
                ->middleware(['can:'.MembershipApplicationController::PERMISSION, 'throttle:20,1'])->name('destroy');
            Route::post('{application}/withdraw', [MembershipApplicationController::class, 'withdraw'])
                ->middleware(['can:'.MembershipApplicationController::PERMISSION, 'throttle:20,1'])->name('withdraw');
            Route::post('{application}/documents', [MembershipReviewController::class, 'upload'])
                ->middleware(['can:'.MembershipApplicationController::PERMISSION, 'throttle:20,1'])->name('upload');
            Route::get('{application}/documents/{document}', [MembershipReviewController::class, 'download'])->name('download');
            Route::post('{application}/decision', [MembershipReviewController::class, 'review'])
                ->middleware(['can:'.MembershipReviewController::PERMISSION, 'throttle:20,1'])->name('review');
        });

    Route::middleware(['can:'.ProvisionAccount::PERMISSION, RequirePassword::using('password.confirm', 600)])
        ->prefix('account-provision')->name('account-provision.')->group(function () {
            Route::get('/', [ProvisionAccountController::class, 'create'])->name('create');
            Route::post('/', [ProvisionAccountController::class, 'store'])->middleware('throttle:10,1')->name('store');
        });

    Route::middleware(['can:'.ManageRoleAccess::PERMISSION, RequirePassword::using('password.confirm', 600)])
        ->prefix('role-access')->name('role-access.')->group(function () {
            Route::get('/', [RoleAccessController::class, 'index'])->name('index');
            Route::post('user-role', [RoleAccessController::class, 'updateUserRole'])->middleware('throttle:20,1')->name('user-role');
            Route::post('role-permission', [RoleAccessController::class, 'updateRolePermission'])->middleware('throttle:20,1')->name('role-permission');
        });

    Route::middleware(['can:'.ManageMemberAccount::PERMISSION, RequirePassword::using('password.confirm', 600)])
        ->group(function () {
            Route::get('member-account-access', [MemberAccountAccessController::class, 'index'])->name('member-account-access.index');
            Route::post('member-account-access/{user}', [MemberAccountAccessController::class, 'update'])
                ->middleware('throttle:10,1')
                ->name('member-account-access.update');
        });
});

require __DIR__.'/settings.php';
