import { Form, Head, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { index } from '@/routes/reports/profit-loss';

type Props = {
    copy: Record<string, string>;
    range: { from: string; through: string; project?: string | null };
    projects: { id: number; name: string }[];
    totals: { revenue: string; expenses: string; net: string; entries: number };
};

export default function ProfitLoss({ copy, range, totals, projects }: Props) {
    const { appLocale } = usePage().props;
    const locale = appLocale === 'bn' ? 'bn-BD' : 'en-BD';
    const currency = new Intl.NumberFormat(locale, {
        style: 'currency',
        currency: 'BDT',
    });
    const digits = new Intl.NumberFormat(locale, {
        minimumIntegerDigits: 2,
        useGrouping: false,
    });

    function formatPaisa(raw: string) {
        const paisa = BigInt(raw);
        const whole = paisa / 100n;
        const fraction = paisa < 0n ? -(paisa % 100n) : paisa % 100n;
        const units = whole === 0n && paisa < 0n ? -0 : whole;

        return currency
            .formatToParts(units)
            .map(({ type, value }) =>
                type === 'fraction' ? digits.format(fraction) : value,
            )
            .join('');
    }

    const net = BigInt(totals.net);
    const netLabel = net > 0n ? copy.profit : net < 0n ? copy.loss : copy.net;

    return (
        <div className="mx-auto w-full max-w-5xl space-y-5 p-4 sm:p-7">
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <Form
                key={`${range.from}:${range.through}:${range.project ?? ''}`}
                {...index.form()}
                className="grid items-start gap-3 rounded-2xl border bg-card p-4 sm:grid-cols-[repeat(auto-fit,minmax(9rem,1fr))]"
            >
                {({ errors, processing }) => (
                    <>
                        <label className="grid min-w-0 gap-1 text-sm font-medium">
                            {copy.from}
                            <Input
                                type="date"
                                name="from"
                                defaultValue={range.from}
                                required
                            />
                            <InputError message={errors.from} />
                        </label>
                        <label className="grid min-w-0 gap-1 text-sm font-medium">
                            {copy.through}
                            <Input
                                type="date"
                                name="through"
                                defaultValue={range.through}
                                required
                            />
                            <InputError message={errors.through} />
                        </label>
                        {projects.length > 0 && (
                            <label className="grid min-w-0 gap-1 text-sm font-medium">
                                {copy.project}
                                <select
                                    name="project"
                                    defaultValue={range.project ?? ''}
                                    className="min-h-12 min-w-0 rounded-xl border bg-background px-3"
                                >
                                    <option value="">
                                        {copy.all_projects}
                                    </option>
                                    {projects.map(({ id, name }) => (
                                        <option key={id} value={id}>
                                            {name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.project} />
                            </label>
                        )}
                        <Button disabled={processing} className="sm:mt-6">
                            {copy.apply}
                        </Button>
                    </>
                )}
            </Form>
            {totals.entries === 0 ? (
                <p className="rounded-2xl border bg-card p-5 text-muted-foreground">
                    {copy.empty}
                </p>
            ) : (
                <dl className="grid gap-3 sm:grid-cols-2">
                    <div className="brand-panel rounded-2xl p-5 sm:col-span-2">
                        <dt className="font-semibold text-emerald-100">
                            {netLabel}
                        </dt>
                        <dd className="mt-1 text-3xl font-semibold break-words tabular-nums">
                            {formatPaisa((net < 0n ? -net : net).toString())}
                        </dd>
                    </div>
                    {[
                        { label: copy.revenue, value: totals.revenue },
                        { label: copy.expenses, value: totals.expenses },
                    ].map(({ label, value }) => (
                        <div
                            key={label}
                            className="min-w-0 rounded-2xl border bg-card p-4"
                        >
                            <dt className="text-sm font-medium text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="mt-1 text-xl font-semibold break-words tabular-nums">
                                {formatPaisa(value)}
                            </dd>
                        </div>
                    ))}
                </dl>
            )}
        </div>
    );
}
