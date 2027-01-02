import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { CircleCheck, CircleX, Clock, Undo2 } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa } from '@/lib/money';
import { review, store } from '@/routes/finance-vouchers';

type Kind = 'payment' | 'receipt' | 'contra';
type Status = 'pending' | 'posted' | 'rejected' | 'reversed';
type Copy = Record<string, string> & {
    kinds: Record<Kind, string>;
    short: Record<Kind, string>;
    counter: Record<Kind, string>;
    cash: Record<Kind, string>;
    status: Record<Status, string>;
};
type Account = { id: number; name: string; type: string; cash: boolean };
type Voucher = {
    id: number;
    number: string | null;
    kind: Kind;
    date: string;
    amount: string;
    counter: string;
    cash: string;
    party: string | null;
    description: string;
    document: string | null;
    submitter: string;
    reviewer: string | null;
    decision: string | null;
    status: Status;
    canReview: boolean;
};
type Props = {
    copy: Copy;
    canSubmit: boolean;
    canApprove: boolean;
    today: string;
    accounts: Account[];
    projects: { id: number; name: string }[];
    vouchers: {
        data: Voucher[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

const selectClass = 'min-h-12 rounded-xl border bg-background px-3';
const statusIcon = {
    pending: Clock,
    posted: CircleCheck,
    rejected: CircleX,
    reversed: Undo2,
};
const counterTypes: Record<Kind, (account: Account) => boolean> = {
    payment: (account) =>
        ['expense', 'liability'].includes(account.type) ||
        (account.type === 'asset' && !account.cash),
    receipt: (account) =>
        ['income', 'liability'].includes(account.type) ||
        (account.type === 'asset' && !account.cash),
    contra: (account) => account.cash,
};

export default function FinanceVouchers({
    copy,
    canSubmit,
    canApprove,
    today,
    accounts,
    projects,
    vouchers,
}: Props) {
    const { appLocale } = usePage().props;
    const [kind, setKind] = useState<Kind>('payment');
    const cashAccounts = accounts.filter((account) => account.cash);

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="text-muted-foreground">{copy.intro}</p>
            {canSubmit && (
                <Form
                    {...store.form()}
                    resetOnSuccess={[
                        'amount',
                        'description',
                        'party',
                        'document',
                    ]}
                    className="grid items-start gap-x-4 gap-y-3 rounded-2xl border bg-card p-4 @lg:grid-cols-2 @4xl:grid-cols-3"
                >
                    {({ errors, processing }) => (
                        <>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.kind}
                                <select
                                    name="kind"
                                    value={kind}
                                    onChange={(event) =>
                                        setKind(event.target.value as Kind)
                                    }
                                    className={selectClass}
                                >
                                    {(
                                        [
                                            'payment',
                                            'receipt',
                                            'contra',
                                        ] as const
                                    ).map((item) => (
                                        <option key={item} value={item}>
                                            {copy.kinds[item]}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.counter[kind]}
                                <select
                                    name="counter"
                                    key={`counter-${kind}`}
                                    required
                                    defaultValue=""
                                    className={selectClass}
                                >
                                    <option value="" disabled>
                                        {copy.counter[kind]}
                                    </option>
                                    {accounts
                                        .filter(counterTypes[kind])
                                        .map((account) => (
                                            <option
                                                key={account.id}
                                                value={account.id}
                                            >
                                                {account.name}
                                            </option>
                                        ))}
                                </select>
                                <InputError message={errors.counter} />
                            </label>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.cash[kind]}
                                <select
                                    name="cash"
                                    key={`cash-${kind}`}
                                    required
                                    defaultValue=""
                                    className={selectClass}
                                >
                                    <option value="" disabled>
                                        {copy.cash[kind]}
                                    </option>
                                    {cashAccounts.map((account) => (
                                        <option
                                            key={account.id}
                                            value={account.id}
                                        >
                                            {account.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.cash} />
                            </label>
                            <label className="grid min-w-0 content-start gap-1">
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
                            <label className="grid min-w-0 content-start gap-1">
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
                            <label className="col-span-full grid min-w-0 content-start gap-1">
                                {copy.description}
                                <Input
                                    name="description"
                                    required
                                    maxLength={255}
                                    className="min-h-12"
                                />
                                <InputError message={errors.description} />
                            </label>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.party}
                                <Input
                                    name="party"
                                    maxLength={255}
                                    className="min-h-12"
                                />
                            </label>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.document}
                                <Input
                                    name="document"
                                    maxLength={255}
                                    className="min-h-12"
                                />
                            </label>
                            {kind !== 'contra' && projects.length > 0 && (
                                <label className="grid min-w-0 content-start gap-1">
                                    {copy.project}
                                    <select
                                        name="project"
                                        defaultValue=""
                                        className={selectClass}
                                    >
                                        <option value="">
                                            {copy.no_project}
                                        </option>
                                        {projects.map((project) => (
                                            <option
                                                key={project.id}
                                                value={project.id}
                                            >
                                                {project.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            )}
                            <Button
                                className="col-span-full min-h-12 w-fit justify-self-start"
                                disabled={processing}
                            >
                                {copy.submit}
                            </Button>
                        </>
                    )}
                </Form>
            )}
            {vouchers.data.length === 0 && <p>{copy.empty}</p>}
            {vouchers.data.map((voucher, rowIndex) => {
                const Icon = statusIcon[voucher.status];

                return (
                    <section
                        key={voucher.id}
                        className="space-y-2 rounded-2xl border bg-card p-4"
                    >
                        <RowSerial number={rowIndex + 1} />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-semibold">
                                {copy.short[voucher.kind]} ·{' '}
                                {formatPaisa(voucher.amount, appLocale)}
                                {voucher.number !== null && (
                                    <>
                                        {' · '}
                                        <bdi>{voucher.number}</bdi>
                                    </>
                                )}
                            </h2>
                            <span className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm">
                                <Icon className="size-4" aria-hidden />
                                {copy.status[voucher.status]}
                            </span>
                        </div>
                        <p>
                            <bdi>{voucher.description}</bdi>
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {voucher.date} · {copy.counter[voucher.kind]}:{' '}
                            <bdi>{voucher.counter}</bdi> ·{' '}
                            {copy.cash[voucher.kind]}: <bdi>{voucher.cash}</bdi>
                            {voucher.party !== null && (
                                <>
                                    {' · '}
                                    <bdi>{voucher.party}</bdi>
                                </>
                            )}
                            {voucher.document !== null && (
                                <>
                                    {' · '}
                                    <bdi>{voucher.document}</bdi>
                                </>
                            )}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {copy.submitted_by}: <bdi>{voucher.submitter}</bdi>
                            {voucher.reviewer !== null && (
                                <>
                                    {' · '}
                                    {copy.reviewed_by}:{' '}
                                    <bdi>{voucher.reviewer}</bdi>
                                    {voucher.decision !== null &&
                                        ` · ${voucher.decision}`}
                                </>
                            )}
                        </p>
                        {voucher.canReview && (
                            <Form
                                {...review.form(voucher.id)}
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
                                                {canApprove && (
                                                    <option value="1">
                                                        {copy.approve}
                                                    </option>
                                                )}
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
                    </section>
                );
            })}
            <div className="flex gap-2">
                {vouchers.prev_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={vouchers.prev_page_url}>
                            {copy.previous}
                        </Link>
                    </Button>
                )}
                {vouchers.next_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={vouchers.next_page_url}>{copy.next}</Link>
                    </Button>
                )}
            </div>
        </WorkspacePage>
    );
}
