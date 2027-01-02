import ConfirmSubmit from '@/components/confirm-submit';
import WorkspacePage from '@/components/workspace-page';
import { Form, Head, usePage } from '@inertiajs/react';
import { Archive, Eye, Pencil } from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/data-table';
import type { DataPage } from '@/components/data-table';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { store, update, withdraw } from '@/routes/notices';

type Copy = Record<string, string> & { categories: Record<string, string> };
type Props = {
    copy: Copy;
    categories: string[];
    notices: DataPage<{
        id: number;
        category: string;
        title: string;
        body: string;
        date: string;
        member: string | null;
        publisher: string;
        withdrawn: boolean;
        title_bn: string;
        title_en: string | null;
        body_bn: string;
        body_en: string | null;
    }>;
};

export default function Notices({ copy, categories, notices }: Props) {
    const { ui } = usePage().props;
    const [editingId, setEditingId] = useState<number | null>(null);
    const editing = notices.data.find((notice) => notice.id === editingId);
    const [category, setCategory] = useState('general');

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} description={copy.intro} />
            <Form
                id="notice-editor"
                key={editing?.id ?? 'new'}
                {...(editing ? update.form(editing.id) : store.form())}
                onSuccess={() => {
                    setEditingId(null);
                    setCategory('general');
                }}
                resetOnSuccess
                className="grid items-start gap-x-4 gap-y-3 rounded-2xl border bg-card p-4 @lg:grid-cols-2"
            >
                {({ errors, processing }) => (
                    <>
                        {editing && (
                            <div className="col-span-full flex flex-wrap items-center justify-between gap-2">
                                <strong>
                                    {ui.row_edit} · {editing.title}
                                </strong>
                                <Button
                                    variant="outline"
                                    type="button"
                                    onClick={() => {
                                        setEditingId(null);
                                        setCategory('general');
                                    }}
                                >
                                    {ui.row_cancel}
                                </Button>
                            </div>
                        )}
                        <label className="grid min-w-0 content-start gap-1">
                            {copy.category}
                            <select
                                name="category"
                                value={category}
                                onChange={(event) =>
                                    setCategory(event.target.value)
                                }
                                className="min-h-12 rounded-xl border bg-background px-3"
                            >
                                {categories.map((item) => (
                                    <option key={item} value={item}>
                                        {copy.categories[item]}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {category === 'individual' && (
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.member}
                                <Input
                                    name="member"
                                    defaultValue={editing?.member ?? ''}
                                    required
                                    maxLength={64}
                                    className="min-h-12"
                                />
                                <InputError message={errors.member} />
                            </label>
                        )}
                        {(['title_bn', 'title_en'] as const).map((field) => (
                            <label
                                key={field}
                                className="grid min-w-0 content-start gap-1"
                            >
                                {copy[field]}
                                <Input
                                    name={field}
                                    defaultValue={editing?.[field] ?? ''}
                                    required={field === 'title_bn'}
                                    maxLength={255}
                                    className="min-h-12"
                                />
                                <InputError message={errors[field]} />
                            </label>
                        ))}
                        {(['body_bn', 'body_en'] as const).map((field) => (
                            <label
                                key={field}
                                className="grid min-w-0 content-start gap-1"
                            >
                                {copy[field]}
                                <textarea
                                    name={field}
                                    defaultValue={editing?.[field] ?? ''}
                                    required={field === 'body_bn'}
                                    maxLength={5000}
                                    rows={4}
                                    className="rounded-xl border bg-background p-3"
                                />
                                <InputError message={errors[field]} />
                            </label>
                        ))}
                        <Button
                            className="col-span-full min-h-12 w-fit justify-self-start"
                            disabled={processing}
                        >
                            {editing ? ui.row_save : copy.publish}
                        </Button>
                    </>
                )}
            </Form>
            <DataTable
                label={copy.title}
                page={notices}
                rowKey={(notice) => notice.id}
                empty={copy.empty}
                columns={[
                    {
                        title: copy.title,
                        cell: (notice) => (
                            <bdi className="font-semibold">{notice.title}</bdi>
                        ),
                    },
                    {
                        title: copy.category,
                        cell: (notice) => copy.categories[notice.category],
                    },
                    {
                        title: copy.published_by,
                        cell: (notice) => (
                            <>
                                <bdi>{notice.publisher}</bdi>
                                <span className="block text-muted-foreground">
                                    {notice.date}
                                </span>
                            </>
                        ),
                    },
                    {
                        title: ui.table_actions,
                        cell: (notice) => (
                            <div className="space-y-2">
                                <details>
                                    <summary className="inline-flex min-h-12 cursor-pointer items-center gap-2 rounded-xl border bg-background px-3 font-medium hover:bg-accent">
                                        <Eye aria-hidden className="size-4" />
                                        {ui.row_view}
                                    </summary>
                                    <p className="whitespace-pre-line">
                                        {notice.body}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {notice.member ?? copy.all_members}
                                    </p>
                                </details>
                                {notice.withdrawn ? (
                                    <p>{copy.withdrawn}</p>
                                ) : (
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            variant="outline"
                                            className="min-h-12"
                                            onClick={() => {
                                                setCategory(notice.category);
                                                setEditingId(notice.id);
                                                document
                                                    .getElementById(
                                                        'notice-editor',
                                                    )
                                                    ?.scrollIntoView({
                                                        block: 'start',
                                                    });
                                            }}
                                        >
                                            <Pencil aria-hidden />
                                            {ui.row_edit}
                                        </Button>
                                        <Form {...withdraw.form(notice.id)}>
                                            {({ processing }) => (
                                                <ConfirmSubmit
                                                    label={copy.withdraw}
                                                    description={
                                                        copy.confirm_withdraw
                                                    }
                                                    icon={
                                                        <Archive aria-hidden />
                                                    }
                                                    disabled={processing}
                                                />
                                            )}
                                        </Form>
                                    </div>
                                )}
                            </div>
                        ),
                    },
                ]}
            />
        </WorkspacePage>
    );
}
