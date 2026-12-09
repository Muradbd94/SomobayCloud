import { Form, Head, Link } from '@inertiajs/react';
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
        <main className="mx-auto w-full max-w-3xl space-y-4 p-4 sm:p-6">
            <Head title={copy.title} />
            <h1 className="text-2xl font-semibold">{copy.title}</h1>
            <Link
                href={applications()}
                className="inline-flex min-h-12 items-center underline"
            >
                {copy.applications}
            </Link>
            <Form {...index.form()} className="grid gap-2 sm:flex">
                <Input
                    name="q"
                    defaultValue={search}
                    aria-label={copy.placeholder}
                    placeholder={copy.placeholder}
                    maxLength={255}
                    className="min-h-12"
                />
                <Button className="min-h-12">{copy.search}</Button>
            </Form>
            {members.data.length === 0 ? (
                <p>{copy.empty}</p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {members.data.map((member) => (
                        <li key={member.id} className="space-y-1 p-4">
                            <p className="font-medium">
                                {member.nameBn}
                                {member.nameEn && ` · ${member.nameEn}`}
                            </p>
                            <p className="text-sm">
                                <bdi>{member.number}</bdi> ·{' '}
                                <bdi>{member.mobile}</bdi>
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {copy[member.status]}
                            </p>
                            <Link
                                href={show(member.id)}
                                className="inline-flex min-h-12 items-center underline"
                            >
                                {copy.profile}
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
        </main>
    );
}
