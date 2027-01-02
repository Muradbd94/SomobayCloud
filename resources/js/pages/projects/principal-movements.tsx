import { formatPaisa } from '@/lib/money';
import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { post, store } from '@/routes/investment-principal';

type Kind = 'recovery' | 'impairment';
type Props = {
    copy: Record<string, string>;
    canSubmit: boolean;
    disbursements: { id: number; name: string; reference: string }[];
    accounts: { id: number; name: string; type: 'asset' | 'expense' }[];
    records: {
        data: {
            id: number;
            disbursement: number;
            project: string;
            account: string;
            kind: Kind;
            date: string;
            amount: string;
            evidence: string;
            paymentReference: string;
            journalId: number | null;
            canPost: boolean;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

const selectClass = 'min-h-12 rounded-xl border bg-background px-3';

export default function PrincipalMovements({
    copy,
    canSubmit,
    disbursements,
    accounts,
    records,
}: Props) {
    const { appLocale } = usePage().props;
    const money = (value: string | number) =>
        formatPaisa(String(value), appLocale);

    const [kind, setKind] = useState<Kind>('recovery');
    const eligible = accounts.filter(
        ({ type }) => type === (kind === 'recovery' ? 'asset' : 'expense'),
    );

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            {canSubmit &&
                (disbursements.length > 0 && accounts.length > 0 ? (
                    <Form
                        {...store.form()}
                        resetOnSuccess={['amount', 'evidence']}
                        className="grid items-start gap-x-4 gap-y-3 rounded-2xl border bg-card p-4 @lg:grid-cols-2 @4xl:grid-cols-3"
                    >
                        {({ errors, processing }) => (
                            <>
                                <label className="grid min-w-0 content-start gap-1">
                                    {copy.disbursement}
                                    <select
                                        name="disbursement"
                                        required
                                        defaultValue=""
                                        className={selectClass}
                                    >
                                        <option value="" disabled>
                                            {copy.disbursement}
                                        </option>
                                        {disbursements.map(
                                            ({ id, name, reference }) => (
                                                <option key={id} value={id}>
                                                    {name} · {reference}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                    <InputError message={errors.disbursement} />
                                </label>
                                <label className="grid min-w-0 content-start gap-1">
                                    {copy.kind}
                                    <select
                                        name="kind"
                                        value={kind}
                                        onChange={(event) =>
                                            setKind(
                                                event.target.value ===
                                                    'impairment'
                                                    ? 'impairment'
                                                    : 'recovery',
                                            )
                                        }
                                        className={selectClass}
                                    >
                                        <option value="recovery">
                                            {copy.recovery}
                                        </option>
                                        <option value="impairment">
                                            {copy.impairment}
                                        </option>
                                    </select>
                                </label>
                                <label className="grid min-w-0 content-start gap-1">
                                    {copy.account}
                                    <select
                                        key={kind}
                                        name="account"
                                        required
                                        defaultValue=""
                                        className={selectClass}
                                    >
                                        <option value="" disabled>
                                            {copy.account}
                                        </option>
                                        {eligible.map(({ id, name }) => (
                                            <option key={id} value={id}>
                                                {name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.account} />
                                </label>
                                {(['date', 'amount', 'evidence'] as const).map(
                                    (field) => (
                                        <label
                                            key={field}
                                            className="grid min-w-0 content-start gap-1"
                                        >
                                            {copy[field]}
                                            <Input
                                                name={
                                                    field === 'amount'
                                                        ? `taka[${field}]`
                                                        : field
                                                }
                                                type={
                                                    field === 'date'
                                                        ? 'date'
                                                        : 'text'
                                                }
                                                inputMode={
                                                    field === 'amount'
                                                        ? 'decimal'
                                                        : undefined
                                                }
                                                maxLength={
                                                    field === 'evidence'
                                                        ? 255
                                                        : undefined
                                                }
                                                required
                                            />
                                            <InputError
                                                message={errors[field]}
                                            />
                                        </label>
                                    ),
                                )}
                                <div className="col-span-full">
                                    <InputError message={errors.principal} />
                                    <Button
                                        className="col-span-full justify-self-start"
                                        disabled={
                                            processing || eligible.length === 0
                                        }
                                    >
                                        {copy.submit}
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                ) : (
                    <p className="rounded-2xl border bg-card p-4">
                        {copy.unavailable}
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
                        <bdi>{record.project}</bdi> · {copy[record.kind]}
                    </h2>
                    <p>
                        {copy[record.journalId === null ? 'pending' : 'posted']}
                    </p>
                    <dl className="grid gap-2 sm:grid-cols-3">
                        {(
                            [
                                ['disbursement', record.paymentReference],
                                ['account', record.account],
                                ['date', record.date],
                                ['amount', money(record.amount)],
                                ['evidence', record.evidence],
                            ] as const
                        ).map(([field, value]) => (
                            <div key={field}>
                                <dt className="text-sm text-muted-foreground">
                                    {copy[field]}
                                </dt>
                                <dd className="break-words">
                                    <bdi>{value}</bdi>
                                </dd>
                            </div>
                        ))}
                    </dl>
                    {record.canPost && (
                        <Form
                            {...post.form({
                                disbursement: record.disbursement,
                                movement: record.id,
                            })}
                            className="grid gap-2"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <label>
                                        {copy.decision}
                                        <Input
                                            name="decision_reference"
                                            required
                                            maxLength={255}
                                        />
                                        <InputError
                                            message={errors.decision_reference}
                                        />
                                    </label>
                                    <InputError message={errors.principal} />
                                    <Button
                                        className="w-fit"
                                        disabled={processing}
                                    >
                                        {copy.post}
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
