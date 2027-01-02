import { formatPaisa } from '@/lib/money';
import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { review, store } from '@/routes/investment-funding-controls';

type Option = { id: number; name: string };
type Props = {
    copy: Record<string, string>;
    canSubmit: boolean;
    accounts: Option[];
    projects: Option[];
    records: {
        data: {
            id: number;
            name: string;
            kind: 'cash' | 'project';
            date: string;
            restricted: string;
            committed: string;
            evidence: string;
            decision: string | null;
            approved: boolean | null;
            canReview: boolean;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

const selectClass = 'min-h-12 rounded-xl border bg-background px-3';

export default function FundingControls({
    copy,
    canSubmit,
    accounts,
    projects,
    records,
}: Props) {
    const { appLocale } = usePage().props;
    const money = (value: string | number) =>
        formatPaisa(String(value), appLocale);

    const [kind, setKind] = useState<'cash' | 'project'>('cash');
    const options = kind === 'cash' ? accounts : projects;

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            {canSubmit && (
                <Form
                    {...store.form()}
                    resetOnSuccess={['restricted', 'committed', 'evidence']}
                    className="grid items-start gap-x-4 gap-y-3 rounded-2xl border bg-card p-4 @lg:grid-cols-2 @4xl:grid-cols-3"
                >
                    {({ errors, processing }) => (
                        <>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.kind}
                                <select
                                    name="kind"
                                    className={selectClass}
                                    value={kind}
                                    onChange={(event) =>
                                        setKind(
                                            event.target.value === 'project'
                                                ? 'project'
                                                : 'cash',
                                        )
                                    }
                                >
                                    <option value="cash">{copy.cash}</option>
                                    <option value="project">
                                        {copy.project}
                                    </option>
                                </select>
                            </label>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.scope}
                                <select
                                    name="scope"
                                    key={kind}
                                    required
                                    defaultValue=""
                                    className={selectClass}
                                >
                                    <option value="" disabled>
                                        {copy.scope}
                                    </option>
                                    {options.map(({ id, name }) => (
                                        <option key={id} value={id}>
                                            {name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.scope} />
                            </label>
                            {(
                                [
                                    'date',
                                    ...(kind === 'cash'
                                        ? (['restricted'] as const)
                                        : []),
                                    'committed',
                                    'evidence',
                                ] as const
                            ).map((field) => (
                                <label
                                    key={field}
                                    className="grid min-w-0 content-start gap-1"
                                >
                                    {field === 'committed' && kind === 'project'
                                        ? copy.budget_committed
                                        : copy[field]}
                                    <Input
                                        name={
                                            field === 'restricted' ||
                                            field === 'committed'
                                                ? `taka[${field}]`
                                                : field
                                        }
                                        type={
                                            field === 'date' ? 'date' : 'text'
                                        }
                                        inputMode={
                                            field === 'restricted' ||
                                            field === 'committed'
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
                                    <InputError message={errors[field]} />
                                </label>
                            ))}
                            <Button
                                className="col-span-full w-fit justify-self-start"
                                disabled={processing || options.length === 0}
                            >
                                {copy.submit}
                            </Button>
                        </>
                    )}
                </Form>
            )}
            {records.data.length === 0 && <p>{copy.empty}</p>}
            {records.data.map((record, rowIndex) => (
                <section
                    key={record.id}
                    className="space-y-3 rounded-2xl border bg-card p-4"
                >
                    <RowSerial number={rowIndex + 1} />
                    <h2 className="font-semibold">
                        <bdi>{record.name}</bdi> · {copy[record.kind]}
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
                                [
                                    'restricted',
                                    record.kind === 'cash'
                                        ? money(record.restricted)
                                        : null,
                                ],
                                [
                                    record.kind === 'cash'
                                        ? 'committed'
                                        : 'budget_committed',
                                    money(record.committed),
                                ],
                                ['evidence', record.evidence],
                                ['decision', record.decision],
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
                            {...review.form(record.id)}
                            className="grid gap-2"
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
                                                {copy.approved}
                                            </option>
                                            <option value="0">
                                                {copy.rejected}
                                            </option>
                                        </select>
                                        <InputError message={errors.approved} />
                                    </label>
                                    <label>
                                        {copy.decision}
                                        <Input
                                            name="reference"
                                            required
                                            maxLength={255}
                                        />
                                        <InputError
                                            message={errors.reference}
                                        />
                                    </label>
                                    <Button
                                        className="w-fit"
                                        disabled={processing}
                                    >
                                        {copy.review}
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
