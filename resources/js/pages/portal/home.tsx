import { Head, usePage } from '@inertiajs/react';
import {
    BookOpen,
    CalendarClock,
    CircleCheck,
    Clock,
    Receipt,
    TriangleAlert,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa } from '@/lib/money';

type Status = 'paid' | 'pending' | 'overdue' | 'upcoming';
type Category = 'admission' | 'contribution';
type Copy = Record<string, string> & {
    status: Record<Status, string>;
    categories: Record<Category, string>;
};
type Props = {
    copy: Copy;
    member: { number: string; name: string; status: string };
    balances: {
        deposits: string;
        share: string;
        savings: string;
        advance: string;
    };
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

const statusIcon = {
    paid: CircleCheck,
    pending: Clock,
    overdue: TriangleAlert,
    upcoming: CalendarClock,
};

export default function PortalHome({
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
    const { appLocale } = usePage().props;
    const locale = appLocale === 'bn' ? 'bn-BD' : 'en-BD';
    const money = (paisa: string) => formatPaisa(paisa, appLocale);
    const monthLabel = (period: string) =>
        new Intl.DateTimeFormat(locale, {
            month: 'long',
            year: 'numeric',
            timeZone: 'Asia/Dhaka',
        }).format(new Date(`${period}-01T00:00:00+06:00`));
    const unpaid = dues.filter((due) => due.status !== 'paid');

    return (
        <div className="mx-auto w-full max-w-2xl space-y-5 p-4 sm:p-7">
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <section className="rounded-2xl bg-primary p-4 text-primary-foreground">
                <h2 className="text-lg font-semibold">
                    <bdi>{member.name}</bdi>
                </h2>
                <p className="opacity-90">
                    {copy.member_number}: <bdi>{member.number}</bdi>
                </p>
                <dl className="mt-3 grid grid-cols-2 gap-3">
                    <div>
                        <dt className="text-sm opacity-90">
                            {copy.my_deposits}
                        </dt>
                        <dd className="text-xl font-semibold tabular-nums">
                            {money(balances.deposits)}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-sm opacity-90">{copy.my_dues}</dt>
                        <dd className="text-xl font-semibold tabular-nums">
                            {money(outstanding)}
                        </dd>
                    </div>
                </dl>
            </section>

            <dl className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                {(
                    [
                        ['my_shares', money(balances.share)],
                        ['savings', money(balances.savings)],
                        ['advance', money(balances.advance)],
                        [
                            'monthly',
                            monthly === null ? copy.none : money(monthly),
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
                    <div key={field} className="rounded-xl border bg-card p-3">
                        <dt className="text-sm text-muted-foreground">
                            {copy[field]}
                        </dt>
                        <dd className="font-semibold tabular-nums">{value}</dd>
                    </div>
                ))}
            </dl>
            <p className="text-sm text-muted-foreground">
                {copy.deposits_note}
            </p>

            {meetings.length > 0 && (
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

            {notices.length > 0 && (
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

            <section className="space-y-2">
                <h2 className="font-semibold">{copy.my_dues}</h2>
                {unpaid.length === 0 && (
                    <p className="text-muted-foreground">
                        {dues.length === 0 ? copy.no_dues : copy.none}
                    </p>
                )}
                <ul className="divide-y rounded-2xl border bg-card">
                    {unpaid.map((due) => {
                        const Icon = statusIcon[due.status];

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
                                <span className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm">
                                    <Icon className="size-4" aria-hidden />
                                    {copy.status[due.status]}
                                </span>
                            </li>
                        );
                    })}
                </ul>
            </section>

            <Button className="min-h-12 w-full" asChild>
                <a href={passbookUrl}>
                    <BookOpen aria-hidden />
                    {copy.open_passbook}
                </a>
            </Button>

            <section className="space-y-2">
                <h2 className="font-semibold">{copy.receipts}</h2>
                {receipts.length === 0 && (
                    <p className="text-muted-foreground">{copy.no_receipts}</p>
                )}
                <ul className="divide-y rounded-2xl border bg-card">
                    {receipts.map((receipt) => (
                        <li
                            key={receipt.id}
                            className="flex flex-wrap items-center justify-between gap-2 p-3"
                        >
                            <div
                                className={
                                    receipt.reversed ? 'line-through' : ''
                                }
                            >
                                <p className="font-medium">
                                    {copy.categories[receipt.category]} ·{' '}
                                    {money(receipt.amount)}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    <bdi>{receipt.number}</bdi> · {receipt.date}
                                </p>
                            </div>
                            <div className="flex items-center gap-2">
                                {receipt.reversed && (
                                    <span className="rounded-full border px-3 py-1 text-sm">
                                        {copy.reversed}
                                    </span>
                                )}
                                <a
                                    href={receipt.printUrl}
                                    className="inline-flex min-h-12 items-center gap-1 font-medium text-primary underline"
                                >
                                    <Receipt className="size-4" aria-hidden />
                                    {copy.print}
                                </a>
                            </div>
                        </li>
                    ))}
                </ul>
            </section>
            <p className="text-sm text-muted-foreground">{copy.help}</p>
        </div>
    );
}
