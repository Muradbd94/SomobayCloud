import RowSerial from '@/components/row-serial';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatPaisa } from '@/lib/money';
import { approve, reject, store } from '@/routes/contribution-policy';

const fields = [
    { name: 'effective_from', type: 'date' },
    { name: 'monthly_amount_paisa', inputMode: 'decimal', value: '1000' },
    { name: 'due_day', inputMode: 'numeric', value: '10' },
    { name: 'share_basis_points', inputMode: 'numeric' },
    { name: 'share_unit_paisa', inputMode: 'decimal' },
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
    rejected: boolean;
    rejectionReason: string | null;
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
    const { appLocale } = usePage().props;
    return (
        <>
            <Head title={copy.title} />
            <h1 className="text-xl font-semibold">{copy.title}</h1>
            <Form
                {...store.form()}
                resetOnSuccess
                className="grid items-start gap-x-4 gap-y-3 @lg:grid-cols-2 @4xl:grid-cols-3"
            >
                {({ errors, processing }) => (
                    <>
                        {fields.map((field) => (
                            <label
                                className="grid min-w-0 gap-1 text-sm font-medium"
                                key={field.name}
                            >
                                {copy[field.name]}
                                <Input
                                    name={
                                        field.name.endsWith('_paisa')
                                            ? `taka[${field.name}]`
                                            : field.name
                                    }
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
                        <p className="col-span-full text-sm text-muted-foreground">
                            {copy.rounding}
                        </p>
                        <Button
                            disabled={processing}
                            className="col-span-full min-h-12 justify-self-start"
                        >
                            {copy.submit}
                        </Button>
                    </>
                )}
            </Form>
            <ul className="divide-y">
                {versions.data.map((version, rowIndex) => (
                    <li className="space-y-2 py-3" key={version.id}>
                        <RowSerial number={rowIndex + 1} />
                        <p className="font-medium">
                            {version.effectiveFrom} ·{' '}
                            {version.approved
                                ? copy.approved
                                : version.rejected
                                  ? copy.rejected
                                  : copy.pending}
                        </p>
                        {version.rejectionReason && (
                            <p className="text-sm">
                                {copy.rejection_reason} ·{' '}
                                {version.rejectionReason}
                            </p>
                        )}
                        <dl className="grid grid-cols-2 gap-2 text-sm">
                            {Object.entries({
                                monthly_amount_paisa: formatPaisa(
                                    String(version.amount),
                                    appLocale,
                                ),
                                due_day: version.dueDay,
                                share_basis_points: version.shareBasisPoints,
                                share_unit_paisa:
                                    version.shareUnit === null
                                        ? null
                                        : formatPaisa(
                                              String(version.shareUnit),
                                              appLocale,
                                          ),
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
                        {version.canApprove && (
                            <Form
                                {...reject.form(version.id)}
                                className="grid gap-2"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <label className="grid gap-1 text-sm">
                                            {copy.rejection_reason}
                                            <Input
                                                name="rejection_reason"
                                                required
                                                maxLength={500}
                                                className="min-h-12"
                                            />
                                        </label>
                                        <InputError
                                            message={errors.rejection_reason}
                                        />
                                        <Button
                                            className="min-h-12"
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            {copy.reject}
                                        </Button>
                                    </>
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
