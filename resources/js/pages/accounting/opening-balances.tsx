import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { CircleCheck, CircleX, Clock, Plus, Trash2, Undo2 } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa, parseTaka, zeroPaisa } from '@/lib/money';
import { review, store } from '@/routes/opening-balances';

type Status = 'pending' | 'posted' | 'reversed' | 'rejected';
type Copy = Record<string, string> & { status: Record<Status, string> };
type Batch = {
    id: number;
    date: string;
    evidence: string;
    submitter: string;
    reviewer: string | null;
    decision: string | null;
    status: Status;
    canReview: boolean;
    canApprove: boolean;
    lines: { account: string; side: 'debit' | 'credit'; amount: string }[];
};
type Props = {
    copy: Copy;
    canSubmit: boolean;
    today: string;
    accounts: { id: number; name: string }[];
    batches: {
        data: Batch[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};
type Row = { key: number; debit: string; credit: string };

const selectClass = 'min-h-12 w-full rounded-xl border bg-background px-3';
const statusIcon = {
    pending: Clock,
    posted: CircleCheck,
    reversed: Undo2,
    rejected: CircleX,
};

export default function OpeningBalances({
    copy,
    canSubmit,
    today,
    accounts,
    batches,
}: Props) {
    const { appLocale, ui } = usePage().props;
    const money = (paisa: bigint) => formatPaisa(paisa.toString(), appLocale);
    const [rows, setRows] = useState<Row[]>([
        { key: 0, debit: '', credit: '' },
        { key: 1, debit: '', credit: '' },
    ]);
    const total = (side: 'debit' | 'credit') =>
        rows.reduce(
            (sum, row) => sum + (parseTaka(row[side]) ?? zeroPaisa),
            zeroPaisa,
        );
    const debit = total('debit');
    const credit = total('credit');
    const difference = debit > credit ? debit - credit : credit - debit;
    const update = (key: number, side: 'debit' | 'credit', value: string) =>
        setRows((current) =>
            current.map((row) =>
                row.key === key ? { ...row, [side]: value } : row,
            ),
        );

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="text-muted-foreground">{copy.intro}</p>
            {canSubmit && accounts.length === 0 && <p>{copy.no_accounts}</p>}
            {canSubmit && accounts.length > 0 && (
                <Form
                    {...store.form()}
                    className="space-y-3 rounded-2xl border bg-card p-4"
                    onSuccess={() =>
                        setRows([
                            { key: Date.now(), debit: '', credit: '' },
                            { key: Date.now() + 1, debit: '', credit: '' },
                        ])
                    }
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <label className="grid gap-1">
                                    {copy.date}
                                    <Input
                                        name="date"
                                        type="date"
                                        max={today}
                                        required
                                        className="min-h-12"
                                    />
                                    <InputError message={errors.date} />
                                </label>
                                <label className="grid gap-1">
                                    {copy.evidence}
                                    <Input
                                        name="evidence"
                                        required
                                        maxLength={255}
                                        className="min-h-12"
                                    />
                                    <InputError message={errors.evidence} />
                                </label>
                            </div>
                            {rows.map((row, index) => (
                                <fieldset
                                    key={row.key}
                                    className="grid gap-2 rounded-xl border p-3 sm:grid-cols-[2fr_1fr_1fr_auto] sm:items-end"
                                >
                                    <label className="grid gap-1">
                                        {copy.account}
                                        <select
                                            name={`lines[${index}][account]`}
                                            defaultValue=""
                                            className={selectClass}
                                        >
                                            <option value="">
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
                                    {(['debit', 'credit'] as const).map(
                                        (side) => (
                                            <label
                                                key={side}
                                                className="grid gap-1"
                                            >
                                                {copy[side]}
                                                <Input
                                                    name={`lines[${index}][${side}]`}
                                                    inputMode="decimal"
                                                    autoComplete="off"
                                                    value={row[side]}
                                                    onChange={(event) =>
                                                        update(
                                                            row.key,
                                                            side,
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="min-h-12 text-end tabular-nums"
                                                />
                                            </label>
                                        ),
                                    )}
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="min-h-12"
                                        disabled={rows.length <= 2}
                                        onClick={() =>
                                            setRows((current) =>
                                                current.filter(
                                                    (item) =>
                                                        item.key !== row.key,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2 aria-hidden />
                                        <span className="sm:sr-only">
                                            {copy.remove_line}
                                        </span>
                                    </Button>
                                    <InputError
                                        className="sm:col-span-4"
                                        message={errors[`lines.${index}`]}
                                    />
                                </fieldset>
                            ))}
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-12"
                                onClick={() =>
                                    setRows((current) => [
                                        ...current,
                                        {
                                            key: Date.now(),
                                            debit: '',
                                            credit: '',
                                        },
                                    ])
                                }
                            >
                                <Plus aria-hidden />
                                {copy.add_line}
                            </Button>
                            <dl
                                className="grid gap-2 rounded-xl bg-muted p-3 sm:grid-cols-3"
                                aria-live="polite"
                            >
                                {(
                                    [
                                        ['total_debit', debit],
                                        ['total_credit', credit],
                                        ['difference', difference],
                                    ] as const
                                ).map(([field, value]) => (
                                    <div key={field}>
                                        <dt className="text-sm text-muted-foreground">
                                            {copy[field]}
                                        </dt>
                                        <dd className="font-semibold tabular-nums">
                                            {money(value)}
                                        </dd>
                                    </div>
                                ))}
                                <p className="text-sm sm:col-span-3">
                                    {difference === zeroPaisa &&
                                    debit > zeroPaisa
                                        ? copy.balanced
                                        : copy.unbalanced_hint}
                                </p>
                            </dl>
                            <InputError message={errors.lines} />
                            <Button
                                className="min-h-12"
                                disabled={
                                    processing ||
                                    difference !== zeroPaisa ||
                                    debit === zeroPaisa
                                }
                            >
                                {copy.submit}
                            </Button>
                        </>
                    )}
                </Form>
            )}
            {batches.data.length === 0 && <p>{copy.empty}</p>}
            {batches.data.map((batch, rowIndex) => {
                const Icon = statusIcon[batch.status];

                return (
                    <section
                        key={batch.id}
                        className="space-y-3 rounded-2xl border bg-card p-4"
                    >
                        <RowSerial number={rowIndex + 1} />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-semibold">
                                <bdi>{batch.evidence}</bdi> · {batch.date}
                            </h2>
                            <span className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm">
                                <Icon className="size-4" aria-hidden />
                                {copy.status[batch.status]}
                            </span>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {copy.submitted_by}: <bdi>{batch.submitter}</bdi>
                            {batch.reviewer !== null && (
                                <>
                                    {' · '}
                                    {copy.reviewed_by}:{' '}
                                    <bdi>{batch.reviewer}</bdi>
                                    {batch.decision !== null && (
                                        <>
                                            {' · '}
                                            <bdi>{batch.decision}</bdi>
                                        </>
                                    )}
                                </>
                            )}
                        </p>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="text-muted-foreground">
                                        <th
                                            scope="col"
                                            className="w-12 px-2 text-start font-normal"
                                        >
                                            {ui.table_serial}
                                        </th>
                                        <th className="py-1 text-start font-normal">
                                            {copy.account}
                                        </th>
                                        <th className="py-1 text-end font-normal">
                                            {copy.debit}
                                        </th>
                                        <th className="py-1 text-end font-normal">
                                            {copy.credit}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {batch.lines.map((line, index) => (
                                        <tr
                                            key={line.account}
                                            className="border-t"
                                        >
                                            <td className="px-2 text-muted-foreground tabular-nums">
                                                {index + 1}
                                            </td>
                                            <td className="py-2">
                                                <bdi>{line.account}</bdi>
                                            </td>
                                            <td className="py-2 text-end tabular-nums">
                                                {line.side === 'debit'
                                                    ? money(BigInt(line.amount))
                                                    : ''}
                                            </td>
                                            <td className="py-2 text-end tabular-nums">
                                                {line.side === 'credit'
                                                    ? money(BigInt(line.amount))
                                                    : ''}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        {batch.canReview && (
                            <Form
                                {...review.form(batch.id)}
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
                                                {batch.canApprove && (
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
                {batches.prev_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={batches.prev_page_url}>
                            {copy.previous}
                        </Link>
                    </Button>
                )}
                {batches.next_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={batches.next_page_url}>{copy.next}</Link>
                    </Button>
                )}
            </div>
        </WorkspacePage>
    );
}
