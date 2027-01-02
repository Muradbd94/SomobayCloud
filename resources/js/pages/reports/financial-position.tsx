import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, usePage } from '@inertiajs/react';
import { CircleAlert, CircleCheck } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa } from '@/lib/money';
import { index as financialPosition } from '@/routes/reports/financial-position';

type Row = {
    code: string;
    name: string;
    type: string;
    debit: string;
    credit: string;
    amount: string;
};
type Props = {
    copy: Record<string, string>;
    asOf: string;
    trial: Row[];
    trialTotals: { debit: string; credit: string };
    sheet: {
        assets: Row[];
        liabilities: Row[];
        equity: Row[];
        totals: {
            assets: string;
            liabilities: string;
            equity: string;
            current_earnings: string;
            liabilities_and_equity: string;
        };
        balanced: boolean;
    };
};

export default function FinancialPosition({
    copy,
    asOf,
    trial,
    trialTotals,
    sheet,
}: Props) {
    const { appLocale, ui } = usePage().props;
    const money = (paisa: string) =>
        paisa.startsWith('-')
            ? `(${formatPaisa(paisa.slice(1), appLocale)})`
            : formatPaisa(paisa, appLocale);
    const group = (
        title: string,
        rows: Row[],
        total: string,
        totalLabel: string,
        extra?: [string, string],
    ) => (
        <section className="rounded-2xl border bg-card p-4">
            <h3 className="mb-2 font-semibold">{title}</h3>
            <ul className="divide-y text-sm">
                {rows.map((row, rowIndex) => (
                    <li
                        key={row.code}
                        className="flex justify-between gap-3 py-2"
                    >
                        <RowSerial number={rowIndex + 1} />
                        <span>
                            <span className="font-mono tabular-nums">
                                {row.code}
                            </span>{' '}
                            <bdi>{row.name}</bdi>
                        </span>
                        <span className="tabular-nums">
                            {money(row.amount)}
                        </span>
                    </li>
                ))}
                {extra !== undefined && (
                    <li className="flex justify-between gap-3 py-2">
                        <span>{extra[0]}</span>
                        <span className="tabular-nums">{money(extra[1])}</span>
                    </li>
                )}
                <li className="flex justify-between gap-3 py-2 font-semibold">
                    <span>{totalLabel}</span>
                    <span className="tabular-nums">{money(total)}</span>
                </li>
            </ul>
        </section>
    );

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="text-muted-foreground">{copy.intro}</p>
            <Form
                {...financialPosition.form()}
                options={{ preserveScroll: true }}
                className="flex flex-wrap items-end gap-2"
            >
                <label className="grid gap-1">
                    {copy.as_of}
                    <Input
                        name="as_of"
                        type="date"
                        defaultValue={asOf}
                        required
                        className="min-h-12"
                    />
                </label>
                <Button className="min-h-12">{copy.show}</Button>
            </Form>

            <p
                className="flex items-center gap-2 rounded-xl border p-3 font-medium"
                role="status"
            >
                {sheet.balanced ? (
                    <CircleCheck className="size-5" aria-hidden />
                ) : (
                    <CircleAlert className="size-5" aria-hidden />
                )}
                {sheet.balanced ? copy.balanced : copy.unbalanced}
            </p>

            <h2 className="text-lg font-semibold">{copy.balance_sheet}</h2>
            <div className="grid gap-3 md:grid-cols-2">
                {group(
                    copy.assets,
                    sheet.assets,
                    sheet.totals.assets,
                    copy.total_assets,
                )}
                <div className="space-y-3">
                    {group(
                        copy.liabilities,
                        sheet.liabilities,
                        sheet.totals.liabilities,
                        copy.total_liabilities,
                    )}
                    {group(
                        copy.equity,
                        sheet.equity,
                        sheet.totals.equity,
                        copy.total_equity,
                        [copy.current_earnings, sheet.totals.current_earnings],
                    )}
                    <p className="flex justify-between rounded-xl bg-muted p-3 font-semibold">
                        <span>{copy.liabilities_and_equity}</span>
                        <span className="tabular-nums">
                            {money(sheet.totals.liabilities_and_equity)}
                        </span>
                    </p>
                </div>
            </div>

            <h2 className="text-lg font-semibold">{copy.trial_balance}</h2>
            {trial.length === 0 ? (
                <p>{copy.empty}</p>
            ) : (
                <div className="overflow-x-auto rounded-2xl border bg-card">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="text-muted-foreground">
                                <th
                                    scope="col"
                                    className="w-12 px-2 text-start font-normal"
                                >
                                    {ui.table_serial}
                                </th>
                                <th className="p-2 text-start font-normal">
                                    {copy.account}
                                </th>
                                <th className="p-2 text-end font-normal">
                                    {copy.debit}
                                </th>
                                <th className="p-2 text-end font-normal">
                                    {copy.credit}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {trial.map((row, index) => (
                                <tr key={row.code} className="border-t">
                                    <td className="px-2 text-muted-foreground tabular-nums">
                                        {index + 1}
                                    </td>
                                    <td className="p-2">
                                        <span className="font-mono tabular-nums">
                                            {row.code}
                                        </span>{' '}
                                        <bdi>{row.name}</bdi>
                                    </td>
                                    <td className="p-2 text-end tabular-nums">
                                        {money(row.debit)}
                                    </td>
                                    <td className="p-2 text-end tabular-nums">
                                        {money(row.credit)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="border-t-2 font-semibold">
                                <td className="p-2" colSpan={2}>
                                    {copy.total}
                                </td>
                                <td className="p-2 text-end tabular-nums">
                                    {money(trialTotals.debit)}
                                </td>
                                <td className="p-2 text-end tabular-nums">
                                    {money(trialTotals.credit)}
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            )}
        </WorkspacePage>
    );
}
