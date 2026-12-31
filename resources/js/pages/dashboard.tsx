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
import { index as membershipApplications } from '@/routes/membership-applications';

type Props = {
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

    return (
        <div className="mx-auto w-full max-w-6xl space-y-5 p-4 sm:space-y-7 sm:p-7 lg:p-10">
            <Head title={ui.overview} />

            <header className="flex items-center justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-sm font-medium text-muted-foreground">
                        {ui.welcome}
                    </p>
                    <h1 className="text-2xl leading-snug font-semibold break-words sm:text-3xl">
                        {auth.user.name}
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

            {membershipOverview ? (
                <section
                    className="space-y-3"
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
                <section
                    className="space-y-3"
                    aria-labelledby="finance-overview"
                >
                    <div>
                        <h2
                            id="finance-overview"
                            className="text-lg font-semibold"
                        >
                            {ui.finance_overview}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {ui.as_of_today}
                        </p>
                    </div>
                    <dl className="grid grid-cols-2 gap-2.5 sm:gap-4 lg:grid-cols-4">
                        {(
                            [
                                ['cash_bank', financialOverview.cash],
                                [
                                    'month_collections',
                                    financialOverview.monthCollections,
                                ],
                                [
                                    'month_expected',
                                    financialOverview.monthExpected,
                                ],
                                ['overdue_dues', financialOverview.overdue],
                                ['share_capital', financialOverview.shares],
                                ['member_savings', financialOverview.savings],
                                ['member_advances', financialOverview.advances],
                                [
                                    'current_earnings',
                                    financialOverview.earnings,
                                ],
                                ['total_assets', financialOverview.assets],
                                [
                                    'total_liabilities',
                                    financialOverview.liabilities,
                                ],
                                ['total_equity', financialOverview.equity],
                            ] as const
                        ).map(([label, value]) => (
                            <div
                                key={label}
                                className="min-w-0 rounded-2xl border bg-card p-3 sm:p-4"
                            >
                                <dt className="text-sm leading-snug font-medium break-words text-muted-foreground">
                                    {ui[label]}
                                </dt>
                                <dd className="mt-1 text-lg font-semibold break-words tabular-nums">
                                    {value.startsWith('-')
                                        ? `−${formatPaisa(value.slice(1), appLocale)}`
                                        : formatPaisa(value, appLocale)}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </section>
            )}

            <section className="space-y-3" aria-labelledby="dashboard-actions">
                <h2 id="dashboard-actions" className="text-lg font-semibold">
                    {ui.quick_actions}
                </h2>
                <div className="grid grid-cols-2 gap-2.5 sm:gap-4 lg:grid-cols-3">
                    {actions.map(({ title, href, icon: Icon }) => (
                        <Link
                            key={href.url}
                            href={href}
                            className="group flex min-h-22 min-w-0 flex-col items-start justify-center gap-2 rounded-2xl border bg-accent p-3 text-sm leading-snug font-semibold text-accent-foreground transition-colors hover:border-primary focus-visible:outline-2 focus-visible:outline-ring sm:p-4"
                        >
                            <span className="flex w-full items-center justify-between gap-2 text-primary">
                                <Icon className="size-5 shrink-0" aria-hidden />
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
        </div>
    );
}
