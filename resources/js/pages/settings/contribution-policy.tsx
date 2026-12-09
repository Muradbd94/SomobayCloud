import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { approve, store } from '@/routes/contribution-policy';

const fields = [
    { name: 'effective_from', type: 'date' },
    { name: 'monthly_amount_paisa', inputMode: 'numeric', value: '100000' },
    { name: 'due_day', inputMode: 'numeric', value: '10' },
    { name: 'share_basis_points', inputMode: 'numeric' },
    { name: 'share_unit_paisa', inputMode: 'numeric' },
    { name: 'approval_reference' },
] as const;

type Policy = {
    id: number;
    effectiveFrom: string;
    amount: number;
    dueDay: number;
    shareBasisPoints: number | null;
    shareUnit: number | null;
    reference: string | null;
    approved: boolean;
    canApprove: boolean;
};

export default function ContributionPolicy({
    copy,
    versions,
}: {
    copy: Record<string, string>;
    versions: {
        data: Policy[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}) {
    return (
        <>
            <Head title={copy.title} />
            <h1 className="text-xl font-semibold">{copy.title}</h1>
            <Form {...store.form()} resetOnSuccess className="grid gap-3">
                {({ errors, processing }) => (
                    <>
                        {fields.map((field) => (
                            <label className="grid gap-1" key={field.name}>
                                {copy[field.name]}
                                <Input
                                    name={field.name}
                                    className="min-h-12"
                                    type={'type' in field ? field.type : 'text'}
                                    inputMode={
                                        'inputMode' in field
                                            ? field.inputMode
                                            : undefined
                                    }
                                    defaultValue={
                                        'value' in field
                                            ? field.value
                                            : undefined
                                    }
                                    required={field.name !== 'share_unit_paisa'}
                                />
                                <InputError message={errors[field.name]} />
                            </label>
                        ))}
                        <p className="text-sm text-muted-foreground">
                            {copy.rounding}
                        </p>
                        <Button disabled={processing} className="min-h-12">
                            {copy.submit}
                        </Button>
                    </>
                )}
            </Form>
            <ul className="divide-y">
                {versions.data.map((version) => (
                    <li className="space-y-2 py-3" key={version.id}>
                        <p className="font-medium">
                            {version.effectiveFrom} ·{' '}
                            {version.approved ? copy.approved : copy.pending}
                        </p>
                        <dl className="grid grid-cols-2 gap-2 text-sm">
                            {Object.entries({
                                monthly_amount_paisa: version.amount,
                                due_day: version.dueDay,
                                share_basis_points: version.shareBasisPoints,
                                share_unit_paisa: version.shareUnit,
                                approval_reference: version.reference,
                            }).map(([field, value]) => (
                                <div key={field}>
                                    <dt>{copy[field]}</dt>
                                    <dd>{value ?? '—'}</dd>
                                </div>
                            ))}
                        </dl>
                        {version.canApprove && (
                            <Form {...approve.form(version.id)}>
                                {({ processing }) => (
                                    <Button
                                        className="min-h-12"
                                        disabled={processing}
                                    >
                                        {copy.approve}
                                    </Button>
                                )}
                            </Form>
                        )}
                    </li>
                ))}
            </ul>
            <div className="flex gap-4">
                {versions.prev_page_url && (
                    <Link href={versions.prev_page_url}>{copy.previous}</Link>
                )}
                {versions.next_page_url && (
                    <Link href={versions.next_page_url}>{copy.next}</Link>
                )}
            </div>
        </>
    );
}
