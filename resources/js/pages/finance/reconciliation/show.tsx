import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { CircleAlert, CircleCheck, MessageSquare } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa } from '@/lib/money';
import { autoMatch, index, match, review } from '@/routes/bank-reconciliation';

type Line = {
    id: number;
    date: string;
    description: string;
    amount: string;
    matched: string | null;
    note: string | null;
    candidates: { id: number; label: string }[];
};
type Props = {
    copy: Record<string, string>;
    statement: {
        id: number;
        date: string;
        reference: string;
        closing: string;
        ledger: string;
        approved: boolean | null;
        open: boolean;
    };
    canSubmit: boolean;
    canReview: boolean;
    lines: Line[];
};

const selectClass = 'min-h-12 rounded-xl border bg-background px-3';

export default function ReconciliationShow({
    copy,
    statement,
    canSubmit,
    canReview,
    lines,
}: Props) {
    const { appLocale } = usePage().props;
    const money = (paisa: string) =>
        paisa.startsWith('-')
            ? `−${formatPaisa(paisa.slice(1), appLocale)}`
            : formatPaisa(paisa, appLocale);
    const difference = (
        BigInt(statement.closing) - BigInt(statement.ledger)
    ).toString();

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="font-medium">
                {statement.date} · <bdi>{statement.reference}</bdi> ·{' '}
                {statement.approved === null
                    ? copy.pending
                    : statement.approved
                      ? copy.approved
                      : copy.rejected}
            </p>
            <dl className="grid grid-cols-3 gap-2">
                {(
                    [
                        ['closing', statement.closing],
                        ['ledger_balance', statement.ledger],
                        ['difference', difference],
                    ] as const
                ).map(([field, value]) => (
                    <div key={field} className="rounded-xl bg-muted p-3">
                        <dt className="text-sm text-muted-foreground">
                            {copy[field]}
                        </dt>
                        <dd className="font-semibold tabular-nums">
                            {money(value)}
                        </dd>
                    </div>
                ))}
            </dl>
            {canSubmit && (
                <Form {...autoMatch.form(statement.id)}>
                    {({ processing, errors }) => (
                        <>
                            <Button
                                variant="outline"
                                className="min-h-12"
                                disabled={processing}
                            >
                                {copy.auto_match}
                            </Button>
                            <InputError message={errors.reconciliation} />
                        </>
                    )}
                </Form>
            )}
            <ul className="space-y-2">
                {lines.map((line, rowIndex) => (
                    <li
                        key={line.id}
                        className="space-y-2 rounded-2xl border bg-card p-3"
                    >
                        <RowSerial number={rowIndex + 1} />
                        <div className="flex flex-wrap justify-between gap-2">
                            <span>
                                {line.date} · <bdi>{line.description}</bdi>
                            </span>
                            <span className="font-semibold tabular-nums">
                                {money(line.amount)}
                            </span>
                        </div>
                        <p className="flex items-center gap-1.5 text-sm">
                            {line.matched !== null ? (
                                <>
                                    <CircleCheck
                                        className="size-4"
                                        aria-hidden
                                    />
                                    {copy.matched}: <bdi>{line.matched}</bdi>
                                </>
                            ) : line.note !== null ? (
                                <>
                                    <MessageSquare
                                        className="size-4"
                                        aria-hidden
                                    />
                                    {copy.explained}: <bdi>{line.note}</bdi>
                                </>
                            ) : (
                                <>
                                    <CircleAlert
                                        className="size-4"
                                        aria-hidden
                                    />
                                    {copy.unmatched}
                                </>
                            )}
                        </p>
                        {canSubmit && line.matched === null && (
                            <div className="grid gap-2 sm:grid-cols-2">
                                {line.candidates.length > 0 ? (
                                    <Form
                                        {...match.form(line.id)}
                                        className="flex flex-wrap items-end gap-2"
                                    >
                                        <select
                                            name="journal_line"
                                            required
                                            defaultValue=""
                                            className={selectClass}
                                        >
                                            <option value="" disabled>
                                                {copy.choose_entry}
                                            </option>
                                            {line.candidates.map(
                                                (candidate) => (
                                                    <option
                                                        key={candidate.id}
                                                        value={candidate.id}
                                                    >
                                                        {candidate.label}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                        <Button className="min-h-12">
                                            {copy.match}
                                        </Button>
                                    </Form>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        {copy.no_candidates}
                                    </p>
                                )}
                                <Form
                                    {...match.form(line.id)}
                                    className="flex flex-wrap items-end gap-2"
                                >
                                    <Input
                                        name="note"
                                        required
                                        maxLength={255}
                                        placeholder={copy.note}
                                        aria-label={copy.note}
                                        className="min-h-12 flex-1"
                                    />
                                    <Button
                                        variant="outline"
                                        className="min-h-12"
                                    >
                                        {copy.explain}
                                    </Button>
                                </Form>
                            </div>
                        )}
                        {canSubmit && line.matched !== null && (
                            <Form {...match.form(line.id)}>
                                <Button variant="outline" className="min-h-12">
                                    {copy.unmatch}
                                </Button>
                            </Form>
                        )}
                    </li>
                ))}
            </ul>
            {canReview && (
                <Form
                    {...review.form(statement.id)}
                    className="grid gap-2 rounded-2xl border bg-card p-4 sm:grid-cols-[auto_1fr_auto] sm:items-end"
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
                                    <option value="1">{copy.approve}</option>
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
                                message={
                                    errors.reconciliation ?? errors.decision
                                }
                            />
                        </>
                    )}
                </Form>
            )}
            <Button variant="outline" className="min-h-12" asChild>
                <Link href={index()}>{copy.back}</Link>
            </Button>
        </WorkspacePage>
    );
}
