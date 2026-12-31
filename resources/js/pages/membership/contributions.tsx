import { Form, Head, Link, usePage } from '@inertiajs/react';
import {
    CalendarClock,
    CircleAlert,
    CircleCheck,
    Clock,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa, parseTaka } from '@/lib/money';
import {
    contributionsAdvance,
    contributionsStore,
    show,
} from '@/routes/member-register';

type Status = 'paid' | 'pending' | 'overdue' | 'upcoming';
type Method = 'cash' | 'bank' | 'bkash' | 'nagad' | 'other';
type Copy = Record<string, string> & {
    status: Record<Status, string>;
    methods: Record<Method, string>;
    blockers: Record<string, string>;
};
type Due = {
    id: number;
    period: string;
    dueOn: string;
    amount: string;
    paid: string;
    status: Status;
};
type Props = {
    copy: Copy;
    member: { id: number; number: string; name: string | null };
    dues: Due[];
    advance: string;
    blockers: string[];
    accounts: { id: number; name: string }[];
    methods: Method[];
    receipts: {
        id: number;
        number: string;
        date: string;
        amount: string;
        printUrl: string | null;
        reversed: boolean;
        reverseUrl: string | null;
    }[];
    today: string;
    requestKey: string;
};

const statusIcon = {
    paid: CircleCheck,
    pending: Clock,
    overdue: TriangleAlert,
    upcoming: CalendarClock,
};
const selectClass = 'min-h-12 rounded-xl border bg-background px-3';

export default function MemberContributions({
    copy,
    member,
    dues,
    advance,
    blockers,
    accounts,
    methods,
    receipts,
    today,
    requestKey,
}: Props) {
    const { appLocale } = usePage().props;
    const locale = appLocale === 'bn' ? 'bn-BD' : 'en-BD';
    const money = (paisa: bigint | string) =>
        formatPaisa(paisa.toString(), appLocale);
    const monthLabel = (period: string) =>
        new Intl.DateTimeFormat(locale, {
            month: 'long',
            year: 'numeric',
            timeZone: 'Asia/Dhaka',
        }).format(new Date(`${period}-01T00:00:00+06:00`));
    const [amountText, setAmountText] = useState('');
    const [method, setMethod] = useState<Method>('cash');
    const [confirmed, setConfirmed] = useState(false);
    const advanceBalance = BigInt(advance);
    const outstanding = dues.reduce(
        (sum, due) => sum + BigInt(due.amount) - BigInt(due.paid),
        0n,
    );

    // Mirrors the server: advance first, then this payment, oldest month first.
    const amount = parseTaka(amountText);
    const preview: { period: string; advance: bigint; cash: bigint }[] = [];
    let fromAdvance = advanceBalance;
    let fromCash = amount ?? 0n;
    for (const due of dues) {
        let remaining = BigInt(due.amount) - BigInt(due.paid);
        const takeAdvance = remaining < fromAdvance ? remaining : fromAdvance;
        remaining -= takeAdvance;
        fromAdvance -= takeAdvance;
        const takeCash = remaining < fromCash ? remaining : fromCash;
        fromCash -= takeCash;
        if (takeAdvance > 0n || takeCash > 0n) {
            preview.push({
                period: due.period,
                advance: takeAdvance,
                cash: takeCash,
            });
        }
    }

    return (
        <div className="mx-auto w-full max-w-2xl space-y-5 p-4 sm:p-7">
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <section className="rounded-2xl border bg-card p-4">
                <h2 className="text-lg font-semibold">
                    <bdi>{member.name}</bdi>
                </h2>
                <p className="text-muted-foreground">
                    {copy.member_number}: <bdi>{member.number}</bdi>
                </p>
                <dl className="mt-3 grid grid-cols-2 gap-3">
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            {copy.outstanding}
                        </dt>
                        <dd className="text-lg font-semibold tabular-nums">
                            {money(outstanding)}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            {copy.advance}
                        </dt>
                        <dd className="text-lg font-semibold tabular-nums">
                            {money(advanceBalance)}
                        </dd>
                    </div>
                </dl>
            </section>

            <section className="space-y-2">
                <h2 className="font-semibold">{copy.dues}</h2>
                {dues.length === 0 && (
                    <p className="text-muted-foreground">{copy.no_dues}</p>
                )}
                <ul className="divide-y rounded-2xl border bg-card">
                    {dues.map((due) => {
                        const Icon = statusIcon[due.status];

                        return (
                            <li
                                key={due.id}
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
                                            BigInt(due.amount) -
                                                BigInt(due.paid),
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

            {blockers.length > 0 && (
                <section
                    className="space-y-2 rounded-2xl border border-dashed p-4"
                    role="alert"
                >
                    <p className="flex items-center gap-2 font-medium">
                        <CircleAlert className="size-5" aria-hidden />
                        {copy.blocked}
                    </p>
                    <ul className="list-disc space-y-1 ps-6">
                        {blockers.map((blocker) => (
                            <li key={blocker}>{copy.blockers[blocker]}</li>
                        ))}
                    </ul>
                </section>
            )}

            {blockers.length === 0 &&
                advanceBalance > 0n &&
                outstanding > 0n && (
                    <Form {...contributionsAdvance.form(member.id)}>
                        {({ errors, processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="request_key"
                                    value={requestKey}
                                />
                                <Button
                                    variant="outline"
                                    className="min-h-12 w-full"
                                    disabled={processing}
                                >
                                    {copy.apply_advance}
                                </Button>
                                <InputError message={errors.collection} />
                            </>
                        )}
                    </Form>
                )}

            {blockers.length === 0 && (
                <Form
                    {...contributionsStore.form(member.id)}
                    className="grid gap-3 rounded-2xl border bg-card p-4"
                    onSuccess={() => {
                        setAmountText('');
                        setConfirmed(false);
                    }}
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="request_key"
                                value={requestKey}
                            />
                            <label className="grid gap-1">
                                {copy.amount}
                                <Input
                                    name="amount"
                                    inputMode="decimal"
                                    autoComplete="off"
                                    required
                                    value={amountText}
                                    onChange={(event) =>
                                        setAmountText(event.target.value)
                                    }
                                    className="min-h-12 text-lg tabular-nums"
                                />
                                <InputError message={errors.amount} />
                            </label>
                            {amount !== null && amount > 0n && (
                                <div
                                    className="rounded-xl bg-muted p-3 text-sm"
                                    aria-live="polite"
                                >
                                    <p className="mb-1 font-medium">
                                        {copy.preview}
                                    </p>
                                    <ul className="space-y-1">
                                        {preview.map((row) => (
                                            <li
                                                key={row.period}
                                                className="flex justify-between gap-2"
                                            >
                                                <span>
                                                    {monthLabel(row.period)}
                                                </span>
                                                <span className="tabular-nums">
                                                    {row.advance > 0n &&
                                                        `${copy.preview_advance} ${money(row.advance)} `}
                                                    {row.cash > 0n &&
                                                        `${copy.preview_cash} ${money(row.cash)}`}
                                                </span>
                                            </li>
                                        ))}
                                        {fromCash > 0n && (
                                            <li className="flex justify-between gap-2 font-medium">
                                                <span>
                                                    {copy.preview_new_advance}
                                                </span>
                                                <span className="tabular-nums">
                                                    {money(fromCash)}
                                                </span>
                                            </li>
                                        )}
                                    </ul>
                                </div>
                            )}
                            <label className="grid gap-1">
                                {copy.date}
                                <Input
                                    name="date"
                                    type="date"
                                    max={today}
                                    defaultValue={today}
                                    required
                                    className="min-h-12"
                                />
                            </label>
                            <label className="grid gap-1">
                                {copy.method}
                                <select
                                    name="method"
                                    value={method}
                                    onChange={(event) =>
                                        setMethod(event.target.value as Method)
                                    }
                                    className={selectClass}
                                >
                                    {methods.map((item) => (
                                        <option key={item} value={item}>
                                            {copy.methods[item]}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="grid gap-1">
                                {copy.account}
                                <select
                                    name="account"
                                    required
                                    defaultValue=""
                                    className={selectClass}
                                >
                                    <option value="" disabled>
                                        {copy.account}
                                    </option>
                                    {accounts.map((account) => (
                                        <option
                                            key={account.id}
                                            value={account.id}
                                        >
                                            {account.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="grid gap-1">
                                {copy.reference}
                                <Input
                                    name="reference"
                                    required={method !== 'cash'}
                                    maxLength={255}
                                    className="min-h-12"
                                    aria-describedby="reference-hint"
                                />
                                <span
                                    id="reference-hint"
                                    className="text-sm text-muted-foreground"
                                >
                                    {copy.reference_hint}
                                </span>
                                <InputError message={errors.reference} />
                            </label>
                            <label className="flex min-h-12 items-center gap-3">
                                <input
                                    type="checkbox"
                                    className="size-5"
                                    checked={confirmed}
                                    onChange={(event) =>
                                        setConfirmed(event.target.checked)
                                    }
                                />
                                {copy.confirm_check}
                            </label>
                            <InputError message={errors.collection} />
                            <Button
                                className="min-h-12"
                                disabled={
                                    processing ||
                                    !confirmed ||
                                    amount === null ||
                                    amount === 0n
                                }
                            >
                                {copy.confirm}
                                {amount !== null &&
                                    amount > 0n &&
                                    ` · ${money(amount)}`}
                            </Button>
                            <p className="text-sm text-muted-foreground">
                                {copy.retry_hint}
                            </p>
                        </>
                    )}
                </Form>
            )}

            {receipts.length > 0 && (
                <section className="space-y-2">
                    <h2 className="font-semibold">{copy.receipts}</h2>
                    <ul className="divide-y rounded-2xl border bg-card">
                        {receipts.map((receipt) => (
                            <li
                                key={receipt.id}
                                className="flex flex-wrap items-center justify-between gap-2 p-3"
                            >
                                <span
                                    className={
                                        receipt.reversed ? 'line-through' : ''
                                    }
                                >
                                    <bdi>{receipt.number}</bdi> · {receipt.date}{' '}
                                    · {money(receipt.amount)}
                                </span>
                                {receipt.reversed && (
                                    <span className="rounded-full border px-3 py-1 text-sm">
                                        {copy.reversed}
                                    </span>
                                )}
                                {receipt.reverseUrl !== null && (
                                    <a
                                        href={receipt.reverseUrl}
                                        className="inline-flex min-h-12 items-center text-sm underline"
                                    >
                                        {copy.request_reversal}
                                    </a>
                                )}
                                {receipt.printUrl !== null && (
                                    <a
                                        href={receipt.printUrl}
                                        className="inline-flex min-h-12 items-center font-medium text-primary underline"
                                    >
                                        {copy.print}
                                    </a>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <Button variant="outline" className="min-h-12" asChild>
                <Link href={show(member.id)}>{copy.back}</Link>
            </Button>
        </div>
    );
}
