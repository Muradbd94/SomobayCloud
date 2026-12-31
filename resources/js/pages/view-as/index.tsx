import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { index, start } from '@/routes/view-as';

type Props = {
    copy: Record<string, string>;
    search: string;
    users: {
        data: {
            id: number;
            name: string;
            identifier: string | null;
            eligible: boolean;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    history: {
        target: string;
        reason: string;
        started: string;
        ended: string | null;
    }[];
    actions: {
        target: string;
        method: string;
        route: string;
        status: number;
        at: string;
    }[];
};

export default function ViewAsIndex({
    copy,
    search,
    users,
    history,
    actions,
}: Props) {
    return (
        <div className="mx-auto w-full max-w-3xl space-y-5 p-4 sm:p-7">
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="text-muted-foreground">{copy.intro}</p>
            <Form {...index.form()} className="flex flex-wrap items-end gap-2">
                <label className="grid flex-1 gap-1">
                    {copy.search}
                    <Input
                        name="search"
                        defaultValue={search}
                        className="min-h-12"
                    />
                </label>
                <Button className="min-h-12">{copy.find}</Button>
            </Form>
            {users.data.length === 0 && <p>{copy.empty}</p>}
            <ul className="space-y-2">
                {users.data.map((user) => (
                    <li
                        key={user.id}
                        className="space-y-2 rounded-2xl border bg-card p-4"
                    >
                        <p className="font-semibold">
                            <bdi>{user.name}</bdi>
                            {user.identifier !== null && (
                                <span className="font-normal text-muted-foreground">
                                    {' · '}
                                    <bdi>{user.identifier}</bdi>
                                </span>
                            )}
                        </p>
                        {user.eligible ? (
                            <Form
                                {...start.form(user.id)}
                                className="flex flex-wrap items-end gap-2"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <label className="grid flex-1 gap-1">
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
                                            {copy.start}
                                        </Button>
                                        <InputError
                                            className="w-full"
                                            message={errors.reason}
                                        />
                                    </>
                                )}
                            </Form>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                {copy.not_eligible}
                            </p>
                        )}
                    </li>
                ))}
            </ul>
            <div className="flex gap-2">
                {users.prev_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={users.prev_page_url}>{copy.previous}</Link>
                    </Button>
                )}
                {users.next_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={users.next_page_url}>{copy.next}</Link>
                    </Button>
                )}
            </div>
            {history.length > 0 && (
                <section className="space-y-2">
                    <h2 className="font-semibold">{copy.history}</h2>
                    <ul className="divide-y rounded-2xl border bg-card text-sm">
                        {history.map((item, i) => (
                            <li key={i} className="p-3">
                                <bdi>{item.target}</bdi> ·{' '}
                                <bdi>{item.reason}</bdi> · {item.started} ·{' '}
                                {item.ended === null ? copy.active : copy.ended}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            {actions.length > 0 && (
                <section className="space-y-2">
                    <h2 className="font-semibold">{copy.actions}</h2>
                    <ul className="divide-y rounded-2xl border bg-card text-sm">
                        {actions.map((action, i) => (
                            <li key={i} className="p-3">
                                <bdi>{action.target}</bdi> · {action.method}{' '}
                                <bdi>{action.route}</bdi> · {action.status} ·{' '}
                                {action.at}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </div>
    );
}
