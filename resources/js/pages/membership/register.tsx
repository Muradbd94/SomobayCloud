import { Form, Head, Link } from '@inertiajs/react';
import { ArrowUpRight, Search, UserRound } from 'lucide-react';
import WorkspacePageHeader from '@/components/workspace-page-header';
import WorkspaceStatus from '@/components/workspace-status';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index, show } from '@/routes/member-register';
import { index as applications } from '@/routes/membership-applications';

type Props = {
    copy: Record<string, string>;
    search: string;
    members: {
        data: {
            id: number;
            number: string;
            status: string;
            nameBn: string;
            nameEn: string | null;
            mobile: string;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function MemberRegister({ copy, search, members }: Props) {
    return (
        <div className="mx-auto w-full max-w-6xl space-y-5 p-4 sm:p-7">
            <Head title={copy.title} />
            <WorkspacePageHeader
                title={copy.title}
                action={
                    <Button variant="outline" asChild>
                        <Link href={applications()}>{copy.applications}</Link>
                    </Button>
                }
            />
            <Form
                {...index.form()}
                className="grid gap-2 rounded-2xl border bg-card p-3 shadow-xs sm:grid-cols-[minmax(0,1fr)_auto]"
            >
                <Input
                    name="q"
                    defaultValue={search}
                    aria-label={copy.placeholder}
                    placeholder={copy.placeholder}
                    maxLength={255}
                    className="min-h-12"
                />
                <Button className="min-h-12">
                    <Search aria-hidden />
                    {copy.search}
                </Button>
            </Form>
            {members.data.length === 0 ? (
                <p className="rounded-2xl border bg-card p-6 text-muted-foreground">
                    {copy.empty}
                </p>
            ) : (
                <ul className="grid gap-3 sm:grid-cols-2">
                    {members.data.map((member) => (
                        <li
                            key={member.id}
                            className="min-w-0 space-y-2 rounded-2xl border bg-card p-4 shadow-xs"
                        >
                            <div className="flex min-w-0 items-center gap-3">
                                <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-accent text-primary">
                                    <UserRound aria-hidden className="size-5" />
                                </span>
                                <p className="min-w-0 font-semibold break-words">
                                    {member.nameBn}
                                    {member.nameEn && ` · ${member.nameEn}`}
                                </p>
                            </div>
                            <p className="text-sm text-muted-foreground tabular-nums">
                                <bdi>{member.number}</bdi> ·{' '}
                                <bdi>{member.mobile}</bdi>
                            </p>
                            <div>
                                <WorkspaceStatus
                                    label={copy[member.status] ?? member.status}
                                    status={member.status}
                                />
                            </div>
                            <Link
                                href={show(member.id)}
                                className="inline-flex min-h-12 items-center underline"
                            >
                                {copy.profile}
                                <ArrowUpRight
                                    className="ml-2 size-4"
                                    aria-hidden
                                />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
            <div className="flex gap-4">
                {members.prev_page_url && (
                    <Link
                        href={members.prev_page_url}
                        className="inline-flex min-h-12 items-center underline"
                    >
                        {copy.previous}
                    </Link>
                )}
                {members.next_page_url && (
                    <Link
                        href={members.next_page_url}
                        className="inline-flex min-h-12 items-center underline"
                    >
                        {copy.next}
                    </Link>
                )}
            </div>
        </div>
    );
}
