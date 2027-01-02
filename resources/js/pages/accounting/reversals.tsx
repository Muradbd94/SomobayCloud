import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { CircleCheck, CircleX, Clock } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa } from '@/lib/money';
import { review, store } from '@/routes/journal-reversals';

type Copy = Record<string, string>;
type Line = { side: 'debit' | 'credit'; amount: string; account: string };
type ReversalRequest = {
    id: number;
    reference: string;
    originalOn: string;
    date: string;
    reason: string;
    requester: string;
    reviewer: string | null;
    decision: string | null;
    approved: boolean | null;
    lines: Line[];
    canReview: boolean;
    canApprove: boolean;
};
type Props = {
    copy: Copy;
    canRequest: boolean;
    today: string;
    recent: { reference: string; date: string }[];
    requests: {
        data: ReversalRequest[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

const selectClass = 'min-h-12 rounded-xl border bg-background px-3';

export default function JournalReversals({
    copy,
    canRequest,
    today,
    recent,
    requests,
}: Props) {
    const { appLocale, ui } = usePage().props;
    const status = (approved: boolean | null) =>
        approved === null
            ? { label: copy.pending, Icon: Clock }
            : approved
              ? { label: copy.approved, Icon: CircleCheck }
              : { label: copy.rejected, Icon: CircleX };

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
                                {copy.reference}
                                <Input
                                    name="reference"
                                    list="reversible-entries"
                                    required
                                    maxLength={100}
                                    autoComplete="off"
                                    className="min-h-12"
                                />
                                <datalist id="reversible-entries">
                                    {recent.map((entry) => (
                                        <option
                                            key={entry.reference}
                                            value={entry.reference}
                                        >
                                            {entry.date}
                                        </option>
                                    ))}
                                </datalist>
                                <InputError message={errors.reference} />
                            </label>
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
                                <InputError message={errors.date} />
                            </label>
                            <label className="grid gap-1 sm:col-span-2">
                                {copy.reason}
                                <Input
                                    name="reason"
                                    required
                                    maxLength={255}
                                    className="min-h-12"
                                />
                                <InputError message={errors.reason} />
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
            {requests.data.length === 0 && <p>{copy.empty}</p>}
            {requests.data.map((request, rowIndex) => {
                const { label, Icon } = status(request.approved);

                return (
                    <section
                        key={request.id}
                        className="space-y-3 rounded-2xl border bg-card p-4"
                    >
                        <RowSerial number={rowIndex + 1} />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-semibold break-all">
                                <bdi>{request.reference}</bdi>
                            </h2>
                            <span className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm">
                                <Icon className="size-4" aria-hidden />
                                {label}
                            </span>
                        </div>
                        <dl className="grid gap-2 sm:grid-cols-3">
                            {(
                                [
                                    ['original_on', request.originalOn],
                                    ['date', request.date],
                                    ['requested_by', request.requester],
                                    ['reason', request.reason],
                                    ['reviewed_by', request.reviewer],
                                    ['decision', request.decision],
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
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="text-start text-muted-foreground">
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
                                    {request.lines.map((line, index) => (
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
                                                    ? formatPaisa(
                                                          line.amount,
                                                          appLocale,
                                                      )
                                                    : ''}
                                            </td>
                                            <td className="py-2 text-end tabular-nums">
                                                {line.side === 'credit'
                                                    ? formatPaisa(
                                                          line.amount,
                                                          appLocale,
                                                      )
                                                    : ''}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        {request.canReview && (
                            <Form
                                {...review.form(request.id)}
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
                                                {request.canApprove && (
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
                {requests.prev_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={requests.prev_page_url}>
                            {copy.previous}
                        </Link>
                    </Button>
                )}
                {requests.next_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={requests.next_page_url}>{copy.next}</Link>
                    </Button>
                )}
            </div>
        </WorkspacePage>
    );
}
