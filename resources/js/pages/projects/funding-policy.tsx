import { formatPaisa } from '@/lib/money';
import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { decide, store } from '@/routes/investment-funding-policy';

const fields = ['effective_on', 'reserve_paisa', 'cap_basis_points'] as const;

type Props = {
    copy: Record<string, string>;
    canPropose: boolean;
    policies: {
        data: {
            id: number;
            date: string;
            reserve: string;
            cap: number;
            approved: boolean | null;
            reference: string | null;
            canReview: boolean;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function FundingPolicy({ copy, canPropose, policies }: Props) {
    const { appLocale } = usePage().props;
    const money = (value: string | number) =>
        formatPaisa(String(value), appLocale);

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            {canPropose && (
                <Form
                    {...store.form()}
                    resetOnSuccess
                    className="grid items-start gap-x-4 gap-y-3 rounded-2xl border bg-card p-4 @lg:grid-cols-2 @4xl:grid-cols-3"
                >
                    {({ errors, processing }) => (
                        <>
                            {fields.map((field) => (
                                <label
                                    key={field}
                                    className="grid min-w-0 content-start gap-1 text-sm font-medium"
                                >
                                    {copy[field]}
                                    <Input
                                        name={
                                            field === 'reserve_paisa'
                                                ? `taka[${field}]`
                                                : field
                                        }
                                        type={
                                            field === 'effective_on'
                                                ? 'date'
                                                : 'text'
                                        }
                                        inputMode={
                                            field === 'reserve_paisa'
                                                ? 'decimal'
                                                : field === 'effective_on'
                                                  ? undefined
                                                  : 'numeric'
                                        }
                                        required
                                    />
                                    <InputError message={errors[field]} />
                                </label>
                            ))}
                            <Button
                                disabled={processing}
                                className="col-span-full w-fit justify-self-start"
                            >
                                {copy.propose}
                            </Button>
                        </>
                    )}
                </Form>
            )}
            {policies.data.length === 0 && (
                <p className="rounded-2xl border bg-card p-4 text-muted-foreground">
                    {copy.empty}
                </p>
            )}
            {policies.data.map((policy, rowIndex) => (
                <section
                    key={policy.id}
                    className="space-y-2 rounded-2xl border bg-card p-4"
                >
                    <RowSerial number={rowIndex + 1} />
                    <h2 className="font-semibold">
                        {
                            copy[
                                policy.approved === null
                                    ? 'pending'
                                    : policy.approved
                                      ? 'approved'
                                      : 'rejected'
                            ]
                        }
                    </h2>
                    <dl className="grid gap-2 sm:grid-cols-3">
                        {[
                            [copy.effective_on, policy.date],
                            [copy.reserve_paisa, money(policy.reserve)],
                            [copy.cap_basis_points, policy.cap],
                        ].map(([label, value]) => (
                            <div key={label}>
                                <dt className="text-sm text-muted-foreground">
                                    {label}
                                </dt>
                                <dd>
                                    <bdi>{value}</bdi>
                                </dd>
                            </div>
                        ))}
                    </dl>
                    {policy.reference && (
                        <p className="break-words">{policy.reference}</p>
                    )}
                    {policy.canReview && (
                        <Form
                            {...decide.form(policy.id)}
                            className="grid gap-2"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <label>
                                        {copy.decision}
                                        <select
                                            name="approved"
                                            className="block min-h-12 w-full rounded-xl border bg-background px-3"
                                            defaultValue=""
                                            required
                                        >
                                            <option value="" disabled>
                                                {copy.decision}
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
                                        {copy.reference}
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
                                        disabled={processing}
                                        className="w-fit"
                                    >
                                        {copy.submit}
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </section>
            ))}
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
        </WorkspacePage>
    );
}
