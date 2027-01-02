import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { CircleCheck, CircleDot, Eye, Lock } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import {
    reopen,
    reopenDecision,
    store,
    transition,
} from '@/routes/accounting-periods';

type Status = 'open' | 'review' | 'closed' | 'locked';
type Action = 'review' | 'returned' | 'closed' | 'locked';
type Copy = Record<string, string> & {
    status: Record<Status, string>;
    actions: Record<Action, string>;
    events: Record<string, string>;
};
type Period = {
    id: number;
    month: string;
    status: Status;
    reopenReason: string | null;
    actions: Action[];
    canRequestReopen: boolean;
    canDecideReopen: boolean;
    history: {
        action: string;
        actor: string;
        reason: string | null;
        at: string;
    }[];
};
type Props = {
    copy: Copy;
    canManage: boolean;
    currentMonth: string;
    periods: {
        data: Period[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

const statusIcon = {
    open: CircleDot,
    review: Eye,
    closed: CircleCheck,
    locked: Lock,
};
const selectClass = 'min-h-12 rounded-xl border bg-background px-3';

export default function AccountingPeriods({
    copy,
    canManage,
    currentMonth,
    periods,
}: Props) {
    const { appLocale } = usePage().props;
    const locale = appLocale === 'bn' ? 'bn-BD' : 'en-GB';
    const monthLabel = (month: string) =>
        new Intl.DateTimeFormat(locale, {
            month: 'long',
            year: 'numeric',
            timeZone: 'Asia/Dhaka',
        }).format(new Date(`${month}-01T00:00:00+06:00`));
    const timeLabel = (value: string) =>
        new Intl.DateTimeFormat(locale, {
            dateStyle: 'medium',
            timeStyle: 'short',
            timeZone: 'Asia/Dhaka',
        }).format(new Date(value));

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="text-muted-foreground">{copy.intro}</p>
            {canManage && (
                <Form
                    {...store.form()}
                    className="flex flex-wrap items-end gap-3 rounded-2xl border bg-card p-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <label className="grid gap-1">
                                {copy.month}
                                <Input
                                    name="month"
                                    type="month"
                                    max={currentMonth}
                                    defaultValue={currentMonth}
                                    required
                                    className="min-h-12"
                                />
                                <InputError message={errors.month} />
                            </label>
                            <Button className="min-h-12" disabled={processing}>
                                {copy.open_month}
                            </Button>
                        </>
                    )}
                </Form>
            )}
            {periods.data.length === 0 && <p>{copy.empty}</p>}
            {periods.data.map((period, rowIndex) => {
                const Icon = statusIcon[period.status];

                return (
                    <section
                        key={period.id}
                        className="space-y-3 rounded-2xl border bg-card p-4"
                    >
                        <RowSerial number={rowIndex + 1} />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-lg font-semibold">
                                {monthLabel(period.month)}
                            </h2>
                            <span className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm">
                                <Icon className="size-4" aria-hidden />
                                {copy.status[period.status]}
                            </span>
                        </div>
                        {period.reopenReason !== null && (
                            <p className="rounded-xl border border-dashed p-3 text-sm">
                                {copy.pending_reopen}:{' '}
                                <bdi>{period.reopenReason}</bdi>
                            </p>
                        )}
                        {period.actions.length > 0 && (
                            <Form
                                {...transition.form(period.id)}
                                className="flex flex-wrap items-end gap-2"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <label className="grid min-w-56 flex-1 gap-1">
                                            {copy.note}
                                            <Input
                                                name="reason"
                                                maxLength={255}
                                                className="min-h-12"
                                            />
                                        </label>
                                        {period.actions.map((action) => (
                                            <Button
                                                key={action}
                                                name="action"
                                                value={action}
                                                variant={
                                                    action === 'returned'
                                                        ? 'outline'
                                                        : 'default'
                                                }
                                                className="min-h-12"
                                                disabled={processing}
                                            >
                                                {copy.actions[action]}
                                            </Button>
                                        ))}
                                        <InputError
                                            className="w-full"
                                            message={errors.action}
                                        />
                                    </>
                                )}
                            </Form>
                        )}
                        {period.canRequestReopen && (
                            <Form
                                {...reopen.form(period.id)}
                                className="flex flex-wrap items-end gap-2"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <label className="grid min-w-56 flex-1 gap-1">
                                            {copy.reason}
                                            <Input
                                                name="reason"
                                                required
                                                maxLength={255}
                                                className="min-h-12"
                                            />
                                        </label>
                                        <Button
                                            variant="outline"
                                            className="min-h-12"
                                            disabled={processing}
                                        >
                                            {copy.request_reopen}
                                        </Button>
                                        <InputError
                                            className="w-full"
                                            message={errors.reason}
                                        />
                                    </>
                                )}
                            </Form>
                        )}
                        {period.canDecideReopen && (
                            <Form
                                {...reopenDecision.form(period.id)}
                                className="grid gap-2 sm:grid-cols-[auto_1fr_auto] sm:items-end"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <label className="grid gap-1">
                                            {copy.decision}
                                            <select
                                                name="approved"
                                                required
                                                defaultValue=""
                                                className={selectClass}
                                            >
                                                <option value="" disabled>
                                                    {copy.decision}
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
                                            {copy.reason}
                                            <Input
                                                name="reason"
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
                                                errors.approved ?? errors.reason
                                            }
                                        />
                                    </>
                                )}
                            </Form>
                        )}
                        {period.history.length > 0 && (
                            <details>
                                <summary className="min-h-12 cursor-pointer py-3 font-medium">
                                    {copy.history}
                                </summary>
                                <ol className="space-y-2 border-s ps-4">
                                    {period.history.map((event, index) => (
                                        <li key={index} className="text-sm">
                                            <span className="font-medium">
                                                {copy.events[event.action]}
                                            </span>{' '}
                                            · <bdi>{event.actor}</bdi> ·{' '}
                                            <time dateTime={event.at}>
                                                {timeLabel(event.at)}
                                            </time>
                                            {event.reason !== null && (
                                                <p className="text-muted-foreground">
                                                    <bdi>{event.reason}</bdi>
                                                </p>
                                            )}
                                        </li>
                                    ))}
                                </ol>
                            </details>
                        )}
                    </section>
                );
            })}
            <div className="flex gap-2">
                {periods.prev_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={periods.prev_page_url}>
                            {copy.previous}
                        </Link>
                    </Button>
                )}
                {periods.next_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={periods.next_page_url}>{copy.next}</Link>
                    </Button>
                )}
            </div>
        </WorkspacePage>
    );
}
