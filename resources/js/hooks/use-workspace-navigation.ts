import { usePage } from '@inertiajs/react';
import {
    BadgeCheck,
    BriefcaseBusiness,
    CalendarCheck,
    ChartNoAxesCombined,
    ClipboardCheck,
    ClipboardList,
    ContactRound,
    Eye,
    FileText,
    Gavel,
    LayoutGrid,
    Megaphone,
    PiggyBank,
    ListTree,
    Scale,
    Settings,
    Shield,
    Undo2,
    Upload,
    UserPlus,
    Users,
    Wallet,
} from 'lucide-react';
import { dashboard } from '@/routes';
import { index as accountingPeriods } from '@/routes/accounting-periods';
import { index as bankReconciliation } from '@/routes/bank-reconciliation';
import { index as admissionPolicy } from '@/routes/admission-policy';
import { index as collectorRegister } from '@/routes/collector-register';
import { index as memberImport } from '@/routes/member-import';
import { index as meetings } from '@/routes/meetings';
import { index as notices } from '@/routes/notices';
import { home as memberPortal } from '@/routes/portal';
import { index as viewAs } from '@/routes/view-as';
import { index as contributionAccounts } from '@/routes/contribution-accounts';
import { index as dividends } from '@/routes/dividends';
import { index as financeVouchers } from '@/routes/finance-vouchers';
import { index as receiptReversals } from '@/routes/receipt-reversals';
import { index as fundingReconciliation } from '@/routes/funding-reconciliation';
import { index as journalReversals } from '@/routes/journal-reversals';
import { index as ledgerChart } from '@/routes/ledger-chart';
import { index as openingBalances } from '@/routes/opening-balances';
import { index as investmentDisbursements } from '@/routes/investment-disbursements';
import { index as fundingControls } from '@/routes/investment-funding-controls';
import { index as fundingPolicy } from '@/routes/investment-funding-policy';
import { index as investmentPrincipal } from '@/routes/investment-principal';
import { index as investmentProjects } from '@/routes/investment-projects';
import { create as provisionAccount } from '@/routes/account-provision';
import { index as memberAccountAccess } from '@/routes/member-account-access';
import { index as memberRegister } from '@/routes/member-register';
import { index as membershipApplications } from '@/routes/membership-applications';
import { edit as profile } from '@/routes/profile';
import { index as financialPosition } from '@/routes/reports/financial-position';
import { index as profitLoss } from '@/routes/reports/profit-loss';
import { index as projectResults } from '@/routes/reports/projects';
import { index as yearEnd } from '@/routes/year-end';
import { index as roleAccess } from '@/routes/role-access';

export function useWorkspaceNavigation() {
    const {
        auth,
        ui,
        membershipApplicationsLabel,
        profitLossLabel,
        investmentProjectsLabel,
        fundingPolicyLabel,
        investmentDisbursementLabel,
        investmentPrincipalLabel,
        investmentFundingControlsLabel,
        accountingPeriodsLabel,
        journalReversalsLabel,
        ledgerChartLabel,
        openingBalancesLabel,
        admissionPolicyLabel,
        contributionAccountsLabel,
        receiptReversalsLabel,
        collectorRegisterLabel,
        memberPortalLabel,
        viewAsLabel,
        noticesLabel,
        meetingsLabel,
        memberImportLabel,
        bankReconciliationLabel,
        financeVouchersLabel,
        financialPositionLabel,
        projectResultsLabel,
        yearEndLabel,
        dividendsLabel,
        fundingReconciliationLabel,
    } = usePage().props;
    const actions = [
        {
            title: memberImportLabel,
            href: memberImport(),
            icon: Upload,
        },
        {
            title: meetingsLabel,
            href: meetings(),
            icon: Gavel,
        },
        {
            title: noticesLabel,
            href: notices(),
            icon: Megaphone,
        },
        {
            title: bankReconciliationLabel,
            href: bankReconciliation(),
            icon: ClipboardCheck,
        },
        {
            title: viewAsLabel,
            href: viewAs(),
            icon: Eye,
        },
        {
            title: projectResultsLabel,
            href: projectResults(),
            icon: ChartNoAxesCombined,
        },
        {
            title: dividendsLabel,
            href: dividends(),
            icon: PiggyBank,
        },
        {
            title: yearEndLabel,
            href: yearEnd(),
            icon: CalendarCheck,
        },
        {
            title: financialPositionLabel,
            href: financialPosition(),
            icon: Scale,
        },
        {
            title: financeVouchersLabel,
            href: financeVouchers(),
            icon: FileText,
        },
        {
            title: memberPortalLabel,
            href: memberPortal(),
            icon: ContactRound,
        },
        {
            title: collectorRegisterLabel,
            href: collectorRegister(),
            icon: Wallet,
        },
        {
            title: receiptReversalsLabel,
            href: receiptReversals(),
            icon: Undo2,
        },
        {
            title: contributionAccountsLabel,
            href: contributionAccounts(),
            icon: PiggyBank,
        },
        {
            title: admissionPolicyLabel,
            href: admissionPolicy(),
            icon: BadgeCheck,
        },
        {
            title: ledgerChartLabel,
            href: ledgerChart(),
            icon: ListTree,
        },
        {
            title: openingBalancesLabel,
            href: openingBalances(),
            icon: Scale,
        },
        {
            title: accountingPeriodsLabel,
            href: accountingPeriods(),
            icon: CalendarCheck,
        },
        {
            title: journalReversalsLabel,
            href: journalReversals(),
            icon: Undo2,
        },
        {
            title: investmentFundingControlsLabel,
            href: fundingControls(),
            icon: Shield,
        },
        {
            title: investmentPrincipalLabel,
            href: investmentPrincipal(),
            icon: BriefcaseBusiness,
        },
        {
            title: investmentDisbursementLabel,
            href: investmentDisbursements(),
            icon: BriefcaseBusiness,
        },
        {
            title: fundingReconciliationLabel,
            href: fundingReconciliation(),
            icon: ClipboardList,
        },
        { title: fundingPolicyLabel, href: fundingPolicy(), icon: Shield },
        {
            title: investmentProjectsLabel,
            href: investmentProjects(),
            icon: BriefcaseBusiness,
        },
        {
            title: profitLossLabel,
            href: profitLoss(),
            icon: ChartNoAxesCombined,
        },
        {
            title: membershipApplicationsLabel,
            href: membershipApplications(),
            icon: ClipboardList,
        },
        {
            title: membershipApplicationsLabel ? ui.member_register : null,
            href: memberRegister(),
            icon: ContactRound,
        },
        {
            title: auth.manageMemberAccessLabel,
            href: memberAccountAccess(),
            icon: Shield,
        },
        { title: auth.manageRoleAccessLabel, href: roleAccess(), icon: Users },
        {
            title: auth.provisionAccountLabel,
            href: provisionAccount(),
            icon: UserPlus,
        },
        { title: ui.settings, href: profile(), icon: Settings },
    ].filter((item): item is typeof item & { title: string } =>
        Boolean(item.title),
    );

    return {
        actions,
        overview: { title: ui.overview, href: dashboard(), icon: LayoutGrid },
    };
}
