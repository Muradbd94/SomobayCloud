import { Form, Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa } from '@/lib/money';
import { confirm, index, store } from '@/routes/collector-register';

type Method = 'cash' | 'bank' | 'bkash' | 'nagad' | 'other';
type Copy = Record<string, string> & { methods: Record<Method, string> };
type Option = { id: number; name: string };
type Summary = {
    opening: string;
    cash: string;
    cash_count: string;
    noncash: string;
    noncash_count: string;
    reversals: string;
    handed_over: string;
    pending: string;
    closing: string;
};
type Props = {
    copy: Copy;
    filters: { date: string; collector: number; account: number };
    today: string;
    collectors: Option[];
    accounts: Option[];
    summary: Summary | null;
    receipts: {
        number: string;
        member: string;
        amount: string;
        method: Method;
        reversed: boolean;
    }[];
    canHandOver: boolean;
    pending: {
        id: number;
        collector: string;
        amount: string;
        date: string;
        route: string;
        note: string | null;
        canConfirm: boolean;
    }[];
};

const selectClass = 'min-h-12 rounded-xl border bg-background px-3';

export default function CollectorRegister({
    copy,
    filters,
    today,
    collectors,
    accounts,
    summary,
    receipts,
    canHandOver,
    pending,
}: Props) {
    const { appLocale } = usePage().props;
    const money = (paisa: string) => formatPaisa(paisa, appLocale);
    const count = (value: string) =>
        copy.receipt_count.replace(
            ':count',
            new Intl.NumberFormat(
                appLocale === 'bn' ? 'bn-BD' : 'en-BD',
            ).format(Number(value)),
        );
    const [values, setValues] = useState(filters);
    const apply = (next: typeof filters) => {
        setValues(next);
        router.get(
            index({
                query: {
                    date: next.date,
                    account: String(next.account),
                    ...(collectors.length > 0
                        ? { collector: String(next.collector) }
                        : {}),
                },
            }).url,
            {},
            { preserveScroll: true },
        );
    };

    return (
        <div className="mx-auto w-full max-w-3xl space-y-5 p-4 sm:p-7">
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="text-muted-foreground">{copy.intro}</p>
            <div className="grid gap-3 rounded-2xl border bg-card p-4 sm:grid-cols-3">
                <label className="grid gap-1">
                    {copy.date}
                    <Input
                        type="date"
                        max={today}
                        value={values.date}
                        onChange={(event) =>
                            apply({ ...values, date: event.target.value })
                        }
                        className="min-h-12"
                    />
                </label>
                {collectors.length > 0 && (
                    <label className="grid gap-1">
                        {copy.collector}
                        <select
                            className={selectClass}
                            value={values.collector}
                            onChange={(event) =>
                                apply({
                                    ...values,
                                    collector: Number(event.target.value),
                                })
                            }
                        >
                            {collectors.map((option) => (
                                <option key={option.id} value={option.id}>
                                    {option.name}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
                <label className="grid gap-1">
                    {copy.account}
                    <select
                        className={selectClass}
                        value={values.account}
                        onChange={(event) =>
                            apply({
                                ...values,
                                account: Number(event.target.value),
                            })
                        }
                    >
                        {accounts.map((option) => (
                            <option key={option.id} value={option.id}>
                                {option.name}
                            </option>
                        ))}
                    </select>
                </label>
            </div>

            {summary !== null && (
                <dl className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    {(
                        [
                            ['opening', summary.opening, null],
                            ['cash', summary.cash, summary.cash_count],
                            ['noncash', summary.noncash, summary.noncash_count],
                            ['reversals', summary.reversals, null],
                            ['handed_over', summary.handed_over, null],
                            ['pending_amount', summary.pending, null],
                        ] as const
                    ).map(([field, value, receiptsCount]) => (
                        <div key={field} className="rounded-xl bg-muted p-3">
                            <dt className="text-sm text-muted-foreground">
                                {copy[field]}
                            </dt>
                            <dd className="font-semibold tabular-nums">
                                {money(value)}
                            </dd>
                            {receiptsCount !== null && (
                                <dd className="text-sm text-muted-foreground">
                                    {count(receiptsCount)}
                                </dd>
                            )}
                        </div>
                    ))}
                    <div className="col-span-2 rounded-xl border-2 border-primary p-3 sm:col-span-3">
                        <dt className="text-sm">{copy.closing}</dt>
                        <dd className="text-lg font-semibold tabular-nums">
                            {money(summary.closing)}
                        </dd>
                    </div>
                </dl>
            )}

            <section className="space-y-2">
                <h2 className="font-semibold">{copy.receipts}</h2>
                {receipts.length === 0 && (
                    <p className="text-muted-foreground">{copy.no_receipts}</p>
                )}
                <ul className="divide-y rounded-2xl border bg-card">
                    {receipts.map((receipt) => (
                        <li
                            key={receipt.number}
                            className="flex flex-wrap justify-between gap-2 p-3"
                        >
                            <span
                                className={
                                    receipt.reversed ? 'line-through' : ''
                                }
                            >
                                <bdi>{receipt.number}</bdi> ·{' '}
                                <bdi>{receipt.member}</bdi> ·{' '}
                                {copy.methods[receipt.method]}
                            </span>
                            <span className="tabular-nums">
                                {money(receipt.amount)}
                                {receipt.reversed && ` · ${copy.reversed}`}
                            </span>
                        </li>
                    ))}
                </ul>
            </section>

            {canHandOver && summary !== null && (
                <Form
                    {...store.form()}
                    resetOnSuccess={['amount', 'note']}
                    className="grid gap-3 rounded-2xl border bg-card p-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <h2 className="font-semibold">{copy.handover}</h2>
                            <input
                                type="hidden"
                                name="from"
                                value={values.account}
                            />
                            <input
                                type="hidden"
                                name="date"
                                value={values.date}
                            />
                            <label className="grid gap-1">
                                {copy.to}
                                <select
                                    name="to"
                                    required
                                    defaultValue=""
                                    className={selectClass}
                                >
                                    <option value="" disabled>
                                        {copy.to}
                                    </option>
                                    {accounts
                                        .filter(
                                            (option) =>
                                                option.id !== values.account,
                                        )
                                        .map((option) => (
                                            <option
                                                key={option.id}
                                                value={option.id}
                                            >
                                                {option.name}
                                            </option>
                                        ))}
                                </select>
                                <InputError message={errors.to} />
                            </label>
                            <label className="grid gap-1">
                                {copy.amount}
                                <Input
                                    name="amount"
                                    inputMode="decimal"
                                    required
                                    autoComplete="off"
                                    className="min-h-12"
                                />
                                <InputError message={errors.amount} />
                            </label>
                            <label className="grid gap-1">
                                {copy.note}
                                <Input
                                    name="note"
                                    maxLength={255}
                                    className="min-h-12"
                                />
                            </label>
                            <Button
                                className="min-h-12 w-fit"
                                disabled={processing}
                            >
                                {copy.submit}
                            </Button>
                        </>
                    )}
                </Form>
            )}

            {pending.length > 0 && (
                <section className="space-y-2">
                    <h2 className="font-semibold">{copy.pending}</h2>
                    {pending.map((item) => (
                        <div
                            key={item.id}
                            className="space-y-2 rounded-2xl border bg-card p-4"
                        >
                            <p className="font-medium">
                                <bdi>{item.collector}</bdi> ·{' '}
                                {money(item.amount)}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {item.date} · <bdi>{item.route}</bdi>
                                {item.note !== null && (
                                    <>
                                        {' · '}
                                        <bdi>{item.note}</bdi>
                                    </>
                                )}
                            </p>
                            {item.canConfirm && (
                                <Form
                                    {...confirm.form(item.id)}
                                    className="grid gap-2 sm:grid-cols-[auto_1fr_auto] sm:items-end"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <label className="grid gap-1">
                                                {copy.select}
                                                <select
                                                    name="approved"
                                                    required
                                                    defaultValue=""
                                                    className={selectClass}
                                                >
                                                    <option value="" disabled>
                                                        {copy.select}
                                                    </option>
                                                    <option value="1">
                                                        {copy.approve}
                                                    </option>
                                                    <option value="0">
                                                        {copy.reject}
                                                    </option>
                                                </select>
                                            </label>
                                            <label className="grid gap-1">
                                                {copy.decision}
                                                <Input
                                                    name="decision"
                                                    required
                                                    maxLength={255}
                                                    className="min-h-12"
                                                />
                                            </label>
                                            <Button
                                                className="min-h-12"
                                                disabled={processing}
                                            >
                                                {copy.record_decision}
                                            </Button>
                                            <InputError
                                                className="sm:col-span-3"
                                                message={
                                                    errors.approved ??
                                                    errors.decision
                                                }
                                            />
                                        </>
                                    )}
                                </Form>
                            )}
                        </div>
                    ))}
                </section>
            )}
        </div>
    );
}
