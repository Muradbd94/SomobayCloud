import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { store, withdraw } from '@/routes/notices';

type Copy = Record<string, string> & { categories: Record<string, string> };
type Props = {
    copy: Copy;
    categories: string[];
    notices: {
        data: {
            id: number;
            category: string;
            title: string;
            body: string;
            date: string;
            member: string | null;
            publisher: string;
            withdrawn: boolean;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function Notices({ copy, categories, notices }: Props) {
    const [category, setCategory] = useState('general');

    return (
        <div className="mx-auto w-full max-w-3xl space-y-5 p-4 sm:p-7">
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="text-muted-foreground">{copy.intro}</p>
            <Form
                {...store.form()}
                resetOnSuccess
                className="grid gap-3 rounded-2xl border bg-card p-4"
            >
                {({ errors, processing }) => (
                    <>
                        <label className="grid gap-1">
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
                            <label className="grid gap-1">
                                {copy.member}
                                <Input
                                    name="member"
                                    required
                                    maxLength={64}
                                    className="min-h-12"
                                />
                                <InputError message={errors.member} />
                            </label>
                        )}
                        {(['title_bn', 'title_en'] as const).map((field) => (
                            <label key={field} className="grid gap-1">
                                {copy[field]}
                                <Input
                                    name={field}
                                    required={field === 'title_bn'}
                                    maxLength={255}
                                    className="min-h-12"
                                />
                                <InputError message={errors[field]} />
                            </label>
                        ))}
                        {(['body_bn', 'body_en'] as const).map((field) => (
                            <label key={field} className="grid gap-1">
                                {copy[field]}
                                <textarea
                                    name={field}
                                    required={field === 'body_bn'}
                                    maxLength={5000}
                                    rows={4}
                                    className="rounded-xl border bg-background p-3"
                                />
                                <InputError message={errors[field]} />
                            </label>
                        ))}
                        <Button
                            className="min-h-12 w-fit"
                            disabled={processing}
                        >
                            {copy.publish}
                        </Button>
                    </>
                )}
            </Form>
            {notices.data.length === 0 && <p>{copy.empty}</p>}
            {notices.data.map((notice) => (
                <article
                    key={notice.id}
                    className="space-y-2 rounded-2xl border bg-card p-4"
                >
                    <p className="text-sm text-muted-foreground">
                        {copy.categories[notice.category]} · {notice.date} ·{' '}
                        {notice.member ?? copy.all_members} ·{' '}
                        {copy.published_by}: <bdi>{notice.publisher}</bdi>
                        {notice.withdrawn && ` · ${copy.withdrawn}`}
                    </p>
                    <h2
                        className={`font-semibold ${notice.withdrawn ? 'line-through' : ''}`}
                    >
                        <bdi>{notice.title}</bdi>
                    </h2>
                    <p className="whitespace-pre-line">
                        <bdi>{notice.body}</bdi>
                    </p>
                    {!notice.withdrawn && (
                        <Form {...withdraw.form(notice.id)}>
                            <Button variant="outline" className="min-h-12">
                                {copy.withdraw}
                            </Button>
                        </Form>
                    )}
                </article>
            ))}
            <div className="flex gap-2">
                {notices.prev_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={notices.prev_page_url}>
                            {copy.previous}
                        </Link>
                    </Button>
                )}
                {notices.next_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={notices.next_page_url}>{copy.next}</Link>
                    </Button>
                )}
            </div>
        </div>
    );
}
