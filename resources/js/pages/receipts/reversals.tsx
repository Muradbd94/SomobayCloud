import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { CircleCheck, CircleX, Clock } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa } from '@/lib/money';
import { review, store } from '@/routes/receipt-reversals';

type Category = 'admission' | 'contribution';
type Copy = Record<string, string> & { categories: Record<Category, string> };
type Reversal = {
    id: number;
    receipt: string;
    member: string;
    amount: string;
    category: Category;
    receiptOn: string;
    date: string;
    reason: string;
    requester: string;
    reviewer: string | null;
    decision: string | null;
    approved: boolean | null;
    canReview: boolean;
};
type Props = {
    copy: Copy;
    canRequest: boolean;
    canApprove: boolean;
    today: string;
    prefill: string;
    requests: {
        data: Reversal[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

const selectClass = 'min-h-12 rounded-xl border bg-background px-3';

export default function ReceiptReversals({
    copy,
    canRequest,
    canApprove,
    today,
    prefill,
    requests,
}: Props) {
    const { appLocale } = usePage().props;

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
                                {copy.receipt}
                                <Input
                                    name="receipt"
                                    required
                                    maxLength={32}
                                    defaultValue={prefill}
                                    autoComplete="off"
                                    className="min-h-12"
                                />
                                <InputError message={errors.receipt} />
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
                const [label, Icon] =
                    request.approved === null
                        ? [copy.pending, Clock]
                        : request.approved
                          ? [copy.approved, CircleCheck]
                          : [copy.rejected, CircleX];

                return (
                    <section
                        key={request.id}
                        className="space-y-3 rounded-2xl border bg-card p-4"
                    >
                        <RowSerial number={rowIndex + 1} />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-semibold">
                                <bdi>{request.receipt}</bdi> ·{' '}
                                {copy.categories[request.category]}
                            </h2>
                            <span className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm">
                                <Icon className="size-4" aria-hidden />
                                {label}
                            </span>
                        </div>
                        <dl className="grid gap-2 sm:grid-cols-3">
                            {(
                                [
                                    ['member', request.member],
                                    [
                                        'amount',
                                        formatPaisa(request.amount, appLocale),
                                    ],
                                    ['receipt_on', request.receiptOn],
                                    ['date', request.date],
                                    ['reason', request.reason],
                                    ['requested_by', request.requester],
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
                                            <dd className="break-words tabular-nums">
                                                <bdi>{value}</bdi>
                                            </dd>
                                        </div>
                                    ),
                            )}
                        </dl>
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
