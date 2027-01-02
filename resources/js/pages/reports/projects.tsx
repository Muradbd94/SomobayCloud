import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa } from '@/lib/money';
import { index as projectResults } from '@/routes/reports/projects';

type Project = {
    id: string;
    name: string;
    disbursed: string;
    recovered: string;
    impaired: string;
    outstanding: string;
    revenue: string;
    expenses: string;
    net: string;
    roi_basis_points: string | null;
};
type Props = {
    copy: Record<string, string>;
    through: string;
    projects: Project[];
};

export default function ProjectResults({ copy, through, projects }: Props) {
    const { appLocale } = usePage().props;
    const locale = appLocale === 'bn' ? 'bn-BD' : 'en-BD';
    const money = (paisa: string) =>
        paisa.startsWith('-')
            ? `−${formatPaisa(paisa.slice(1), appLocale)}`
            : formatPaisa(paisa, appLocale);
    const percent = (basisPoints: string | null) =>
        basisPoints === null
            ? copy.roi_none
            : new Intl.NumberFormat(locale, {
                  style: 'percent',
                  minimumFractionDigits: 2,
                  maximumFractionDigits: 2,
              }).format(Number(basisPoints) / 10_000);

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="text-muted-foreground">{copy.intro}</p>
            <Form
                {...projectResults.form()}
                className="flex flex-wrap items-end gap-2"
            >
                <label className="grid gap-1">
                    {copy.through}
                    <Input
                        name="through"
                        type="date"
                        defaultValue={through}
                        required
                        className="min-h-12"
                    />
                </label>
                <Button className="min-h-12">{copy.show}</Button>
            </Form>
            {projects.length === 0 && <p>{copy.empty}</p>}
            {projects.map((project, rowIndex) => (
                <section
                    key={project.id}
                    className="space-y-3 rounded-2xl border bg-card p-4"
                >
                    <RowSerial number={rowIndex + 1} />
                    <h2 className="font-semibold">
                        <bdi>{project.name}</bdi>
                    </h2>
                    <dl className="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                        {(
                            [
                                'disbursed',
                                'recovered',
                                'impaired',
                                'outstanding',
                                'revenue',
                                'expenses',
                                'net',
                            ] as const
                        ).map((field) => (
                            <div
                                key={field}
                                className="rounded-xl bg-muted p-2"
                            >
                                <dt className="text-muted-foreground">
                                    {copy[field]}
                                </dt>
                                <dd className="font-semibold tabular-nums">
                                    {money(project[field])}
                                </dd>
                            </div>
                        ))}
                        <div className="rounded-xl border-2 border-primary p-2">
                            <dt className="text-muted-foreground">
                                {copy.roi}
                            </dt>
                            <dd className="font-semibold tabular-nums">
                                {percent(project.roi_basis_points)}
                            </dd>
                        </div>
                    </dl>
                </section>
            ))}
        </WorkspacePage>
    );
}
