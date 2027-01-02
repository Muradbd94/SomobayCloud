import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { attendance, index, minutes, resolution } from '@/routes/meetings';

type Copy = Record<string, string> & {
    kinds: Record<string, string>;
    statuses: Record<string, string>;
    outcomes: Record<string, string>;
};
type Props = {
    copy: Copy;
    meeting: {
        id: number;
        title: string;
        kind: string;
        scheduledAt: string;
        venue: string;
        status: string;
        agenda: string;
        minutes: string | null;
    };
    attendees: { number: string; name: string }[];
    resolutions: {
        number: string;
        text: string;
        for: number;
        against: number;
        abstain: number;
        outcome: string;
    }[];
    activeMembers: number;
    printUrl: string;
};

const selectClass = 'min-h-12 rounded-xl border bg-background px-3';

export default function Meeting({
    copy,
    meeting,
    attendees,
    resolutions,
    activeMembers,
    printUrl,
}: Props) {
    const { appLocale } = usePage().props;
    const number = new Intl.NumberFormat(
        appLocale === 'bn' ? 'bn-BD' : 'en-BD',
    );

    return (
        <WorkspacePage>
            <Head title={meeting.title} />
            <WorkspacePageHeader title={meeting.title} />
            <p className="text-muted-foreground">
                {copy.kinds[meeting.kind]} · {meeting.scheduledAt} ·{' '}
                <bdi>{meeting.venue}</bdi> · {copy.statuses[meeting.status]}
            </p>
            <a
                href={printUrl}
                className="inline-flex min-h-12 items-center font-medium text-primary underline"
            >
                {copy.print}
            </a>
            <section className="rounded-2xl border bg-card p-4">
                <h2 className="font-semibold">{copy.agenda}</h2>
                <p className="whitespace-pre-line">
                    <bdi>{meeting.agenda}</bdi>
                </p>
            </section>
            <section className="space-y-2 rounded-2xl border bg-card p-4">
                <h2 className="font-semibold">{copy.attendance}</h2>
                <p>
                    {copy.present
                        .replace(':count', number.format(attendees.length))
                        .replace(':total', number.format(activeMembers))}
                </p>
                {attendees.length > 0 && (
                    <p className="text-sm text-muted-foreground">
                        {attendees
                            .map((a) => `${a.number} ${a.name}`)
                            .join(', ')}
                    </p>
                )}
                {meeting.status !== 'cancelled' && (
                    <Form
                        {...attendance.form(meeting.id)}
                        resetOnSuccess
                        className="grid gap-2"
                    >
                        {({ errors, processing }) => (
                            <>
                                <label className="grid gap-1">
                                    {copy.members}
                                    <textarea
                                        name="members"
                                        required
                                        rows={2}
                                        className="rounded-xl border bg-background p-3 font-mono text-sm"
                                    />
                                    <InputError message={errors.members} />
                                </label>
                                <Button
                                    className="min-h-12 w-fit"
                                    disabled={processing}
                                >
                                    {copy.record_attendance}
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </section>
            <section className="space-y-2 rounded-2xl border bg-card p-4">
                <h2 className="font-semibold">{copy.minutes}</h2>
                {meeting.minutes !== null ? (
                    <p className="whitespace-pre-line">
                        <bdi>{meeting.minutes}</bdi>
                    </p>
                ) : (
                    meeting.status === 'scheduled' && (
                        <Form
                            {...minutes.form(meeting.id)}
                            className="grid gap-2"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <label className="grid gap-1">
                                        {copy.outcome_meeting}
                                        <select
                                            name="status"
                                            className={selectClass}
                                        >
                                            <option value="held">
                                                {copy.statuses.held}
                                            </option>
                                            <option value="cancelled">
                                                {copy.statuses.cancelled}
                                            </option>
                                        </select>
                                    </label>
                                    <label className="grid gap-1">
                                        {copy.minutes}
                                        <textarea
                                            name="minutes"
                                            rows={5}
                                            className="rounded-xl border bg-background p-3"
                                        />
                                        <InputError message={errors.minutes} />
                                    </label>
                                    <Button
                                        className="min-h-12 w-fit"
                                        disabled={processing}
                                    >
                                        {copy.save_minutes}
                                    </Button>
                                </>
                            )}
                        </Form>
                    )
                )}
            </section>
            <section className="space-y-2">
                <h2 className="font-semibold">{copy.resolutions}</h2>
                {resolutions.length === 0 && (
                    <p className="text-muted-foreground">
                        {copy.no_resolutions}
                    </p>
                )}
                {resolutions.map((item, rowIndex) => (
                    <article
                        key={item.number}
                        className="space-y-1 rounded-2xl border bg-card p-3"
                    >
                        <RowSerial number={rowIndex + 1} />
                        <p className="font-semibold">
                            <bdi>{item.number}</bdi> ·{' '}
                            {copy.outcomes[item.outcome]}
                        </p>
                        <p className="whitespace-pre-line">
                            <bdi>{item.text}</bdi>
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {copy.votes_for} {number.format(item.for)} ·{' '}
                            {copy.votes_against} {number.format(item.against)} ·{' '}
                            {copy.votes_abstain} {number.format(item.abstain)}
                        </p>
                    </article>
                ))}
                {meeting.status === 'held' && (
                    <Form
                        {...resolution.form(meeting.id)}
                        resetOnSuccess
                        className="grid gap-2 rounded-2xl border bg-card p-4 sm:grid-cols-3"
                    >
                        {({ errors, processing }) => (
                            <>
                                <label className="grid gap-1 sm:col-span-3">
                                    {copy.resolution_text}
                                    <textarea
                                        name="text"
                                        required
                                        rows={3}
                                        className="rounded-xl border bg-background p-3"
                                    />
                                    <InputError message={errors.text} />
                                </label>
                                {(['for', 'against', 'abstain'] as const).map(
                                    (field) => (
                                        <label
                                            key={field}
                                            className="grid gap-1"
                                        >
                                            {copy[`votes_${field}`]}
                                            <Input
                                                name={field}
                                                inputMode="numeric"
                                                required
                                                className="min-h-12"
                                            />
                                            <InputError
                                                message={errors[field]}
                                            />
                                        </label>
                                    ),
                                )}
                                <label className="grid gap-1">
                                    {copy.outcome}
                                    <select
                                        name="outcome"
                                        className={selectClass}
                                    >
                                        <option value="passed">
                                            {copy.outcomes.passed}
                                        </option>
                                        <option value="rejected">
                                            {copy.outcomes.rejected}
                                        </option>
                                    </select>
                                </label>
                                <Button
                                    className="min-h-12 w-fit self-end"
                                    disabled={processing}
                                >
                                    {copy.add_resolution}
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </section>
            <Button variant="outline" className="min-h-12" asChild>
                <Link href={index()}>{copy.back}</Link>
            </Button>
        </WorkspacePage>
    );
}
