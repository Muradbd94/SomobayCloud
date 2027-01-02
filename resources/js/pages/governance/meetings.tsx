import ConfirmSubmit from '@/components/confirm-submit';
import WorkspacePage from '@/components/workspace-page';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { CalendarX, Eye, Pencil } from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/data-table';
import type { DataPage } from '@/components/data-table';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { minutes, store, update } from '@/routes/meetings';

type Copy = Record<string, string> & {
    kinds: Record<string, string>;
    statuses: Record<string, string>;
};
type Props = {
    copy: Copy;
    meetings: DataPage<{
        id: number;
        title: string;
        kind: string;
        scheduledAt: string;
        venue: string;
        status: string;
        url: string;
        agenda: string;
    }>;
};

export default function Meetings({ copy, meetings }: Props) {
    const { ui } = usePage().props;
    const [editingId, setEditingId] = useState<number | null>(null);
    const editing = meetings.data.find((meeting) => meeting.id === editingId);

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} description={copy.intro} />
            <Form
                id="meeting-editor"
                key={editing?.id ?? 'new'}
                {...(editing ? update.form(editing.id) : store.form())}
                onSuccess={() => setEditingId(null)}
                className="grid gap-3 rounded-2xl border bg-card p-4 sm:grid-cols-2"
            >
                {({ errors, processing }) => (
                    <>
                        {editing && (
                            <div className="flex items-center justify-between gap-2 sm:col-span-2">
                                <strong>
                                    {ui.row_edit} · {editing.title}
                                </strong>
                                <Button
                                    variant="outline"
                                    type="button"
                                    onClick={() => setEditingId(null)}
                                >
                                    {ui.row_cancel}
                                </Button>
                            </div>
                        )}
                        <label className="grid gap-1">
                            {copy.kind}
                            <select
                                name="kind"
                                defaultValue={editing?.kind}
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
                                defaultValue={editing?.scheduledAt.replace(
                                    ' ',
                                    'T',
                                )}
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
                                defaultValue={editing?.title ?? ''}
                                required
                                maxLength={255}
                                className="min-h-12"
                            />
                        </label>
                        <label className="grid gap-1">
                            {copy.venue}
                            <Input
                                name="venue"
                                defaultValue={editing?.venue ?? ''}
                                required
                                maxLength={255}
                                className="min-h-12"
                            />
                        </label>
                        <label className="grid gap-1 sm:col-span-2">
                            {copy.agenda}
                            <textarea
                                name="agenda"
                                defaultValue={editing?.agenda ?? ''}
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
                            {editing ? ui.row_save : copy.create}
                        </Button>
                    </>
                )}
            </Form>
            <DataTable
                label={copy.title}
                page={meetings}
                rowKey={(meeting) => meeting.id}
                empty={copy.empty}
                columns={[
                    {
                        title: copy.meeting_title,
                        cell: (meeting) => (
                            <>
                                <bdi className="block font-semibold">
                                    {meeting.title}
                                </bdi>
                                <bdi className="block text-muted-foreground">
                                    {meeting.venue}
                                </bdi>
                            </>
                        ),
                    },
                    {
                        title: copy.scheduled_at,
                        cell: (meeting) => <bdi>{meeting.scheduledAt}</bdi>,
                    },
                    {
                        title: ui.table_status,
                        cell: (meeting) => copy.statuses[meeting.status],
                    },
                    {
                        title: ui.table_actions,
                        cell: (meeting) => (
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    asChild
                                    variant="outline"
                                    className="min-h-12"
                                >
                                    <Link href={meeting.url}>
                                        <Eye aria-hidden />
                                        {ui.row_view}
                                    </Link>
                                </Button>
                                {meeting.status === 'scheduled' && (
                                    <>
                                        <Button
                                            variant="outline"
                                            className="min-h-12"
                                            onClick={() => {
                                                setEditingId(meeting.id);
                                                document
                                                    .getElementById(
                                                        'meeting-editor',
                                                    )
                                                    ?.scrollIntoView({
                                                        block: 'start',
                                                    });
                                            }}
                                        >
                                            <Pencil aria-hidden />
                                            {ui.row_edit}
                                        </Button>
                                        <Form {...minutes.form(meeting.id)}>
                                            {({ processing }) => (
                                                <>
                                                    <input
                                                        type="hidden"
                                                        name="status"
                                                        value="cancelled"
                                                    />
                                                    <ConfirmSubmit
                                                        label={
                                                            copy.cancel_meeting
                                                        }
                                                        description={
                                                            copy.confirm_cancel_meeting
                                                        }
                                                        icon={
                                                            <CalendarX
                                                                aria-hidden
                                                            />
                                                        }
                                                        disabled={processing}
                                                    />
                                                </>
                                            )}
                                        </Form>
                                    </>
                                )}
                            </div>
                        ),
                    },
                ]}
            />
        </WorkspacePage>
    );
}
