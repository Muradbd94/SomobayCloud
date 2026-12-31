<?php

namespace Database\Seeders;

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
use App\Http\Controllers\ReceiptPrintController;
use App\Http\Controllers\Settings\ContributionPolicyController;
use App\Http\Controllers\Settings\MembershipApplicationController;
use App\Http\Controllers\Settings\MembershipReviewController;
use App\Http\Controllers\Settings\RegistrationReviewController;
use App\Http\Controllers\Settings\SocietyProfileController;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Society;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Permission::query()->firstOrCreate(['code' => ManageMemberAccount::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => ManageRoleAccess::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => ProvisionAccount::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => PostJournal::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => SocietyProfitLoss::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => SocietyProfitLoss::PROJECT_PERMISSION]);
        Permission::query()->firstOrCreate(['code' => InvestmentProjectController::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => InvestmentProjectController::REVIEW_PERMISSION]);
        Permission::query()->firstOrCreate(['code' => InvestmentFundingPolicy::PROPOSE]);
        Permission::query()->firstOrCreate(['code' => InvestmentFundingPolicy::REVIEW]);
        Permission::query()->firstOrCreate(['code' => ManageAccountingPeriods::MANAGE]);
        Permission::query()->firstOrCreate(['code' => ManageAccountingPeriods::REOPEN]);
        Permission::query()->firstOrCreate(['code' => ManageLedgerChart::PROPOSE]);
        Permission::query()->firstOrCreate(['code' => ManageLedgerChart::REVIEW]);
        Permission::query()->firstOrCreate(['code' => AdmissionPolicy::PROPOSE]);
        Permission::query()->firstOrCreate(['code' => AdmissionPolicy::REVIEW]);
        Permission::query()->firstOrCreate(['code' => CollectAdmission::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => CollectContribution::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => FinancialPosition::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => ViewAs::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => NoticeController::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => MeetingController::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => MemberImport::SUBMIT]);
        Permission::query()->firstOrCreate(['code' => MemberImport::REVIEW]);
        Permission::query()->firstOrCreate(['code' => BankReconciliation::SUBMIT]);
        Permission::query()->firstOrCreate(['code' => BankReconciliation::REVIEW]);
        Permission::query()->firstOrCreate(['code' => YearEndClose::REQUEST]);
        Permission::query()->firstOrCreate(['code' => Dividends::REQUEST]);
        Permission::query()->firstOrCreate(['code' => Dividends::REVIEW]);
        Permission::query()->firstOrCreate(['code' => ProfitAppropriation::REQUEST]);
        Permission::query()->firstOrCreate(['code' => ProfitAppropriation::REVIEW]);
        Permission::query()->firstOrCreate(['code' => YearEndClose::REVIEW]);
        Permission::query()->firstOrCreate(['code' => FinanceVouchers::SUBMIT]);
        Permission::query()->firstOrCreate(['code' => FinanceVouchers::REVIEW]);
        Permission::query()->firstOrCreate(['code' => CollectorCash::SUBMIT]);
        Permission::query()->firstOrCreate(['code' => CollectorCash::CONFIRM]);
        Permission::query()->firstOrCreate(['code' => CollectorCash::VIEW_ALL]);
        Permission::query()->firstOrCreate(['code' => MemberPassbook::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => ContributionAccounts::PROPOSE]);
        Permission::query()->firstOrCreate(['code' => ContributionAccounts::REVIEW]);
        Permission::query()->firstOrCreate(['code' => ReceiptPrintController::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => ReverseReceipt::REQUEST]);
        Permission::query()->firstOrCreate(['code' => ReverseReceipt::REVIEW]);
        Permission::query()->firstOrCreate(['code' => OpeningBalances::SUBMIT]);
        Permission::query()->firstOrCreate(['code' => OpeningBalances::REVIEW]);
        Permission::query()->firstOrCreate(['code' => ReverseJournal::REQUEST]);
        Permission::query()->firstOrCreate(['code' => ReverseJournal::REVIEW]);
        Permission::query()->firstOrCreate(['code' => InvestmentFundingControls::SUBMIT]);
        Permission::query()->firstOrCreate(['code' => InvestmentFundingControls::REVIEW]);
        Permission::query()->firstOrCreate(['code' => InvestmentDisbursement::SUBMIT]);
        Permission::query()->firstOrCreate(['code' => InvestmentDisbursement::POST]);
        Permission::query()->firstOrCreate(['code' => InvestmentPrincipalMovement::SUBMIT]);
        Permission::query()->firstOrCreate(['code' => InvestmentPrincipalMovement::POST]);
        Permission::query()->firstOrCreate(['code' => FundingReconciliation::PROPOSE]);
        Permission::query()->firstOrCreate(['code' => FundingReconciliation::REVIEW]);
        Permission::query()->firstOrCreate(['code' => ContributionPolicyController::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => MembershipApplicationController::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => MembershipReviewController::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => SocietyProfileController::PERMISSION]);
        Permission::query()->firstOrCreate(['code' => RegistrationReviewController::PERMISSION]);

        Society::query()->firstOrCreate(['code' => 'kalinagar'], [
            'name_bn' => __('cooperative.name', [], 'bn'),
            'name_en' => __('cooperative.name', [], 'en'),
        ]);

        foreach ([
            'super-admin' => 'Super Admin',
            'president' => 'President',
            'vice-president' => 'Vice President',
            'general-secretary' => 'General Secretary',
            'treasurer' => 'Treasurer',
            'collection-officer' => 'Collection Officer',
            'investment-manager' => 'Investment Manager',
            'executive-member' => 'Executive Member',
            'auditor' => 'Auditor',
            'member' => 'Member',
        ] as $code => $name) {
            Role::query()->firstOrCreate(['code' => $code], ['name' => $name]);
        }
    }
}
