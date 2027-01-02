import { usePage } from '@inertiajs/react';
import {
    Archive,
    BadgeCheck,
    Banknote,
    BookOpen,
    BriefcaseBusiness,
    Building2,
    CalendarCheck,
    CalendarDays,
    ChartColumn,
    ChartNoAxesCombined,
    ClipboardCheck,
    ClipboardList,
    ContactRound,
    CreditCard,
    Eye,
    FileCheck2,
    FileText,
    Gavel,
    LayoutGrid,
    ListTree,
    Megaphone,
    PiggyBank,
    Receipt,
    RotateCcw,
    Scale,
    Settings,
    Shield,
    ShieldCheck,
    TrendingUp,
    Undo2,
    Upload,
    UserPlus,
    Users,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { collectPayment, dashboard, workspaceSetup } from '@/routes';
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

type Item = {
    title: string | null | undefined;
    href: ReturnType<typeof dashboard>;
    icon: LucideIcon;
};
type Group = { id: string; title: string; icon: LucideIcon; items: Item[] };

function visibleItems(items: Item[]) {
    return items.filter((item): item is Item & { title: string } =>
        Boolean(item.title),
    );
}

function visibleGroups(groups: Group[]) {
    return groups
        .map((group) => ({ ...group, items: visibleItems(group.items) }))
        .filter((group) => group.items.length > 0);
}

export function useWorkspaceNavigation() {
    const page = usePage().props;
    const { auth, ui, taskAccess } = page;
    const collect = {
        title: taskAccess.collect ? ui.collect_payment : null,
        href: collectPayment(),
        icon: Banknote,
    };
    const members = {
        title: page.membershipApplicationsLabel ? ui.member_register : null,
        href: memberRegister(),
        icon: ContactRound,
    };
    const groups = visibleGroups([
        {
            id: 'collections',
            title: ui.nav_collections,
            icon: Wallet,
            items: [
                collect,
                {
                    title: page.collectorRegisterLabel,
                    href: collectorRegister(),
                    icon: Receipt,
                },
                {
                    title: page.receiptReversalsLabel,
                    href: receiptReversals(),
                    icon: RotateCcw,
                },
            ],
        },
        {
            id: 'membership',
            title: ui.nav_membership,
            icon: Users,
            items: [
                members,
                {
                    title: page.membershipApplicationsLabel,
                    href: membershipApplications(),
                    icon: ClipboardList,
                },
                {
                    title: page.memberPortalLabel,
                    href: memberPortal(),
                    icon: BookOpen,
                },
            ],
        },
        {
            id: 'finance',
            title: ui.nav_finance,
            icon: Scale,
            items: [
                {
                    title: page.financeVouchersLabel,
                    href: financeVouchers(),
                    icon: FileText,
                },
                {
                    title: page.bankReconciliationLabel,
                    href: bankReconciliation(),
                    icon: ClipboardCheck,
                },
                {
                    title: page.dividendsLabel,
                    href: dividends(),
                    icon: PiggyBank,
                },
            ],
        },
        {
            id: 'investments',
            title: ui.nav_investments,
            icon: BriefcaseBusiness,
            items: [
                {
                    title: page.investmentProjectsLabel,
                    href: investmentProjects(),
                    icon: Building2,
                },
                {
                    title: page.investmentDisbursementLabel,
                    href: investmentDisbursements(),
                    icon: CreditCard,
                },
                {
                    title: page.investmentPrincipalLabel,
                    href: investmentPrincipal(),
                    icon: Undo2,
                },
            ],
        },
        {
            id: 'governance',
            title: ui.nav_governance,
            icon: Gavel,
            items: [
                {
                    title: page.meetingsLabel,
                    href: meetings(),
                    icon: CalendarDays,
                },
                { title: page.noticesLabel, href: notices(), icon: Megaphone },
            ],
        },
        {
            id: 'reports',
            title: ui.nav_reports,
            icon: ChartNoAxesCombined,
            items: [
                {
                    title: page.financialPositionLabel,
                    href: financialPosition(),
                    icon: ChartColumn,
                },
                {
                    title: page.profitLossLabel,
                    href: profitLoss(),
                    icon: TrendingUp,
                },
                {
                    title: page.projectResultsLabel,
                    href: projectResults(),
                    icon: FileCheck2,
                },
            ],
        },
    ]);
    const setupGroups = visibleGroups([
        {
            id: 'administration',
            title: ui.nav_administration,
            icon: Settings,
            items: [
                { title: ui.settings, href: profile(), icon: Settings },
                {
                    title: auth.provisionAccountLabel,
                    href: provisionAccount(),
                    icon: UserPlus,
                },
                {
                    title: auth.manageMemberAccessLabel,
                    href: memberAccountAccess(),
                    icon: ShieldCheck,
                },
                {
                    title: auth.manageRoleAccessLabel,
                    href: roleAccess(),
                    icon: Shield,
                },
                { title: page.viewAsLabel, href: viewAs(), icon: Eye },
            ],
        },
        {
            id: 'membership',
            title: ui.nav_membership,
            icon: Users,
            items: [
                {
                    title: page.admissionPolicyLabel,
                    href: admissionPolicy(),
                    icon: BadgeCheck,
                },
                {
                    title: page.memberImportLabel,
                    href: memberImport(),
                    icon: Upload,
                },
            ],
        },
        {
            id: 'finance',
            title: ui.nav_finance,
            icon: Scale,
            items: [
                {
                    title: page.contributionAccountsLabel,
                    href: contributionAccounts(),
                    icon: Banknote,
                },
                {
                    title: page.ledgerChartLabel,
                    href: ledgerChart(),
                    icon: ListTree,
                },
                {
                    title: page.accountingPeriodsLabel,
                    href: accountingPeriods(),
                    icon: CalendarCheck,
                },
                {
                    title: page.openingBalancesLabel,
                    href: openingBalances(),
                    icon: Archive,
                },
                {
                    title: page.journalReversalsLabel,
                    href: journalReversals(),
                    icon: Undo2,
                },
                {
                    title: page.yearEndLabel,
                    href: yearEnd(),
                    icon: CalendarDays,
                },
            ],
        },
        {
            id: 'investments',
            title: ui.nav_investments,
            icon: BriefcaseBusiness,
            items: [
                {
                    title: page.fundingPolicyLabel,
                    href: fundingPolicy(),
                    icon: Shield,
                },
                {
                    title: page.investmentFundingControlsLabel,
                    href: fundingControls(),
                    icon: ListTree,
                },
                {
                    title: page.fundingReconciliationLabel,
                    href: fundingReconciliation(),
                    icon: ClipboardCheck,
                },
            ],
        },
    ]);

    return {
        groups,
        setupGroups,
        setup: { title: ui.setup, href: workspaceSetup(), icon: Settings },
        actions: visibleItems([
            collect,
            {
                title: taskAccess.addMember ? ui.add_member : null,
                href: membershipApplications(),
                icon: UserPlus,
            },
            {
                title: taskAccess.recordExpense ? ui.record_expense : null,
                href: financeVouchers(),
                icon: FileText,
            },
            {
                title: taskAccess.startProject ? ui.start_project : null,
                href: investmentProjects(),
                icon: BriefcaseBusiness,
            },
        ]),
        overview: {
            title: ui.today_tasks,
            href: dashboard(),
            icon: LayoutGrid,
        },
    };
}
