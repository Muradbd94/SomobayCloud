import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, usePage } from '@inertiajs/react';
import { CircleCheck, CircleX, Clock } from 'lucide-react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa } from '@/lib/money';
import {
    appropriate,
    review,
    reviewAppropriation,
    reviewSettlement,
    settle,
    store,
} from '@/routes/dividends';

type Kind = 'pay' | 'convert';
type Copy = Record<string, string> & { kinds: Record<Kind, string> };
type Account = { id: number; name: string; type: string; cash: boolean };
type Declaration = {
    id: number;
    recordDate: string;
    total: string;
    resolution: string;
    decision: string | null;
    approved: boolean | null;
    members: number;
    unsettled: string;
    canReview: boolean;
    settlements: {
        id: number;
        kind: Kind;
        total: string;
        reason: string;
        approved: boolean | null;
        canReview: boolean;
    }[];
};
type Props = {
    copy: Copy;
    canRequest: boolean;
    canApprove: boolean;
    today: string;
    accounts: Account[];
    declarations: Declaration[];
    canAppropriate: boolean;
    appropriations: {
        id: number;
        date: string;
        amount: string;
        basis: string;
        resolution: string;
        target: string;
        approved: boolean | null;
        canReview: boolean;
    }[];
};

const selectClass = 'min-h-12 rounded-xl border bg-background px-3';

export default function Dividends({
    copy,
    canRequest,
    canApprove,
    today,
    accounts,
    declarations,
    canAppropriate,
    appropriations,
}: Props) {
    const { appLocale } = usePage().props;
    const money = (paisa: string) => formatPaisa(paisa, appLocale);
    const badge = (approved: boolean | null) => {
        const [label, Icon] =
            approved === null
                ? [copy.pending, Clock]
                : approved
                  ? [copy.approved, CircleCheck]
                  : [copy.rejected, CircleX];

        return (
            <span className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm">
                <Icon className="size-4" aria-hidden />
                {label}
            </span>
        );
    };
    const accountSelect = (name: string, filter: (a: Account) => boolean) => (
        <select name={name} required defaultValue="" className={selectClass}>
            <option value="" disabled>
                {copy[name]}
            </option>
            {accounts.filter(filter).map((account) => (
                <option key={account.id} value={account.id}>
                    {account.name}
                </option>
            ))}
        </select>
    );
    const decisionForm = (form: ReturnType<typeof review.form>): ReactNode => (
        <Form
            {...form}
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
                                <option value="1">{copy.approve}</option>
                            )}
                            <option value="0">{copy.reject}</option>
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
                    <Button className="min-h-12" disabled={processing}>
                        {copy.record_decision}
                    </Button>
                    <InputError
                        className="sm:col-span-3"
                        message={errors.approved ?? errors.decision}
                    />
                </>
            )}
        </Form>
    );

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="text-muted-foreground">{copy.intro}</p>
            {canRequest && (
                <Form
                    {...store.form()}
                    resetOnSuccess
                    className="grid gap-3 rounded-2xl border bg-card p-4 sm:grid-cols-2"
                >
                    {({ errors, processing }) => (
                        <>
                            <label className="grid gap-1">
                                {copy.record_date}
                                <Input
                                    name="record_date"
                                    type="date"
                                    max={today}
                                    required
                                    className="min-h-12"
                                />
                            </label>
                            <label className="grid gap-1">
                                {copy.total}
                                <Input
                                    name="total"
                                    inputMode="decimal"
                                    required
                                    autoComplete="off"
                                    className="min-h-12"
                                />
                                <InputError message={errors.total} />
                            </label>
                            <label className="grid gap-1">
                                {copy.retained}
                                {accountSelect(
                                    'retained',
                                    (a) => a.type === 'equity',
                                )}
                            </label>
                            <label className="grid gap-1">
                                {copy.payable}
                                {accountSelect(
                                    'payable',
                                    (a) => a.type === 'liability',
                                )}
                            </label>
                            <label className="grid gap-1 sm:col-span-2">
                                {copy.resolution}
                                <Input
                                    name="resolution"
                                    required
                                    maxLength={255}
                                    className="min-h-12"
                                />
                            </label>
                            <Button
                                className="min-h-12 w-fit"
                                disabled={processing}
                            >
                                {copy.declare}
                            </Button>
                        </>
                    )}
                </Form>
            )}
            <section className="space-y-3">
                <h2 className="text-lg font-semibold">{copy.appropriations}</h2>
                <p className="text-sm text-muted-foreground">
                    {copy.appropriation_help}
                </p>
                {canAppropriate && (
                    <Form
                        {...appropriate.form()}
                        resetOnSuccess
                        className="grid gap-3 rounded-2xl border bg-card p-4 sm:grid-cols-2"
                    >
                        {({ errors, processing }) => (
                            <>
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
                                    {copy.retained}
                                    {accountSelect(
                                        'retained',
                                        (a) => a.type === 'equity',
                                    )}
                                </label>
                                <label className="grid gap-1">
                                    {copy.target}
                                    {accountSelect(
                                        'target',
                                        (a) =>
                                            a.type === 'equity' ||
                                            a.type === 'liability',
                                    )}
                                </label>
                                <label className="grid gap-1">
                                    {copy.basis}
                                    <Input
                                        name="basis"
                                        required
                                        maxLength={255}
                                        className="min-h-12"
                                    />
                                </label>
                                <label className="grid gap-1">
                                    {copy.resolution}
                                    <Input
                                        name="resolution"
                                        required
                                        maxLength={255}
                                        className="min-h-12"
                                    />
                                </label>
                                <Button
                                    className="min-h-12 w-fit"
                                    disabled={processing}
                                >
                                    {copy.appropriate}
                                </Button>
                            </>
                        )}
                    </Form>
                )}
                {appropriations.map((item, rowIndex) => (
                    <div
                        key={item.id}
                        className="space-y-2 rounded-2xl border bg-card p-4"
                    >
                        <RowSerial number={rowIndex + 1} />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <span className="font-semibold">
                                {money(item.amount)} → <bdi>{item.target}</bdi>
                            </span>
                            {badge(item.approved)}
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {item.date} · <bdi>{item.basis}</bdi> ·{' '}
                            <bdi>{item.resolution}</bdi>
                        </p>
                        {item.canReview &&
                            decisionForm(reviewAppropriation.form(item.id))}
                    </div>
                ))}
            </section>
            {declarations.length === 0 && <p>{copy.empty}</p>}
            {declarations.map((declaration, rowIndex) => (
                <section
                    key={declaration.id}
                    className="space-y-3 rounded-2xl border bg-card p-4"
                >
                    <RowSerial number={rowIndex + 1} />
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="font-semibold">
                            {money(declaration.total)} ·{' '}
                            {declaration.recordDate}
                        </h2>
                        {badge(declaration.approved)}
                    </div>
                    <p className="text-sm text-muted-foreground">
                        <bdi>{declaration.resolution}</bdi>
                        {declaration.approved && (
                            <>
                                {' · '}
                                {copy.members}: {declaration.members} ·{' '}
                                {copy.unsettled}: {money(declaration.unsettled)}
                            </>
                        )}
                    </p>
                    {declaration.canReview &&
                        decisionForm(review.form(declaration.id))}
                    {declaration.settlements.map((item) => (
                        <div
                            key={item.id}
                            className="space-y-2 rounded-xl border p-3"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="font-medium">
                                    {copy.kinds[item.kind]}
                                    {item.total !== '0' &&
                                        ` · ${money(item.total)}`}
                                </span>
                                {badge(item.approved)}
                            </div>
                            <p className="text-sm text-muted-foreground">
                                <bdi>{item.reason}</bdi>
                            </p>
                            {item.canReview &&
                                decisionForm(reviewSettlement.form(item.id))}
                        </div>
                    ))}
                    {canRequest &&
                        declaration.approved &&
                        declaration.unsettled !== '0' && (
                            <Form
                                {...settle.form(declaration.id)}
                                className="grid gap-2 rounded-xl border border-dashed p-3"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <p className="font-medium">
                                            {copy.settle}
                                        </p>
                                        <label className="grid gap-1">
                                            {copy.kind}
                                            <select
                                                name="kind"
                                                className={selectClass}
                                            >
                                                <option value="pay">
                                                    {copy.kinds.pay}
                                                </option>
                                                <option value="convert">
                                                    {copy.kinds.convert}
                                                </option>
                                            </select>
                                            <InputError message={errors.kind} />
                                        </label>
                                        <label className="grid gap-1">
                                            {copy.account}
                                            {accountSelect(
                                                'account',
                                                (a) =>
                                                    a.type === 'equity' ||
                                                    (a.type === 'asset' &&
                                                        a.cash),
                                            )}
                                        </label>
                                        <label className="grid gap-1">
                                            {copy.reason}
                                            <Input
                                                name="reason"
                                                required
                                                maxLength={255}
                                                className="min-h-12"
                                            />
                                        </label>
                                        <Button
                                            className="min-h-12 w-fit"
                                            disabled={processing}
                                        >
                                            {copy.submit_settlement}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        )}
                </section>
            ))}
        </WorkspacePage>
    );
}
