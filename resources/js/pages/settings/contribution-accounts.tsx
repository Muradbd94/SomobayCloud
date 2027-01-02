import RowSerial from '@/components/row-serial';
import { Form, Head, Link } from '@inertiajs/react';
import { CircleCheck, CircleX, Clock, Star } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { review, store } from '@/routes/contribution-accounts';

type Option = { id: number; name: string };
type Setting = {
    id: number;
    date: string;
    share: string;
    savings: string;
    advance: string;
    resolution: string;
    submitter: string;
    reviewer: string | null;
    decision: string | null;
    approved: boolean | null;
    canReview: boolean;
};
type Props = {
    copy: Record<string, string>;
    canPropose: boolean;
    equity: Option[];
    liabilities: Option[];
    current: number | null;
    settings: {
        data: Setting[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

const selectClass = 'min-h-12 rounded-xl border bg-background px-3';

export default function ContributionAccounts({
    copy,
    canPropose,
    equity,
    liabilities,
    current,
    settings,
}: Props) {
    const accountSelect = (name: string, options: Option[]) => (
        <select name={name} required defaultValue="" className={selectClass}>
            <option value="" disabled>
                {copy[name]}
            </option>
            {options.map((option) => (
                <option key={option.id} value={option.id}>
                    {option.name}
                </option>
            ))}
        </select>
    );

    return (
        <div className="min-w-0 space-y-5">
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="text-muted-foreground">{copy.intro}</p>
            {canPropose && (
                <Form
                    {...store.form()}
                    resetOnSuccess
                    className="grid items-start gap-x-4 gap-y-3 rounded-2xl border bg-card p-4 @lg:grid-cols-2 @4xl:grid-cols-3"
                >
                    {({ errors, processing }) => (
                        <>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.date}
                                <Input
                                    name="date"
                                    type="date"
                                    required
                                    className="min-h-12"
                                />
                                <InputError message={errors.date} />
                            </label>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.share}
                                {accountSelect('share', equity)}
                                <InputError message={errors.share} />
                            </label>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.savings}
                                {accountSelect('savings', liabilities)}
                            </label>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.advance}
                                {accountSelect('advance', liabilities)}
                            </label>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.resolution}
                                <Input
                                    name="resolution"
                                    required
                                    maxLength={255}
                                    className="min-h-12"
                                />
                                <InputError message={errors.resolution} />
                            </label>
                            <Button
                                className="col-span-full min-h-12 w-fit justify-self-start"
                                disabled={processing}
                            >
                                {copy.submit}
                            </Button>
                        </>
                    )}
                </Form>
            )}
            {settings.data.length === 0 && <p>{copy.empty}</p>}
            {settings.data.map((setting, rowIndex) => {
                const [label, Icon] =
                    setting.approved === null
                        ? [copy.pending, Clock]
                        : setting.approved
                          ? [copy.approved, CircleCheck]
                          : [copy.rejected, CircleX];

                return (
                    <section
                        key={setting.id}
                        className="space-y-3 rounded-2xl border bg-card p-4"
                    >
                        <RowSerial number={rowIndex + 1} />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-semibold">
                                {copy.date}: {setting.date}
                            </h2>
                            <div className="flex flex-wrap gap-2">
                                {setting.id === current && (
                                    <span className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm font-medium">
                                        <Star className="size-4" aria-hidden />
                                        {copy.current}
                                    </span>
                                )}
                                <span className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm">
                                    <Icon className="size-4" aria-hidden />
                                    {label}
                                </span>
                            </div>
                        </div>
                        <dl className="grid gap-2 sm:grid-cols-2">
                            {(
                                [
                                    ['share', setting.share],
                                    ['savings', setting.savings],
                                    ['advance', setting.advance],
                                    ['resolution', setting.resolution],
                                    ['submitted_by', setting.submitter],
                                    ['reviewed_by', setting.reviewer],
                                    ['decision', setting.decision],
                                ] as const
                            ).map(
                                ([field, value]) =>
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
                        {setting.canReview && (
                            <Form
                                {...review.form(setting.id)}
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
                                                <option value="1">
                                                    {copy.approve}
                                                </option>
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
                {settings.prev_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={settings.prev_page_url}>
                            {copy.previous}
                        </Link>
                    </Button>
                )}
                {settings.next_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={settings.next_page_url}>{copy.next}</Link>
                    </Button>
                )}
            </div>
        </div>
    );
}
