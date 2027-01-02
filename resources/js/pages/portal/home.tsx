import MoneyStat from '@/components/money-stat';
import WorkspaceStatus from '@/components/workspace-status';
import WorkspacePage from '@/components/workspace-page';
import { Head, Link, usePage } from '@inertiajs/react';
import { BookOpen, Receipt } from 'lucide-react';
import { Button } from '@/components/ui/button';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa } from '@/lib/money';
import { section as portalSection } from '@/routes/portal';

type Status = 'paid' | 'pending' | 'overdue' | 'upcoming';
type Category = 'admission' | 'contribution';
type Copy = Record<string, string> & {
    status: Record<Status, string>;
    categories: Record<Category, string>;
};
type Props = {
    section: 'home' | 'deposits' | 'dues' | 'receipts' | 'notices';
    copy: Copy;
    member: { number: string; name: string; status: string };
    balances: {
        deposits: string;
        share: string;
        savings: string;
        advance: string;
    } | null;
    monthly: string | null;
    dues: {
        period: string;
        dueOn: string;
        amount: string;
        paid: string;
        status: Status;
    }[];
    outstanding: string;
    nextDue: string | null;
    lastPayment: { date: string; amount: string } | null;
    receipts: {
        id: number;
        number: string;
        date: string;
        amount: string;
        category: Category;
        reversed: boolean;
        printUrl: string;
    }[];
    passbookUrl: string;
    notices: {
        id: number;
        category: string;
        title: string;
        body: string;
        date: string;
    }[];
    noticeCategories: Record<string, string>;
    meetings: {
        title: string;
        kind: string;
        scheduledAt: string;
        venue: string;
    }[];
    meetingKinds: Record<string, string>;
};

export default function PortalHome({
    section,
    copy,
    member,
    balances,
    monthly,
    dues,
    outstanding,
    nextDue,
    lastPayment,
    receipts,
    passbookUrl,
    notices,
    noticeCategories,
    meetings,
    meetingKinds,
}: Props) {
    const { appLocale, ui } = usePage().props;
    const locale = appLocale === 'bn' ? 'bn-BD' : 'en-BD';
    const money = (paisa: string) => formatPaisa(paisa, appLocale);
    const monthLabel = (period: string) =>
        new Intl.DateTimeFormat(locale, {
            month: 'long',
            year: 'numeric',
            timeZone: 'Asia/Dhaka',
        }).format(new Date(`${period}-01T00:00:00+06:00`));
    const unpaid = dues.filter((due) => due.status !== 'paid');

    const title = {
        home: copy.title,
        deposits: copy.my_deposits,
        dues: copy.my_dues,
        receipts: copy.receipts,
        notices: copy.notices,
    }[section];

    return (
        <WorkspacePage>
            <Head title={title} />
            <WorkspacePageHeader title={title} />
            {section === 'home' && balances && (
                <section className="space-y-4 rounded-2xl bg-primary p-5 text-primary-foreground sm:p-7">
                    <div>
                        <h2 className="text-lg font-semibold">
                            <bdi>{member.name}</bdi>
                        </h2>
                        <p className="text-sm">
                            {copy.member_number} <bdi>{member.number}</bdi>
                        </p>
                    </div>
                    <dl className="grid gap-3 sm:grid-cols-2">
                        <div>
                            <dt className="text-sm">{copy.my_dues}</dt>
                            <dd className="text-4xl font-semibold tabular-nums">
                                {money(outstanding)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-sm">{copy.my_deposits}</dt>
                            <dd className="text-2xl font-semibold tabular-nums">
                                {money(balances.deposits)}
                            </dd>
                        </div>
                    </dl>
                    {nextDue && (
                        <p className="text-sm">
                            {copy.next_due}{' '}
                            <time dateTime={nextDue}>{nextDue}</time>
                        </p>
                    )}
                    <Button variant="secondary" asChild>
                        <Link href={portalSection('dues')}>{copy.my_dues}</Link>
                    </Button>
                </section>
            )}
            {(section === 'home' || section === 'deposits') && balances && (
                <>
                    <dl className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        {(
                            [
                                ['my_shares', money(balances.share)],
                                ['savings', money(balances.savings)],
                                ['advance', money(balances.advance)],
                                [
                                    'monthly',
                                    monthly === null
                                        ? copy.none
                                        : money(monthly),
                                ],
                                ['next_due', nextDue ?? copy.none],
                                [
                                    'last_payment',
                                    lastPayment === null
                                        ? copy.none
                                        : `${money(lastPayment.amount)} · ${lastPayment.date}`,
                                ],
                            ] as const
                        ).map(([field, value]) => (
                            <MoneyStat
                                key={field}
                                label={copy[field]}
                                value={value}
                            />
                        ))}
                    </dl>
                    <p className="text-sm text-muted-foreground">
                        {copy.deposits_note}
                    </p>
                </>
            )}
            {section === 'home' &&
                (notices.length > 0 || meetings.length > 0) && (
                    <Button variant="outline" asChild>
                        <Link href={portalSection('notices')}>
                            {ui.portal_notices}
                        </Link>
                    </Button>
                )}
            {section === 'notices' &&
                notices.length === 0 &&
                meetings.length === 0 && (
                    <p className="text-muted-foreground">{copy.no_updates}</p>
                )}
            {section === 'notices' && meetings.length > 0 && (
                <section className="space-y-2">
                    <h2 className="font-semibold">{copy.upcoming_meetings}</h2>
                    <ul className="divide-y rounded-2xl border bg-card">
                        {meetings.map((meeting, i) => (
                            <li key={i} className="p-3">
                                <p className="font-medium">
                                    <bdi>{meeting.title}</bdi>
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {meetingKinds[meeting.kind]} ·{' '}
                                    {meeting.scheduledAt} ·{' '}
                                    <bdi>{meeting.venue}</bdi>
                                </p>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {section === 'notices' && notices.length > 0 && (
                <section className="space-y-2" aria-labelledby="member-notices">
                    <h2 id="member-notices" className="font-semibold">
                        {copy.notices}
                    </h2>
                    {notices.map((notice) => (
                        <article
                            key={notice.id}
                            className="space-y-1 rounded-2xl border bg-card p-3"
                        >
                            <p className="text-sm text-muted-foreground">
                                {noticeCategories[notice.category]} ·{' '}
                                {notice.date}
                            </p>
                            <h3 className="font-semibold">
                                <bdi>{notice.title}</bdi>
                            </h3>
                            <p className="whitespace-pre-line">
                                <bdi>{notice.body}</bdi>
                            </p>
                        </article>
                    ))}
                </section>
            )}

            {section === 'dues' && (
                <section className="space-y-2">
                    <h2 className="font-semibold">{copy.my_dues}</h2>
                    {unpaid.length === 0 && (
                        <p className="text-muted-foreground">
                            {dues.length === 0 ? copy.no_dues : copy.none}
                        </p>
                    )}
                    <ul className="divide-y rounded-2xl border bg-card">
                        {unpaid.map((due) => {
                            return (
                                <li
                                    key={due.period}
                                    className="flex flex-wrap items-center justify-between gap-2 p-3"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {monthLabel(due.period)}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {copy.due_on}: {due.dueOn} ·{' '}
                                            {copy.remaining}:{' '}
                                            {money(
                                                (
                                                    BigInt(due.amount) -
                                                    BigInt(due.paid)
                                                ).toString(),
                                            )}
                                        </p>
                                    </div>
                                    <WorkspaceStatus
                                        label={copy.status[due.status]}
                                        status={due.status}
                                    />
                                </li>
                            );
                        })}
                    </ul>
                </section>
            )}
            {(section === 'home' || section === 'deposits') && (
                <Button className="min-h-12 w-full" asChild>
                    <a href={passbookUrl}>
                        <BookOpen aria-hidden />
                        {copy.open_passbook}
                    </a>
                </Button>
            )}
            {section === 'receipts' && (
                <section className="space-y-2">
                    <h2 className="font-semibold">{copy.receipts}</h2>
                    {receipts.length === 0 && (
                        <p className="text-muted-foreground">
                            {copy.no_receipts}
                        </p>
                    )}
                    <ul className="divide-y rounded-2xl border bg-card">
                        {receipts.map((receipt) => (
                            <li
                                key={receipt.id}
                                className="flex flex-wrap items-center justify-between gap-2 p-3"
                            >
                                <div>
                                    <p className="font-medium">
                                        {copy.categories[receipt.category]} ·{' '}
                                        {money(receipt.amount)}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        <bdi>{receipt.number}</bdi> ·{' '}
                                        {receipt.date}
                                    </p>
                                </div>
                                <div className="flex items-center gap-2">
                                    {receipt.reversed && (
                                        <WorkspaceStatus
                                            label={copy.reversed}
                                            status="reversed"
                                        />
                                    )}
                                    <a
                                        href={receipt.printUrl}
                                        className="inline-flex min-h-12 items-center gap-1 font-medium text-primary underline"
                                    >
                                        <Receipt
                                            className="size-4"
                                            aria-hidden
                                        />
                                        {copy.print}
                                    </a>
                                </div>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            <p className="text-sm text-muted-foreground">{copy.help}</p>
        </WorkspacePage>
    );
}
