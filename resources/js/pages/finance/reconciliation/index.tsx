import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { CircleCheck, CircleX, Clock } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa } from '@/lib/money';
import { store } from '@/routes/bank-reconciliation';

type Props = {
    copy: Record<string, string>;
    canSubmit: boolean;
    today: string;
    accounts: { id: number; name: string }[];
    statements: {
        id: number;
        account: string;
        date: string;
        reference: string;
        closing: string;
        approved: boolean | null;
        url: string;
    }[];
};

export default function ReconciliationIndex({
    copy,
    canSubmit,
    today,
    accounts,
    statements,
}: Props) {
    const { appLocale } = usePage().props;

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="text-muted-foreground">{copy.intro}</p>
            {canSubmit && (
                <Form
                    {...store.form()}
                    className="grid gap-3 rounded-2xl border bg-card p-4 sm:grid-cols-2"
                >
                    {({ errors, processing }) => (
                        <>
                            <label className="grid gap-1">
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
                                {copy.closing}
                                <Input
                                    name="closing"
                                    inputMode="decimal"
                                    required
                                    className="min-h-12"
                                />
                                <InputError message={errors.closing} />
                            </label>
                            <label className="grid gap-1">
                                {copy.reference}
                                <Input
                                    name="reference"
                                    required
                                    maxLength={255}
                                    className="min-h-12"
                                />
                            </label>
                            <label className="grid gap-1 sm:col-span-2">
                                {copy.lines}
                                <textarea
                                    name="lines"
                                    required
                                    rows={6}
                                    aria-describedby="lines-help"
                                    className="rounded-xl border bg-background p-3 font-mono text-sm"
                                />
                                <span
                                    id="lines-help"
                                    className="text-sm text-muted-foreground"
                                >
                                    {copy.lines_help}
                                </span>
                                <InputError message={errors.lines} />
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
            <h2 className="font-semibold">{copy.statements}</h2>
            {statements.length === 0 && <p>{copy.empty}</p>}
            <ul className="divide-y rounded-2xl border bg-card">
                {statements.map((statement, rowIndex) => {
                    const [label, Icon] =
                        statement.approved === null
                            ? [copy.pending, Clock]
                            : statement.approved
                              ? [copy.approved, CircleCheck]
                              : [copy.rejected, CircleX];

                    return (
                        <li
                            key={statement.id}
                            className="flex flex-wrap items-center justify-between gap-2 p-3"
                        >
                            <RowSerial number={rowIndex + 1} />
                            <span>
                                {statement.account} · {statement.date} ·{' '}
                                <bdi>{statement.reference}</bdi> ·{' '}
                                {formatPaisa(
                                    statement.closing.replace('-', ''),
                                    appLocale,
                                )}
                            </span>
                            <span className="flex items-center gap-2">
                                <span className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm">
                                    <Icon className="size-4" aria-hidden />
                                    {label}
                                </span>
                                <Link
                                    href={statement.url}
                                    className="inline-flex min-h-12 items-center font-medium text-primary underline"
                                >
                                    {copy.open}
                                </Link>
                            </span>
                        </li>
                    );
                })}
            </ul>
        </WorkspacePage>
    );
}
