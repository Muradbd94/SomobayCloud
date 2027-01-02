import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, usePage } from '@inertiajs/react';
import { CircleCheck, CircleX, Clock } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa } from '@/lib/money';
import { review, store } from '@/routes/year-end';

type Props = {
    copy: Record<string, string>;
    canRequest: boolean;
    canApprove: boolean;
    years: { start: string; end: string; net: string }[];
    accounts: { id: number; name: string }[];
    closings: {
        id: number;
        start: string;
        end: string;
        reason: string;
        requester: string;
        reviewer: string | null;
        decision: string | null;
        approved: boolean | null;
        canReview: boolean;
    }[];
};

const selectClass = 'min-h-12 rounded-xl border bg-background px-3';

export default function YearEnd({
    copy,
    canRequest,
    canApprove,
    years,
    accounts,
    closings,
}: Props) {
    const { appLocale } = usePage().props;
    const result = (net: string) =>
        net.startsWith('-')
            ? `${copy.loss} ${formatPaisa(net.slice(1), appLocale)}`
            : `${copy.profit} ${formatPaisa(net, appLocale)}`;

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="text-muted-foreground">{copy.intro}</p>
            {canRequest && (
                <Form
                    {...store.form()}
                    resetOnSuccess={['reason']}
                    className="grid items-start gap-x-4 gap-y-3 rounded-2xl border bg-card p-4 @lg:grid-cols-2 @4xl:grid-cols-3"
                >
                    {({ errors, processing }) => (
                        <>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.year}
                                <select
                                    name="year_end"
                                    required
                                    defaultValue=""
                                    className={selectClass}
                                >
                                    <option value="" disabled>
                                        {copy.year}
                                    </option>
                                    {years.map((year) => (
                                        <option key={year.end} value={year.end}>
                                            {year.start} – {year.end} ·{' '}
                                            {result(year.net)}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.year_end} />
                            </label>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.account}
                                <select
                                    name="account"
                                    required
                                    defaultValue=""
                                    className={selectClass}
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
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.reason}
                                <Input
                                    name="reason"
                                    required
                                    maxLength={255}
                                    className="min-h-12"
                                />
                            </label>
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
            {closings.length === 0 && <p>{copy.empty}</p>}
            {closings.map((closing, rowIndex) => {
                const [label, Icon] =
                    closing.approved === null
                        ? [copy.pending, Clock]
                        : closing.approved
                          ? [copy.approved, CircleCheck]
                          : [copy.rejected, CircleX];

                return (
                    <section
                        key={closing.id}
                        className="space-y-2 rounded-2xl border bg-card p-4"
                    >
                        <RowSerial number={rowIndex + 1} />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-semibold">
                                {closing.start} – {closing.end}
                            </h2>
                            <span className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm">
                                <Icon className="size-4" aria-hidden />
                                {label}
                            </span>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            <bdi>{closing.reason}</bdi> · {copy.requested_by}:{' '}
                            <bdi>{closing.requester}</bdi>
                            {closing.reviewer !== null && (
                                <>
                                    {' · '}
                                    {copy.reviewed_by}:{' '}
                                    <bdi>{closing.reviewer}</bdi>
                                    {closing.decision !== null &&
                                        ` · ${closing.decision}`}
                                </>
                            )}
                        </p>
                        {closing.canReview && (
                            <Form
                                {...review.form(closing.id)}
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
        </WorkspacePage>
    );
}
