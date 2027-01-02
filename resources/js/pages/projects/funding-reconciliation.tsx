import { formatPaisa } from '@/lib/money';
import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { decide, store } from '@/routes/funding-reconciliation';

type RecordRow = {
    id: number;
    accountId: number;
    account: string;
    date: string;
    balance: string;
    reference: string;
    approved: boolean | null;
    decisionReference: string | null;
    canReview: boolean;
};

type Props = {
    copy: Record<string, string>;
    canPropose: boolean;
    accounts: { id: number; code: string; name: string }[];
    records: {
        data: RecordRow[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function FundingReconciliation({
    copy,
    canPropose,
    accounts,
    records,
}: Props) {
    const { appLocale } = usePage().props;
    const money = (value: string | number) =>
        formatPaisa(String(value), appLocale);

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            {canPropose &&
                (accounts.length ? (
                    <Form
                        {...store.form()}
                        resetOnSuccess
                        className="grid items-start gap-x-4 gap-y-3 rounded-2xl border bg-card p-4 @lg:grid-cols-2 @4xl:grid-cols-3"
                    >
                        {({ errors, processing }) => (
                            <>
                                <label className="grid min-w-0 content-start gap-1">
                                    {copy.account}
                                    <select
                                        name="account"
                                        required
                                        defaultValue=""
                                        className="min-h-12 rounded-xl border bg-background px-3"
                                    >
                                        <option value="" disabled>
                                            {copy.account}
                                        </option>
                                        {accounts.map(({ id, code, name }) => (
                                            <option key={id} value={id}>
                                                {code} · {name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.account} />
                                </label>
                                {(
                                    ['date', 'balance', 'reference'] as const
                                ).map((field) => (
                                    <label
                                        key={field}
                                        className="grid min-w-0 content-start gap-1"
                                    >
                                        {copy[field]}
                                        <Input
                                            name={
                                                field === 'balance'
                                                    ? `taka[${field}]`
                                                    : field
                                            }
                                            type={
                                                field === 'date'
                                                    ? 'date'
                                                    : 'text'
                                            }
                                            inputMode={
                                                field === 'balance'
                                                    ? 'decimal'
                                                    : undefined
                                            }
                                            maxLength={
                                                field === 'reference'
                                                    ? 255
                                                    : undefined
                                            }
                                            required
                                        />
                                        <InputError message={errors[field]} />
                                    </label>
                                ))}
                                <Button
                                    className="col-span-full w-fit justify-self-start"
                                    disabled={processing}
                                >
                                    {copy.submit}
                                </Button>
                            </>
                        )}
                    </Form>
                ) : (
                    <p className="rounded-2xl border bg-card p-4 text-muted-foreground">
                        {copy.no_accounts}
                    </p>
                ))}
            {records.data.length === 0 && <p>{copy.empty}</p>}
            {records.data.map((record, rowIndex) => (
                <section
                    key={record.id}
                    className="space-y-3 rounded-2xl border bg-card p-4"
                >
                    <RowSerial number={rowIndex + 1} />
                    <h2 className="font-semibold">
                        <bdi>{record.account}</bdi>
                    </h2>
                    <p>
                        {
                            copy[
                                record.approved === null
                                    ? 'pending'
                                    : record.approved
                                      ? 'approved'
                                      : 'rejected'
                            ]
                        }
                    </p>
                    <dl className="grid gap-2 sm:grid-cols-3">
                        {(
                            [
                                ['date', record.date],
                                ['balance', money(record.balance)],
                                ['reference', record.reference],
                                [
                                    'decision_reference',
                                    record.decisionReference,
                                ],
                            ] as const
                        ).map(
                            ([field, value]) =>
                                value !== null && (
                                    <div key={field}>
                                        <dt className="text-sm text-muted-foreground">
                                            {copy[field]}
                                        </dt>
                                        <dd className="break-words">
                                            <bdi>{value}</bdi>
                                        </dd>
                                    </div>
                                ),
                        )}
                    </dl>
                    {record.canReview && (
                        <Form
                            {...decide.form({
                                account: record.accountId,
                                record: record.id,
                            })}
                            className="grid gap-2"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <label className="grid gap-1">
                                        {copy.decision}
                                        <select
                                            name="approved"
                                            defaultValue=""
                                            required
                                            className="min-h-12 rounded-xl border bg-background px-3"
                                        >
                                            <option value="" disabled>
                                                {copy.decision}
                                            </option>
                                            <option value="1">
                                                {copy.approved}
                                            </option>
                                            <option value="0">
                                                {copy.rejected}
                                            </option>
                                        </select>
                                        <InputError message={errors.approved} />
                                    </label>
                                    <label>
                                        {copy.decision_reference}
                                        <Input
                                            name="decision_reference"
                                            required
                                            maxLength={255}
                                        />
                                        <InputError
                                            message={errors.decision_reference}
                                        />
                                    </label>
                                    <Button
                                        className="w-fit"
                                        disabled={processing}
                                    >
                                        {copy.record_decision}
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </section>
            ))}
            <div className="flex gap-2">
                {records.prev_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={records.prev_page_url}>
                            {copy.previous}
                        </Link>
                    </Button>
                )}
                {records.next_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={records.next_page_url}>{copy.next}</Link>
                    </Button>
                )}
            </div>
        </WorkspacePage>
    );
}
