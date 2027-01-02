import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link } from '@inertiajs/react';
import {
    CircleAlert,
    CircleCheck,
    CircleX,
    Clock,
    Download,
} from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { index, review, store, template } from '@/routes/member-import';

type Copy = Record<string, string>;
type Props = {
    copy: Copy;
    canSubmit: boolean;
    columns: string[];
    batches: {
        id: number;
        file: string;
        rows: number;
        valid: number;
        created: number;
        approved: boolean | null;
        canReview: boolean;
    }[];
    selected: number | null;
    rows: {
        row: number;
        name: string | null;
        mobile: string | null;
        errors: string[];
        created: boolean;
    }[];
};

export default function MemberImport({
    copy,
    canSubmit,
    columns,
    batches,
    selected,
    rows,
}: Props) {
    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="text-muted-foreground">{copy.intro}</p>
            <p className="text-sm">
                {copy.columns}:{' '}
                <code className="break-all">{columns.join(', ')}</code>
            </p>
            <Button variant="outline" className="min-h-12" asChild>
                <a href={template().url}>
                    <Download aria-hidden />
                    {copy.template}
                </a>
            </Button>
            {canSubmit && (
                <Form
                    {...store.form()}
                    className="flex flex-wrap items-end gap-2 rounded-2xl border bg-card p-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <label className="grid flex-1 gap-1">
                                {copy.file}
                                <Input
                                    name="file"
                                    type="file"
                                    accept=".csv,text/csv"
                                    required
                                    className="min-h-12"
                                />
                                <InputError message={errors.file} />
                            </label>
                            <Button className="min-h-12" disabled={processing}>
                                {copy.upload}
                            </Button>
                        </>
                    )}
                </Form>
            )}
            <h2 className="font-semibold">{copy.batches}</h2>
            {batches.length === 0 && <p>{copy.empty}</p>}
            {batches.map((batch, rowIndex) => {
                const [label, Icon] =
                    batch.approved === null
                        ? [copy.pending, Clock]
                        : batch.approved
                          ? [copy.approved, CircleCheck]
                          : [copy.rejected, CircleX];

                return (
                    <section
                        key={batch.id}
                        className="space-y-2 rounded-2xl border bg-card p-4"
                    >
                        <RowSerial number={rowIndex + 1} />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <span className="font-semibold">
                                <bdi>{batch.file}</bdi>
                            </span>
                            <span className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm">
                                <Icon className="size-4" aria-hidden />
                                {label}
                            </span>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {copy.rows}: {batch.rows} · {copy.valid}:{' '}
                            {batch.valid} · {copy.created}: {batch.created}
                        </p>
                        <Link
                            href={
                                index({ query: { batch: String(batch.id) } })
                                    .url
                            }
                            className="inline-flex min-h-12 items-center font-medium text-primary underline"
                        >
                            {copy.view}
                        </Link>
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
                                                className="min-h-12 rounded-xl border bg-background px-3"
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
                        {selected === batch.id && (
                            <ul className="divide-y rounded-xl border text-sm">
                                {rows.map((row, rowIndex) => (
                                    <li key={row.row} className="space-y-1 p-2">
                                        <RowSerial number={rowIndex + 1} />
                                        <p className="flex flex-wrap items-center gap-2">
                                            {row.errors.length > 0 ? (
                                                <CircleAlert
                                                    className="size-4"
                                                    aria-hidden
                                                />
                                            ) : (
                                                <CircleCheck
                                                    className="size-4"
                                                    aria-hidden
                                                />
                                            )}
                                            {copy.row} {row.row} ·{' '}
                                            <bdi>{row.name ?? '—'}</bdi> ·{' '}
                                            <bdi>{row.mobile ?? '—'}</bdi> ·{' '}
                                            {row.created
                                                ? copy.imported
                                                : row.errors.length === 0
                                                  ? copy.ok
                                                  : ''}
                                        </p>
                                        {row.errors.map((error, i) => (
                                            <p
                                                key={i}
                                                className="ps-6 text-destructive"
                                            >
                                                {error}
                                            </p>
                                        ))}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                );
            })}
        </WorkspacePage>
    );
}
