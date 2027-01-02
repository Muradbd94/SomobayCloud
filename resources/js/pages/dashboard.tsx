import MoneyStat from '@/components/money-stat';
import WorkspacePage from '@/components/workspace-page';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowUpRight,
    ClipboardCheck,
    ClipboardList,
    Sprout,
    Users,
} from 'lucide-react';
import { useWorkspaceNavigation } from '@/hooks/use-workspace-navigation';
import { formatPaisa } from '@/lib/money';
import { index as financialPosition } from '@/routes/reports/financial-position';
import { index as membershipApplications } from '@/routes/membership-applications';

type Props = {
    pendingApprovals: { label: string; url: string; count: number }[] | null;
    collectionTrend:
        | { period: string; received: string; expected: string }[]
        | null;
    membershipOverview: {
        registered: number;
        awaitingVerification: number;
        awaitingDecision: number;
    } | null;
    financialOverview: Record<
        | 'cash'
        | 'shares'
        | 'savings'
        | 'advances'
        | 'monthCollections'
        | 'monthExpected'
        | 'overdue'
        | 'assets'
        | 'liabilities'
        | 'equity'
        | 'earnings',
        string
    > | null;
};

export default function Dashboard({
    membershipOverview,
    financialOverview,
    pendingApprovals,
    collectionTrend,
}: Props) {
    const { auth, appLocale, ui, societyBrand } = usePage().props;
    const { actions } = useWorkspaceNavigation();
    const number = new Intl.NumberFormat(
        appLocale === 'bn' ? 'bn-BD' : 'en-BD',
    );
    const memberNumber =
        typeof auth.user.member_number === 'string'
            ? auth.user.member_number
            : null;
    const trendMaximum = (collectionTrend ?? []).reduce((maximum, month) => {
        const received = BigInt(month.received);
        const expected = BigInt(month.expected);
        const largest = received > expected ? received : expected;
        return largest > maximum ? largest : maximum;
    }, BigInt(1));
    const width = (value: string) =>
        `${Number((BigInt(value) * BigInt(10000)) / trendMaximum) / 100}%`;
    const monthName = new Intl.DateTimeFormat(
        appLocale === 'bn' ? 'bn-BD' : 'en-BD',
        {
            month: 'short',
            year: 'numeric',
            timeZone: 'Asia/Dhaka',
        },
    );

    return (
        <WorkspacePage>
            <Head title={ui.today_tasks} />

            <header className="flex items-center justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-sm font-medium text-muted-foreground">
                        <bdi>{auth.user.name}</bdi>
                    </p>
                    <h1 className="text-2xl leading-snug font-semibold break-words sm:text-3xl">
                        {ui.today_tasks}
                    </h1>
                </div>
                <span className="grid size-11 shrink-0 place-items-center overflow-hidden rounded-xl bg-accent text-primary md:size-12">
                    {societyBrand.logoUrl ? (
                        <img
                            src={societyBrand.logoUrl}
                            alt=""
                            className="size-full bg-white object-contain p-1"
                        />
                    ) : (
                        <Sprout className="size-6" aria-hidden />
                    )}
                </span>
            </header>

            {actions.length > 0 && (
                <section
                    className="space-y-3"
                    aria-labelledby="dashboard-actions"
                >
                    <h2
                        id="dashboard-actions"
                        className="text-lg font-semibold"
                    >
                        {ui.quick_actions}
                    </h2>
                    <div className="grid grid-cols-2 gap-2.5 sm:gap-4 xl:grid-cols-4">
                        {actions.map(({ title, href, icon: Icon }) => (
                            <Link
                                key={href.url}
                                href={href}
                                className="group flex min-h-22 min-w-0 flex-col items-start justify-center gap-2 rounded-2xl border bg-accent p-3 text-sm leading-snug font-semibold text-accent-foreground transition-colors hover:border-primary focus-visible:outline-2 focus-visible:outline-ring sm:p-4"
                            >
                                <span className="flex w-full items-center justify-between gap-2 text-primary">
                                    <Icon
                                        className="size-5 shrink-0"
                                        aria-hidden
                                    />
                                    <ArrowUpRight
                                        className="size-4 shrink-0"
                                        aria-hidden
                                    />
                                </span>
                                <span className="break-words">{title}</span>
                            </Link>
                        ))}
                    </div>
                </section>
            )}
            {pendingApprovals !== null && (
                <section
                    id="pending-approvals"
                    className="scroll-mt-24 space-y-3"
                    aria-labelledby="pending-approvals-title"
                >
                    <h2
                        id="pending-approvals-title"
                        className="text-lg font-semibold"
                    >
                        {ui.waiting_approvals}
                    </h2>
                    {pendingApprovals.length === 0 ? (
                        <p className="rounded-2xl border bg-card p-4 text-sm text-muted-foreground">
                            {ui.no_approvals}
                        </p>
                    ) : (
                        <ul className="divide-y rounded-2xl border bg-card">
                            {pendingApprovals.map((item) => (
                                <li key={item.url}>
                                    <Link
                                        href={item.url}
                                        className="flex min-h-12 items-center gap-3 px-4 py-2 hover:bg-muted"
                                    >
                                        <span className="flex-1 font-medium">
                                            {item.label}
                                        </span>
                                        <span className="rounded-full bg-status-warning-bg px-2.5 py-1 text-sm font-semibold text-status-warning tabular-nums">
                                            {number.format(item.count)}
                                        </span>
                                        <ArrowUpRight
                                            className="size-4 text-muted-foreground"
                                            aria-hidden
                                        />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            )}
            {membershipOverview ? (
                <section
                    className="grid gap-3 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] xl:gap-4"
                    aria-labelledby="membership-overview"
                >
                    <div className="brand-panel flex items-center justify-between gap-3 rounded-2xl p-5 sm:p-7">
                        <div className="min-w-0">
                            <h2
                                id="membership-overview"
                                className="text-sm font-semibold text-emerald-100"
                            >
                                {ui.registered_members}
                            </h2>
                            <p className="mt-1 text-4xl font-semibold tabular-nums sm:text-5xl">
                                {number.format(membershipOverview.registered)}
                            </p>
                        </div>
                        <div className="grid size-14 shrink-0 place-items-center rounded-2xl border border-white/25 bg-white/10 text-emerald-100">
                            <Users className="size-7" aria-hidden />
                        </div>
                    </div>
                    <div className="grid grid-cols-2 gap-2.5 sm:gap-4">
                        {[
                            {
                                label: ui.awaiting_verification,
                                value: membershipOverview.awaitingVerification,
                                Icon: ClipboardList,
                            },
                            {
                                label: ui.awaiting_decision,
                                value: membershipOverview.awaitingDecision,
                                Icon: ClipboardCheck,
                            },
                        ].map(({ label, value, Icon }) => (
                            <Link
                                key={label}
                                href={membershipApplications()}
                                className="flex min-w-0 flex-col items-start gap-2 rounded-2xl border bg-card p-3 shadow-xs hover:bg-accent focus-visible:outline-2 focus-visible:outline-ring sm:p-4"
                            >
                                <Icon
                                    className="size-5 text-primary"
                                    aria-hidden
                                />
                                <span className="text-sm leading-snug font-medium break-words text-muted-foreground">
                                    {label}
                                </span>
                                <span className="text-xl font-semibold tabular-nums">
                                    {number.format(value)}
                                </span>
                            </Link>
                        ))}
                    </div>
                </section>
            ) : (
                memberNumber && (
                    <section className="brand-panel rounded-2xl p-5 sm:p-7">
                        <h2 className="text-sm font-semibold text-emerald-100">
                            {ui.member_number}
                        </h2>
                        <p className="mt-1 text-2xl font-semibold break-words tabular-nums">
                            <bdi>{memberNumber}</bdi>
                        </p>
                    </section>
                )
            )}

            {financialOverview && (
                <div className="grid gap-5 lg:grid-cols-2">
                    <section
                        className="space-y-3"
                        aria-labelledby="finance-monthly"
                    >
                        <h2
                            id="finance-monthly"
                            className="text-lg font-semibold"
                        >
                            {ui.this_month}
                        </h2>
                        <dl className="grid grid-cols-2 gap-2.5">
                            <MoneyStat
                                label={ui.month_collections}
                                value={formatPaisa(
                                    financialOverview.monthCollections,
                                    appLocale,
                                )}
                            />
                            <MoneyStat
                                label={ui.month_expected}
                                value={formatPaisa(
                                    financialOverview.monthExpected,
                                    appLocale,
                                )}
                            />
                        </dl>
                    </section>
                    <section
                        className="space-y-3"
                        aria-labelledby="finance-balances"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2
                                id="finance-balances"
                                className="text-lg font-semibold"
                            >
                                {ui.account_balances}
                            </h2>
                            <Link
                                href={financialPosition()}
                                className="inline-flex min-h-12 items-center gap-2 text-sm font-medium text-primary underline underline-offset-4"
                            >
                                {ui.nav_reports}
                                <ArrowUpRight className="size-4" aria-hidden />
                            </Link>
                        </div>
                        <dl className="grid grid-cols-2 gap-2.5 xl:grid-cols-3">
                            <MoneyStat
                                label={ui.cash_bank}
                                value={formatPaisa(
                                    financialOverview.cash,
                                    appLocale,
                                )}
                            />
                            <MoneyStat
                                label={ui.overdue_dues}
                                value={formatPaisa(
                                    financialOverview.overdue,
                                    appLocale,
                                )}
                            />
                            <MoneyStat
                                label={ui.total_equity}
                                value={formatPaisa(
                                    financialOverview.equity,
                                    appLocale,
                                )}
                            />
                        </dl>
                        <details className="rounded-2xl border bg-card p-3">
                            <summary className="min-h-12 cursor-pointer py-3 text-sm font-semibold">
                                {ui.nav_finance}
                            </summary>
                            <dl className="grid grid-cols-2 gap-2.5 2xl:grid-cols-3">
                                {(
                                    [
                                        [
                                            'share_capital',
                                            financialOverview.shares,
                                        ],
                                        [
                                            'member_savings',
                                            financialOverview.savings,
                                        ],
                                        [
                                            'member_advances',
                                            financialOverview.advances,
                                        ],
                                        [
                                            'current_earnings',
                                            financialOverview.earnings,
                                        ],
                                        [
                                            'total_assets',
                                            financialOverview.assets,
                                        ],
                                        [
                                            'total_liabilities',
                                            financialOverview.liabilities,
                                        ],
                                    ] as const
                                ).map(([key, value]) => (
                                    <MoneyStat
                                        key={key}
                                        label={ui[key]}
                                        value={formatPaisa(value, appLocale)}
                                    />
                                ))}
                            </dl>
                        </details>
                    </section>
                </div>
            )}
            {collectionTrend && collectionTrend.length > 0 && (
                <section
                    aria-labelledby="collection-trend"
                    className="space-y-4 rounded-2xl border bg-card p-4 sm:p-6"
                >
                    <h2 id="collection-trend" className="text-lg font-semibold">
                        {ui.collection_trend}
                    </h2>
                    <ul className="grid gap-4 @3xl:grid-cols-2">
                        {collectionTrend.map((month) => (
                            <li
                                key={month.period}
                                className="min-w-0 space-y-2 rounded-xl border p-3"
                            >
                                <h3 className="text-sm font-semibold">
                                    {monthName.format(
                                        new Date(
                                            month.period + '-01T00:00:00+06:00',
                                        ),
                                    )}
                                </h3>
                                {[
                                    {
                                        label: ui.trend_received,
                                        amount: month.received,
                                        fill: 'bg-chart-1',
                                    },
                                    {
                                        label: ui.trend_expected,
                                        amount: month.expected,
                                        fill: 'bg-chart-3',
                                    },
                                ].map(({ label, amount, fill }) => (
                                    <div key={label}>
                                        <div className="flex flex-wrap justify-between gap-1 text-sm">
                                            <span className="text-muted-foreground">
                                                {label}
                                            </span>
                                            <span className="font-medium tabular-nums">
                                                {formatPaisa(amount, appLocale)}
                                            </span>
                                        </div>
                                        <div
                                            className="mt-1 h-2 rounded-full bg-muted"
                                            aria-hidden
                                        >
                                            <div
                                                className={`h-full rounded-full ${fill}`}
                                                style={{ width: width(amount) }}
                                            />
                                        </div>
                                    </div>
                                ))}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </WorkspacePage>
    );
}
