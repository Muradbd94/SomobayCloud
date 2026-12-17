import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { post, store } from '@/routes/investment-disbursements';

const fundingFields = [
    'restricted',
    'committed',
    'budget_committed',
    'concentration_base',
    'exposure',
] as const;
type Option = { id: number; name: string };
type RecordRow = {
    id: number;
    project: string;
    cash: string;
    investment: string;
    date: string;
    amount: string;
    funding: Record<(typeof fundingFields)[number], string>;
    reference: string;
    journalId: number | null;
    paymentReference: string | null;
    canPost: boolean;
};

type Props = {
    copy: Record<string, string>;
    canSubmit: boolean;
    projects: Option[];
    cashAccounts: Option[];
    investmentAccounts: Option[];
    records: {
        data: RecordRow[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function Disbursements({
    copy,
    canSubmit,
    projects,
    cashAccounts,
    investmentAccounts,
    records,
}: Props) {
    const choices = {
        proposal: projects,
        cash: cashAccounts,
        investment: investmentAccounts,
    };

    return (
        <div className="mx-auto w-full max-w-5xl space-y-5 p-4 sm:p-7">
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            {canSubmit &&
                (projects.length &&
                cashAccounts.length &&
                investmentAccounts.length ? (
                    <Form
                        {...store.form()}
                        resetOnSuccess
                        className="grid gap-3 rounded-2xl border bg-card p-4 sm:grid-cols-2"
                    >
                        {({ errors, processing }) => (
                            <>
                                {(
                                    ['proposal', 'cash', 'investment'] as const
                                ).map((field) => (
                                    <label key={field} className="grid gap-1">
                                        {copy[field]}
                                        <select
                                            name={field}
                                            defaultValue=""
                                            required
                                            className="min-h-12 rounded-xl border bg-background px-3"
                                        >
                                            <option value="" disabled>
                                                {copy[field]}
                                            </option>
                                            {choices[field].map(
                                                ({ id, name }) => (
                                                    <option key={id} value={id}>
                                                        {name}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                        <InputError message={errors[field]} />
                                    </label>
                                ))}
                                {(
                                    [
                                        'date',
                                        'amount',
                                        ...fundingFields,
                                        'reference',
                                    ] as const
                                ).map((field) => (
                                    <label key={field} className="grid gap-1">
                                        {copy[field]}
                                        <Input
                                            name={field}
                                            type={
                                                field === 'date'
                                                    ? 'date'
                                                    : 'text'
                                            }
                                            inputMode={
                                                field === 'date' ||
                                                field === 'reference'
                                                    ? undefined
                                                    : 'numeric'
                                            }
                                            maxLength={
                                                field === 'reference'
                                                    ? 255
                                                    : undefined
                                            }
                                            required
                                        />
                                        <InputError message={errors[field]} />
                                    </label>
                                ))}
                                <div className="sm:col-span-2">
                                    <InputError message={errors.funding} />
                                    <Button disabled={processing}>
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
            {records.data.map((record) => (
                <section
                    key={record.id}
                    className="space-y-3 rounded-2xl border bg-card p-4"
                >
                    <h2 className="font-semibold">
                        <bdi>{record.project}</bdi>
                    </h2>
                    <p>
                        {copy[record.journalId === null ? 'pending' : 'posted']}
                    </p>
                    <dl className="grid gap-2 sm:grid-cols-3">
                        {[
                            ['cash', record.cash],
                            ['investment', record.investment],
                            ['date', record.date],
                            ['amount', record.amount],
                            ...fundingFields.map((field) => [
                                field,
                                record.funding[field],
                            ]),
                            ['reference', record.reference],
                            ['payment_reference', record.paymentReference],
                        ].map(
                            ([field, value]) =>
                                field &&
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
                    {record.canPost && (
                        <Form {...post.form(record.id)} className="grid gap-2">
                            {({ errors, processing }) => (
                                <>
                                    {(
                                        [
                                            'decision_reference',
                                            'payment_reference',
                                        ] as const
                                    ).map((field) => (
                                        <label key={field}>
                                            {copy[field]}
                                            <Input
                                                name={field}
                                                required
                                                maxLength={255}
                                            />
                                            <InputError
                                                message={errors[field]}
                                            />
                                        </label>
                                    ))}
                                    <InputError message={errors.funding} />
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
        </div>
    );
}
