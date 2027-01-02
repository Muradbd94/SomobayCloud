import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa } from '@/lib/money';
import { passbook, show } from '@/routes/member-register';

type Kind = 'admission' | 'contribution' | 'advance_applied' | 'reversal';
type Copy = Record<string, string> & { kinds: Record<Kind, string> };
type Balances = {
    deposits: string;
    share: string;
    savings: string;
    advance: string;
};
type Row = {
    date: string;
    receipt: string | null;
    kind: Kind;
    periods: string[];
    deposit: string;
    share: string;
    savings: string;
    advance: string;
    deposits_total: string;
    share_balance: string;
    savings_balance: string;
    advance_balance: string;
    officer: string | null;
};
type Props = {
    copy: Copy;
    member: { id: number; number: string; name: string };
    year: number | null;
    years: number[];
    rows: Row[];
    opening: Balances;
    closing: Balances;
    printUrl: string;
};

export default function MemberPassbook({
    copy,
    member,
    year,
    years,
    rows,
    opening,
    closing,
    printUrl,
}: Props) {
    const { appLocale } = usePage().props;
    const locale = appLocale === 'bn' ? 'bn-BD' : 'en-BD';
    const money = (paisa: string) => formatPaisa(paisa, appLocale);
    const signed = (paisa: string) =>
        paisa === '0'
            ? '—'
            : paisa.startsWith('-')
              ? `−${money(paisa.slice(1))}`
              : money(paisa);
    const monthLabel = (period: string) =>
        new Intl.DateTimeFormat(locale, {
            month: 'short',
            year: 'numeric',
            timeZone: 'Asia/Dhaka',
        }).format(new Date(`${period}-01T00:00:00+06:00`));
    const yearLabel = (value: number) =>
        new Intl.NumberFormat(locale, { useGrouping: false }).format(value);
    const summary = (balances: Balances) =>
        (
            [
                ['deposits_total', balances.deposits],
                ['share_balance', balances.share],
                ['savings_balance', balances.savings],
                ['advance_balance', balances.advance],
            ] as const
        ).map(([field, value]) => (
            <div key={field} className="rounded-xl bg-muted p-3">
                <dt className="text-sm text-muted-foreground">{copy[field]}</dt>
                <dd className="font-semibold tabular-nums">{money(value)}</dd>
            </div>
        ));

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <section className="rounded-2xl border bg-card p-4">
                <h2 className="text-lg font-semibold">
                    <bdi>{member.name}</bdi>
                </h2>
                <p className="text-muted-foreground">
                    {copy.member_number}: <bdi>{member.number}</bdi>
                </p>
                <p className="mt-2 text-sm text-muted-foreground">
                    {copy.intro}
                </p>
            </section>
            <div className="flex flex-wrap items-end gap-2">
                <label className="grid gap-1">
                    {copy.year}
                    <select
                        className="min-h-12 rounded-xl border bg-background px-3"
                        value={year ?? ''}
                        onChange={(event) =>
                            router.get(
                                passbook(member.id, {
                                    query: event.target.value
                                        ? { year: event.target.value }
                                        : {},
                                }).url,
                            )
                        }
                    >
                        <option value="">{copy.all_years}</option>
                        {years.map((option) => (
                            <option key={option} value={option}>
                                {yearLabel(option)}
                            </option>
                        ))}
                    </select>
                </label>
                <Button variant="outline" className="min-h-12" asChild>
                    <a href={printUrl}>
                        <Printer aria-hidden />
                        {copy.print}
                    </a>
                </Button>
            </div>
            {year !== null && (
                <section>
                    <h2 className="mb-2 font-semibold">{copy.opening}</h2>
                    <dl className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        {summary(opening)}
                    </dl>
                </section>
            )}
            {rows.length === 0 && <p>{copy.empty}</p>}
            <ol className="space-y-2">
                {rows.map((row, index) => (
                    <li
                        key={index}
                        className="space-y-2 rounded-2xl border bg-card p-3"
                    >
                        <RowSerial number={index + 1} />
                        <div className="flex flex-wrap justify-between gap-2">
                            <p className="font-medium">
                                {copy.kinds[row.kind]}
                                {row.periods.length > 0 && (
                                    <span className="text-muted-foreground">
                                        {' · '}
                                        {row.periods.map(monthLabel).join(', ')}
                                    </span>
                                )}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {row.date}
                                {row.receipt !== null && (
                                    <>
                                        {' · '}
                                        <bdi>{row.receipt}</bdi>
                                    </>
                                )}
                            </p>
                        </div>
                        <dl className="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                            {(
                                [
                                    ['deposit', row.deposit],
                                    ['share', row.share],
                                    ['savings', row.savings],
                                    ['advance', row.advance],
                                ] as const
                            ).map(([field, value]) => (
                                <div key={field}>
                                    <dt className="text-muted-foreground">
                                        {copy[field]}
                                    </dt>
                                    <dd className="tabular-nums">
                                        {signed(value)}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        <p className="text-xs text-muted-foreground">
                            {copy.share_balance}: {money(row.share_balance)} ·{' '}
                            {copy.savings_balance}: {money(row.savings_balance)}{' '}
                            · {copy.officer}: <bdi>{row.officer}</bdi>
                        </p>
                    </li>
                ))}
            </ol>
            <section>
                <h2 className="mb-2 font-semibold">{copy.closing}</h2>
                <dl className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    {summary(closing)}
                </dl>
            </section>
            <Button variant="outline" className="min-h-12" asChild>
                <Link href={show(member.id)}>{copy.back}</Link>
            </Button>
        </WorkspacePage>
    );
}
