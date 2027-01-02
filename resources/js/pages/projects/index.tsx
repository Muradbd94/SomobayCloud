import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa } from '@/lib/money';
import { propose, review, store } from '@/routes/investment-projects';

type Props = {
    copy: Record<string, string>;
    canManage: boolean;
    projects: {
        data: {
            id: number;
            name: string;
            proposal_id: number | null;
            status: string | null;
            budget_paisa: string | null;
            risk_summary: string | null;
            resolution_reference: string | null;
            canReview: boolean;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function Projects({ copy, projects, canManage }: Props) {
    const { appLocale } = usePage().props;
    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            {canManage && (
                <Form
                    {...store.form()}
                    resetOnSuccess
                    className="grid gap-3 rounded-2xl border bg-card p-4 sm:grid-cols-[1fr_auto]"
                >
                    {({ errors, processing }) => (
                        <>
                            <label className="grid min-w-0 gap-1 text-sm font-medium">
                                {copy.name}
                                <Input name="name" required maxLength={255} />
                                <InputError message={errors.name} />
                            </label>
                            <Button className="sm:mt-6" disabled={processing}>
                                {copy.register}
                            </Button>
                        </>
                    )}
                </Form>
            )}
            {projects.data.length === 0 ? (
                <p className="rounded-2xl border bg-card p-4 text-muted-foreground">
                    {copy.empty}
                </p>
            ) : (
                <ul className="divide-y rounded-2xl border bg-card">
                    {projects.data.map(
                        (
                            {
                                id,
                                name,
                                proposal_id,
                                status,
                                budget_paisa,
                                risk_summary,
                                resolution_reference,
                                canReview,
                            },
                            rowIndex,
                        ) => (
                            <li
                                key={id}
                                className="p-4 font-medium break-words"
                            >
                                <h2>
                                    <RowSerial number={rowIndex + 1} />
                                    <bdi>{name}</bdi>
                                </h2>
                                {status && (
                                    <p className="text-muted-foreground">
                                        {copy[status]}
                                    </p>
                                )}
                                {budget_paisa && (
                                    <p>
                                        {copy.budget}:{' '}
                                        <bdi>
                                            {formatPaisa(
                                                budget_paisa,
                                                appLocale,
                                            )}
                                        </bdi>
                                    </p>
                                )}
                                {risk_summary && (
                                    <p className="whitespace-pre-wrap">
                                        {risk_summary}
                                    </p>
                                )}
                                {resolution_reference && (
                                    <p>
                                        {copy.reference}:{' '}
                                        <bdi>{resolution_reference}</bdi>
                                    </p>
                                )}
                                {canManage &&
                                    (!status || status === 'rejected') && (
                                        <Form
                                            {...propose.form(id)}
                                            resetOnSuccess
                                            className="mt-3 grid gap-2"
                                        >
                                            {({ errors, processing }) => (
                                                <>
                                                    <label>
                                                        {copy.budget}
                                                        <Input
                                                            name="taka[budget_paisa]"
                                                            inputMode="decimal"
                                                            required
                                                        />
                                                        <InputError
                                                            message={
                                                                errors.budget_paisa
                                                            }
                                                        />
                                                    </label>
                                                    <label>
                                                        {copy.risk}
                                                        <textarea
                                                            className="block w-full rounded-xl border bg-background p-2"
                                                            name="risk_summary"
                                                            required
                                                            maxLength={4000}
                                                        />
                                                        <InputError
                                                            message={
                                                                errors.risk_summary
                                                            }
                                                        />
                                                    </label>
                                                    <Button
                                                        className="w-fit"
                                                        disabled={processing}
                                                    >
                                                        {copy.propose}
                                                    </Button>
                                                </>
                                            )}
                                        </Form>
                                    )}
                                {canReview && proposal_id !== null && (
                                    <Form
                                        {...review.form({
                                            project: id,
                                            proposal: proposal_id,
                                        })}
                                        className="mt-3 grid gap-2"
                                    >
                                        {({ errors, processing }) => (
                                            <>
                                                <label>
                                                    {copy.reference}
                                                    <Input
                                                        name="resolution_reference"
                                                        required
                                                        maxLength={255}
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.resolution_reference
                                                        }
                                                    />
                                                </label>
                                                <label>
                                                    {copy.decision}
                                                    <select
                                                        className="block min-h-12 w-full rounded-xl border bg-background p-2"
                                                        name="decision"
                                                        required
                                                        defaultValue=""
                                                    >
                                                        <option
                                                            value=""
                                                            disabled
                                                        >
                                                            {copy.decision}
                                                        </option>
                                                        <option value="approved">
                                                            {copy.approved}
                                                        </option>
                                                        <option value="rejected">
                                                            {copy.rejected}
                                                        </option>
                                                    </select>
                                                    <InputError
                                                        message={
                                                            errors.decision
                                                        }
                                                    />
                                                </label>
                                                <Button
                                                    className="w-fit"
                                                    disabled={processing}
                                                >
                                                    {copy.save_decision}
                                                </Button>
                                            </>
                                        )}
                                    </Form>
                                )}
                            </li>
                        ),
                    )}
                </ul>
            )}
            <div className="flex gap-2">
                {projects.prev_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={projects.prev_page_url}>
                            {copy.previous}
                        </Link>
                    </Button>
                )}
                {projects.next_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={projects.next_page_url}>{copy.next}</Link>
                    </Button>
                )}
            </div>
        </WorkspacePage>
    );
}
