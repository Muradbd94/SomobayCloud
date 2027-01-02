import RowSerial from '@/components/row-serial';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { CircleCheck, CircleX, Clock, Star } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa, zeroPaisa } from '@/lib/money';
import { review, store } from '@/routes/admission-policy';

type Option = { id: number; name: string };
type Policy = {
    id: number;
    date: string;
    fee: string;
    feeAccount: string | null;
    units: number;
    unit: string | null;
    shareAccount: string | null;
    resolution: string;
    submitter: string;
    reviewer: string | null;
    decision: string | null;
    approved: boolean | null;
    canReview: boolean;
};
type Props = {
    copy: Record<string, string>;
    canPropose: boolean;
    incomeAccounts: Option[];
    equityAccounts: Option[];
    current: number | null;
    policies: {
        data: Policy[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

const selectClass = 'min-h-12 rounded-xl border bg-background px-3';

export default function AdmissionPolicy({
    copy,
    canPropose,
    incomeAccounts,
    equityAccounts,
    current,
    policies,
}: Props) {
    const { appLocale } = usePage().props;
    const money = (paisa: string | bigint) =>
        formatPaisa(paisa.toString(), appLocale);
    const accountSelect = (name: string, options: Option[]) => (
        <select name={name} defaultValue="" className={selectClass}>
            <option value="">—</option>
            {options.map((option) => (
                <option key={option.id} value={option.id}>
                    {option.name}
                </option>
            ))}
        </select>
    );

    return (
        <div className="min-w-0 space-y-5">
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="text-muted-foreground">{copy.intro}</p>
            {canPropose && (
                <Form
                    {...store.form()}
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
                                    required
                                    className="min-h-12"
                                />
                                <InputError message={errors.date} />
                            </label>
                            <label className="grid gap-1">
                                {copy.fee}
                                <Input
                                    name="fee"
                                    inputMode="decimal"
                                    required
                                    autoComplete="off"
                                    className="min-h-12"
                                    aria-describedby="fee-hint"
                                />
                                <span
                                    id="fee-hint"
                                    className="text-sm text-muted-foreground"
                                >
                                    {copy.no_fee_hint}
                                </span>
                                <InputError message={errors.fee} />
                            </label>
                            <label className="grid gap-1 sm:col-span-2">
                                {copy.fee_account}
                                {accountSelect('fee_account', incomeAccounts)}
                            </label>
                            <label className="grid gap-1">
                                {copy.units}
                                <Input
                                    name="units"
                                    inputMode="numeric"
                                    required
                                    autoComplete="off"
                                    className="min-h-12"
                                />
                                <InputError message={errors.units} />
                            </label>
                            <label className="grid gap-1">
                                {copy.unit}
                                <Input
                                    name="unit"
                                    inputMode="decimal"
                                    autoComplete="off"
                                    className="min-h-12"
                                />
                                <InputError message={errors.unit} />
                            </label>
                            <label className="grid gap-1 sm:col-span-2">
                                {copy.share_account}
                                {accountSelect('share_account', equityAccounts)}
                            </label>
                            <label className="grid gap-1 sm:col-span-2">
                                {copy.resolution}
                                <Input
                                    name="resolution"
                                    required
                                    maxLength={255}
                                    className="min-h-12"
                                />
                                <InputError message={errors.resolution} />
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
            {policies.data.length === 0 && <p>{copy.empty}</p>}
            {policies.data.map((policy, rowIndex) => {
                const [label, Icon] =
                    policy.approved === null
                        ? [copy.pending, Clock]
                        : policy.approved
                          ? [copy.approved, CircleCheck]
                          : [copy.rejected, CircleX];
                const shares =
                    policy.unit === null
                        ? zeroPaisa
                        : BigInt(policy.unit) * BigInt(policy.units);

                return (
                    <section
                        key={policy.id}
                        className="space-y-3 rounded-2xl border bg-card p-4"
                    >
                        <RowSerial number={rowIndex + 1} />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-semibold">
                                {copy.date}: {policy.date}
                            </h2>
                            <div className="flex flex-wrap gap-2">
                                {policy.id === current && (
                                    <span className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm font-medium">
                                        <Star className="size-4" aria-hidden />
                                        {copy.current}
                                    </span>
                                )}
                                <span className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm">
                                    <Icon className="size-4" aria-hidden />
                                    {label}
                                </span>
                            </div>
                        </div>
                        <dl className="grid gap-2 sm:grid-cols-3">
                            {(
                                [
                                    ['fee', money(policy.fee)],
                                    ['fee_account', policy.feeAccount],
                                    ['units', String(policy.units)],
                                    [
                                        'unit',
                                        policy.unit === null
                                            ? null
                                            : money(policy.unit),
                                    ],
                                    ['share_account', policy.shareAccount],
                                    [
                                        'total_due',
                                        money(BigInt(policy.fee) + shares),
                                    ],
                                    ['resolution', policy.resolution],
                                    ['submitted_by', policy.submitter],
                                    ['reviewed_by', policy.reviewer],
                                    ['decision', policy.decision],
                                ] as const
                            ).map(
                                ([field, value]) =>
                                    value !== null && (
                                        <div key={field}>
                                            <dt className="text-sm text-muted-foreground">
                                                {copy[field]}
                                            </dt>
                                            <dd className="break-words tabular-nums">
                                                <bdi>{value}</bdi>
                                            </dd>
                                        </div>
                                    ),
                            )}
                        </dl>
                        {policy.canReview && (
                            <Form
                                {...review.form(policy.id)}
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
                    </section>
                );
            })}
            <div className="flex gap-2">
                {policies.prev_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={policies.prev_page_url}>
                            {copy.previous}
                        </Link>
                    </Button>
                )}
                {policies.next_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={policies.next_page_url}>{copy.next}</Link>
                    </Button>
                )}
            </div>
        </div>
    );
}
