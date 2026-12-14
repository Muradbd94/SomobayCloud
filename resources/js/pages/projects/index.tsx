import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { store } from '@/routes/investment-projects';

type Props = {
    copy: Record<string, string>;
    projects: {
        data: { id: number; name: string }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function Projects({ copy, projects }: Props) {
    return (
        <div className="mx-auto w-full max-w-4xl space-y-5 p-4 sm:p-7">
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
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
            {projects.data.length === 0 ? (
                <p className="rounded-2xl border bg-card p-4 text-muted-foreground">
                    {copy.empty}
                </p>
            ) : (
                <ul className="divide-y rounded-2xl border bg-card">
                    {projects.data.map(({ id, name }) => (
                        <li key={id} className="p-4 font-medium break-words">
                            <bdi>{name}</bdi>
                        </li>
                    ))}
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
        </div>
    );
}
