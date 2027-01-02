import { CircleCheck } from 'lucide-react';
import { collectPayment } from '@/routes';
import ReceiptActions from '@/components/receipt-actions';
import WorkspacePage from '@/components/workspace-page';
import { DataTable } from '@/components/data-table';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import WorkspaceStatus from '@/components/workspace-status';
import { formatPaisa, parseTaka, zeroPaisa } from '@/lib/money';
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
        viewUrl: string | null;
        reversed: boolean;
        reverseUrl: string | null;
    }[];
    postedReceipt: {
        number: string;
        amount: string;
        printUrl: string | null;
    } | null;
    today: string;
    requestKey: string;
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
    postedReceipt,
    today,
    requestKey,
}: Props) {
    const { appLocale, ui } = usePage().props;
    const locale = appLocale === 'bn' ? 'bn-BD' : 'en-BD';
    const money = (paisa: bigint | string) =>
        formatPaisa(paisa.toString(), appLocale);
    const monthLabel = (period: string) =>
        new Intl.DateTimeFormat(locale, {
            month: 'long',
            year: 'numeric',
            timeZone: 'Asia/Dhaka',
        }).format(new Date(`${period}-01T00:00:00+06:00`));
    const dateFormatter = new Intl.DateTimeFormat(locale, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'Asia/Dhaka',
    });
    const formatDate = (date: string) =>
        dateFormatter.format(new Date(date + 'T00:00:00+06:00'));
    const [amountText, setAmountText] = useState('');
    const [receiptDate, setReceiptDate] = useState(today);
    const [method, setMethod] = useState<Method>('cash');
    const [receivingAccount, setReceivingAccount] = useState('');
    const [paymentReference, setPaymentReference] = useState('');
    const [confirmed, setConfirmed] = useState(false);
    const [reviewing, setReviewing] = useState(false);
    const advanceBalance = BigInt(advance);
    const outstanding = dues.reduce(
        (sum, due) => sum + BigInt(due.amount) - BigInt(due.paid),
        zeroPaisa,
    );

    // Mirrors the server: advance first, then this payment, oldest month first.
    const amount = parseTaka(amountText);
    const preview: { period: string; advance: bigint; cash: bigint }[] = [];
    let fromAdvance = advanceBalance;
    let fromCash = amount ?? zeroPaisa;
    for (const due of dues) {
        let remaining = BigInt(due.amount) - BigInt(due.paid);
        const takeAdvance = remaining < fromAdvance ? remaining : fromAdvance;
        remaining -= takeAdvance;
        fromAdvance -= takeAdvance;
        const takeCash = remaining < fromCash ? remaining : fromCash;
        fromCash -= takeCash;
        if (takeAdvance > zeroPaisa || takeCash > zeroPaisa) {
            preview.push({
                period: due.period,
                advance: takeAdvance,
                cash: takeCash,
            });
        }
    }

    const firstDue = dues.find((due) => BigInt(due.amount) > BigInt(due.paid));
    const oldestAmount = firstDue
        ? BigInt(firstDue.amount) - BigInt(firstDue.paid)
        : zeroPaisa;
    const suggest = (due: bigint) => {
        const cash = due > advanceBalance ? due - advanceBalance : zeroPaisa;
        return cash > zeroPaisa
            ? (cash / BigInt(100)).toString() +
                  '.' +
                  (cash % BigInt(100)).toString().padStart(2, '0')
            : null;
    };
    const oldest = suggest(oldestAmount);
    const allDues = suggest(outstanding);

    if (postedReceipt) {
        return (
            <WorkspacePage>
                <Head title={copy.posted} />
                <section
                    role="status"
                    className="mx-auto grid max-w-lg justify-items-center gap-4 rounded-2xl border bg-card p-6 text-center sm:p-8"
                >
                    <CircleCheck
                        aria-hidden
                        className="size-12 text-status-success"
                    />
                    <h1 className="text-2xl font-semibold">{copy.posted}</h1>
                    <p className="text-3xl font-semibold tabular-nums">
                        {money(postedReceipt.amount)}
                    </p>
                    <p>
                        <bdi>{member.name}</bdi> · <bdi>{member.number}</bdi>
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {copy.receipt_number} <bdi>{postedReceipt.number}</bdi>
                    </p>
                    <div className="flex flex-wrap justify-center gap-2">
                        <Button asChild>
                            <Link href={collectPayment()}>
                                {copy.next_member}
                            </Link>
                        </Button>
                        {postedReceipt.printUrl && (
                            <Button variant="outline" asChild>
                                <a href={postedReceipt.printUrl}>
                                    {copy.print}
                                </a>
                            </Button>
                        )}
                        <Button variant="outline" asChild>
                            <Link href={show(member.id)}>{copy.back}</Link>
                        </Button>
                    </div>
                </section>
            </WorkspacePage>
        );
    }

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader
                title={copy.title}
                action={
                    <Button variant="outline" asChild>
                        <Link href={show(member.id)}>{copy.back}</Link>
                    </Button>
                }
            />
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

            <div className="grid min-w-0 items-start gap-5 xl:grid-cols-[minmax(0,1.55fr)_minmax(24rem,1fr)]">
                <div className="row-start-1 min-w-0 space-y-3 xl:col-start-2">
                    {blockers.length > 0 && (
                        <section
                            className="space-y-2 rounded-2xl border border-dashed p-4"
                            role="alert"
                        >
                            <p className="flex items-center gap-2 font-medium">
                                <CircleAlert
                                    className="size-5 shrink-0 accent-primary"
                                    aria-hidden
                                />
                                {copy.blocked}
                            </p>
                            <ul className="list-disc space-y-1 ps-6">
                                {blockers.map((blocker) => (
                                    <li key={blocker}>
                                        {copy.blockers[blocker]}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    {blockers.length === 0 &&
                        advanceBalance > zeroPaisa &&
                        outstanding > zeroPaisa && (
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
                                        <InputError
                                            className="sm:col-span-2"
                                            message={errors.collection}
                                        />
                                    </>
                                )}
                            </Form>
                        )}

                    {blockers.length === 0 && (
                        <Form
                            {...contributionsStore.form(member.id)}
                            className="grid min-w-0 gap-4 rounded-2xl border bg-card p-4 shadow-xs sm:grid-cols-2 sm:p-5"
                            onBefore={() => reviewing && confirmed}
                            onError={() => setReviewing(false)}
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
                                    <h2 className="text-lg font-semibold sm:col-span-2">
                                        {reviewing
                                            ? copy.review_payment
                                            : copy.record_payment}
                                    </h2>
                                    <div
                                        className={
                                            reviewing ? 'hidden' : 'contents'
                                        }
                                    >
                                        <label className="grid gap-1">
                                            {copy.amount}
                                            <Input
                                                name="amount"
                                                inputMode="decimal"
                                                autoComplete="off"
                                                required
                                                value={amountText}
                                                onChange={(event) =>
                                                    setAmountText(
                                                        event.target.value,
                                                    )
                                                }
                                                className="min-h-12 text-lg tabular-nums"
                                            />
                                            <InputError
                                                message={errors.amount}
                                            />
                                        </label>
                                        {(oldest || allDues) && (
                                            <div className="flex flex-wrap items-end gap-2">
                                                {oldest && (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        onClick={() =>
                                                            setAmountText(
                                                                oldest,
                                                            )
                                                        }
                                                    >
                                                        {
                                                            copy.oldest_installment
                                                        }
                                                    </Button>
                                                )}
                                                {allDues &&
                                                    allDues !== oldest && (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            onClick={() =>
                                                                setAmountText(
                                                                    allDues,
                                                                )
                                                            }
                                                        >
                                                            {
                                                                copy.all_outstanding
                                                            }
                                                        </Button>
                                                    )}
                                            </div>
                                        )}
                                        <div className="grid min-w-0 gap-1">
                                            <label htmlFor="contribution-receipt-date">
                                                {copy.date}
                                            </label>
                                            <div className="flex flex-wrap gap-2">
                                                <Input
                                                    id="contribution-receipt-date"
                                                    name="date"
                                                    type="date"
                                                    max={today}
                                                    value={receiptDate}
                                                    onChange={(event) =>
                                                        setReceiptDate(
                                                            event.target.value,
                                                        )
                                                    }
                                                    aria-describedby="contribution-date-hint"
                                                    required
                                                    className="min-h-12 min-w-32 flex-1"
                                                />
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    onClick={() =>
                                                        setReceiptDate(today)
                                                    }
                                                >
                                                    {copy.today}
                                                </Button>
                                            </div>
                                            <span
                                                id="contribution-date-hint"
                                                className="text-sm text-muted-foreground"
                                            >
                                                {copy.date_hint}
                                            </span>
                                            <InputError message={errors.date} />
                                        </div>
                                        <label className="grid gap-1">
                                            {copy.method}
                                            <select
                                                name="method"
                                                value={method}
                                                onChange={(event) =>
                                                    setMethod(
                                                        event.target
                                                            .value as Method,
                                                    )
                                                }
                                                className={selectClass}
                                            >
                                                {methods.map((item) => (
                                                    <option
                                                        key={item}
                                                        value={item}
                                                    >
                                                        {copy.methods[item]}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError
                                                message={errors.method}
                                            />
                                        </label>
                                        <label className="grid min-w-0 gap-1">
                                            {copy.account}
                                            <select
                                                name="account"
                                                required
                                                value={receivingAccount}
                                                onChange={(event) =>
                                                    setReceivingAccount(
                                                        event.target.value,
                                                    )
                                                }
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
                                            <InputError
                                                message={errors.account}
                                            />
                                        </label>
                                        <label className="grid min-w-0 gap-1 sm:col-span-2">
                                            {copy.reference}
                                            <Input
                                                name="reference"
                                                value={paymentReference}
                                                onChange={(event) =>
                                                    setPaymentReference(
                                                        event.target.value,
                                                    )
                                                }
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
                                            <InputError
                                                message={errors.reference}
                                            />
                                        </label>
                                        <Button
                                            className="sm:col-span-2"
                                            type="button"
                                            disabled={
                                                amount === null ||
                                                amount === zeroPaisa
                                            }
                                            onClick={(event) => {
                                                if (
                                                    event.currentTarget.form?.reportValidity()
                                                )
                                                    setReviewing(true);
                                            }}
                                        >
                                            {copy.review_payment}
                                        </Button>
                                    </div>
                                    <InputError
                                        className="sm:col-span-2"
                                        message={errors.collection}
                                    />
                                    <div
                                        className={
                                            reviewing ? 'contents' : 'hidden'
                                        }
                                    >
                                        <div className="flex flex-wrap justify-between gap-2 sm:col-span-2">
                                            <p className="text-lg font-semibold tabular-nums">
                                                {amount === null
                                                    ? ''
                                                    : money(amount)}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {receiptDate &&
                                                    formatDate(
                                                        receiptDate,
                                                    )}{' '}
                                                · {copy.methods[method]}
                                            </p>
                                        </div>
                                        <p className="text-sm text-muted-foreground sm:col-span-2">
                                            {copy.account}{' '}
                                            <bdi>
                                                {
                                                    accounts.find(
                                                        (account) =>
                                                            String(
                                                                account.id,
                                                            ) ===
                                                            receivingAccount,
                                                    )?.name
                                                }
                                            </bdi>
                                            {paymentReference && (
                                                <>
                                                    {' '}
                                                    ·{' '}
                                                    <bdi>
                                                        {paymentReference}
                                                    </bdi>
                                                </>
                                            )}
                                        </p>
                                        {amount !== null &&
                                            amount > zeroPaisa && (
                                                <div
                                                    className="rounded-xl bg-muted p-3 text-sm sm:col-span-2"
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
                                                                    {monthLabel(
                                                                        row.period,
                                                                    )}
                                                                </span>
                                                                <span className="tabular-nums">
                                                                    {row.advance >
                                                                        zeroPaisa &&
                                                                        `${copy.preview_advance} ${money(row.advance)} `}
                                                                    {row.cash >
                                                                        zeroPaisa &&
                                                                        `${copy.preview_cash} ${money(row.cash)}`}
                                                                </span>
                                                            </li>
                                                        ))}
                                                        {fromCash >
                                                            zeroPaisa && (
                                                            <li className="flex justify-between gap-2 font-medium">
                                                                <span>
                                                                    {
                                                                        copy.preview_new_advance
                                                                    }
                                                                </span>
                                                                <span className="tabular-nums">
                                                                    {money(
                                                                        fromCash,
                                                                    )}
                                                                </span>
                                                            </li>
                                                        )}
                                                    </ul>
                                                </div>
                                            )}
                                        <label className="flex min-h-12 items-center gap-3 rounded-xl border p-3 sm:col-span-2">
                                            <input
                                                type="checkbox"
                                                className="size-5 shrink-0 accent-primary"
                                                checked={confirmed}
                                                onChange={(event) =>
                                                    setConfirmed(
                                                        event.target.checked,
                                                    )
                                                }
                                            />
                                            {copy.confirm_check}
                                        </label>

                                        <Button
                                            className="min-h-12 sm:col-span-2"
                                            disabled={
                                                processing ||
                                                !confirmed ||
                                                amount === null ||
                                                amount === zeroPaisa
                                            }
                                        >
                                            {copy.confirm}
                                            {amount !== null &&
                                                amount > zeroPaisa &&
                                                ` · ${money(amount)}`}
                                        </Button>
                                        <p className="text-sm text-muted-foreground sm:col-span-2">
                                            {copy.retry_hint}
                                        </p>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="sm:col-span-2"
                                            disabled={processing}
                                            onClick={() => {
                                                setConfirmed(false);
                                                setReviewing(false);
                                            }}
                                        >
                                            {copy.edit_payment}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    )}
                </div>
                <section className="min-w-0 space-y-3 xl:col-start-1 xl:row-start-1">
                    <h2 className="text-lg font-semibold">{copy.dues}</h2>
                    <DataTable
                        label={copy.dues}
                        page={{
                            data: dues,
                            prev_page_url: null,
                            next_page_url: null,
                        }}
                        rowKey={(due) => due.id}
                        empty={copy.no_dues}
                        columns={[
                            {
                                title: copy.period,
                                cell: (due) => (
                                    <span className="font-medium">
                                        {monthLabel(due.period)}
                                    </span>
                                ),
                            },
                            {
                                title: copy.due_on,
                                cell: (due) => (
                                    <time dateTime={due.dueOn}>
                                        {formatDate(due.dueOn)}
                                    </time>
                                ),
                            },
                            {
                                title: copy.installment,
                                cell: (due) => (
                                    <span className="tabular-nums">
                                        {money(due.amount)}
                                    </span>
                                ),
                            },
                            {
                                title: copy.paid,
                                cell: (due) => (
                                    <span className="tabular-nums">
                                        {money(due.paid)}
                                    </span>
                                ),
                            },
                            {
                                title: copy.remaining,
                                cell: (due) => (
                                    <span className="font-semibold tabular-nums">
                                        {money(
                                            BigInt(due.amount) -
                                                BigInt(due.paid),
                                        )}
                                    </span>
                                ),
                            },
                            {
                                title: ui.table_status,
                                cell: (due) => (
                                    <WorkspaceStatus
                                        label={copy.status[due.status]}
                                        status={due.status}
                                    />
                                ),
                            },
                        ]}
                    />
                </section>
            </div>
            <section className="min-w-0 space-y-3">
                <h2 className="text-lg font-semibold">{copy.receipts}</h2>
                {receipts.some((receipt) => receipt.reverseUrl !== null) && (
                    <p className="text-sm text-muted-foreground">
                        {copy.receipt_correction}
                    </p>
                )}
                <DataTable
                    label={copy.receipts}
                    page={{
                        data: receipts,
                        prev_page_url: null,
                        next_page_url: null,
                    }}
                    rowKey={(receipt) => receipt.id}
                    empty={copy.no_receipts}
                    columns={[
                        {
                            title: copy.receipt_number,
                            cell: (receipt) => (
                                <bdi className="font-medium">
                                    {receipt.number}
                                </bdi>
                            ),
                        },
                        {
                            title: ui.receipt_date,
                            cell: (receipt) => (
                                <time dateTime={receipt.date}>
                                    {formatDate(receipt.date)}
                                </time>
                            ),
                        },
                        {
                            title: copy.amount,
                            cell: (receipt) => (
                                <span className="tabular-nums">
                                    {money(receipt.amount)}
                                </span>
                            ),
                        },
                        {
                            title: ui.table_status,
                            cell: (receipt) => (
                                <WorkspaceStatus
                                    label={
                                        receipt.reversed
                                            ? copy.reversed
                                            : copy.issued
                                    }
                                    status={
                                        receipt.reversed ? 'reversed' : 'active'
                                    }
                                />
                            ),
                        },
                        {
                            title: ui.table_actions,
                            cell: (receipt) => (
                                <ReceiptActions
                                    viewUrl={receipt.viewUrl}
                                    reverseUrl={receipt.reverseUrl}
                                    printUrl={receipt.printUrl}
                                    printLabel={copy.print}
                                />
                            ),
                        },
                    ]}
                />
            </section>
        </WorkspacePage>
    );
}
