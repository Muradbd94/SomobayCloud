import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { store } from '@/routes/meetings';

type Copy = Record<string, string> & {
    kinds: Record<string, string>;
    statuses: Record<string, string>;
};
type Props = {
    copy: Copy;
    meetings: {
        data: {
            id: number;
            title: string;
            kind: string;
            scheduledAt: string;
            venue: string;
            status: string;
            url: string;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function Meetings({ copy, meetings }: Props) {
    return (
        <div className="mx-auto w-full max-w-3xl space-y-5 p-4 sm:p-7">
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="text-muted-foreground">{copy.intro}</p>
            <Form
                {...store.form()}
                className="grid gap-3 rounded-2xl border bg-card p-4 sm:grid-cols-2"
            >
                {({ errors, processing }) => (
                    <>
                        <label className="grid gap-1">
                            {copy.kind}
                            <select
                                name="kind"
                                className="min-h-12 rounded-xl border bg-background px-3"
                            >
                                {Object.entries(copy.kinds).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </select>
                        </label>
                        <label className="grid gap-1">
                            {copy.scheduled_at}
                            <Input
                                name="scheduled_at"
                                type="datetime-local"
                                required
                                className="min-h-12"
                            />
                            <InputError message={errors.scheduled_at} />
                        </label>
                        <label className="grid gap-1">
                            {copy.meeting_title}
                            <Input
                                name="title"
                                required
                                maxLength={255}
                                className="min-h-12"
                            />
                        </label>
                        <label className="grid gap-1">
                            {copy.venue}
                            <Input
                                name="venue"
                                required
                                maxLength={255}
                                className="min-h-12"
                            />
                        </label>
                        <label className="grid gap-1 sm:col-span-2">
                            {copy.agenda}
                            <textarea
                                name="agenda"
                                required
                                rows={4}
                                maxLength={5000}
                                className="rounded-xl border bg-background p-3"
                            />
                            <InputError message={errors.agenda} />
                        </label>
                        <Button
                            className="min-h-12 w-fit"
                            disabled={processing}
                        >
                            {copy.create}
                        </Button>
                    </>
                )}
            </Form>
            {meetings.data.length === 0 && <p>{copy.empty}</p>}
            <ul className="divide-y rounded-2xl border bg-card">
                {meetings.data.map((meeting) => (
                    <li
                        key={meeting.id}
                        className="flex flex-wrap items-center justify-between gap-2 p-3"
                    >
                        <span>
                            <span className="font-medium">
                                <bdi>{meeting.title}</bdi>
                            </span>
                            <span className="block text-sm text-muted-foreground">
                                {copy.kinds[meeting.kind]} ·{' '}
                                {meeting.scheduledAt} ·{' '}
                                <bdi>{meeting.venue}</bdi> ·{' '}
                                {copy.statuses[meeting.status]}
                            </span>
                        </span>
                        <Link
                            href={meeting.url}
                            className="inline-flex min-h-12 items-center font-medium text-primary underline"
                        >
                            {copy.open}
                        </Link>
                    </li>
                ))}
            </ul>
            <div className="flex gap-2">
                {meetings.prev_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={meetings.prev_page_url}>
                            {copy.previous}
                        </Link>
                    </Button>
                )}
                {meetings.next_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={meetings.next_page_url}>{copy.next}</Link>
                    </Button>
                )}
            </div>
        </div>
    );
}
