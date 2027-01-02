import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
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
            roles: string[];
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
    const [open, setOpen] = useState(true);
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const selected = users.data.find((user) => user.id === selectedId);

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <Dialog
                open={open}
                onOpenChange={(next) => {
                    setOpen(next);
                    setSelectedId(null);
                }}
            >
                <DialogTrigger asChild>
                    <Button className="min-h-12">{copy.title}</Button>
                </DialogTrigger>
                <DialogContent className="flex max-h-[85dvh] flex-col overflow-hidden rounded-2xl p-0 sm:max-w-xl">
                    <div className="space-y-2 border-b px-5 py-5 pe-12">
                        <DialogTitle>{copy.title}</DialogTitle>
                        <DialogDescription>{copy.intro}</DialogDescription>
                    </div>
                    <Form
                        {...index.form()}
                        onSuccess={() => setSelectedId(null)}
                        className="flex gap-2 px-5"
                    >
                        <label className="relative min-w-0 flex-1">
                            <span className="sr-only">{copy.search}</span>
                            <Search
                                aria-hidden="true"
                                className="pointer-events-none absolute start-3 top-4 size-4 text-muted-foreground"
                            />
                            <Input
                                name="search"
                                defaultValue={search}
                                placeholder={copy.search}
                                className="min-h-12 ps-9"
                            />
                        </label>
                        <Button variant="outline" className="min-h-12">
                            {copy.find}
                        </Button>
                    </Form>
                    <div className="min-h-0 overflow-y-auto px-3 pb-3">
                        {users.data.length === 0 && (
                            <p className="px-2 py-4 text-sm">{copy.empty}</p>
                        )}
                        <ul className="space-y-1">
                            {users.data.map((user, rowIndex) => (
                                <li key={user.id}>
                                    <button
                                        type="button"
                                        disabled={!user.eligible}
                                        aria-expanded={selected?.id === user.id}
                                        onClick={() =>
                                            setSelectedId(
                                                selected?.id === user.id
                                                    ? null
                                                    : user.id,
                                            )
                                        }
                                        className="flex min-h-12 w-full items-center gap-3 rounded-xl px-2 py-2 text-start hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-60 aria-expanded:bg-accent"
                                    >
                                        <RowSerial number={rowIndex + 1} />
                                        <span
                                            aria-hidden="true"
                                            className="grid size-9 shrink-0 place-items-center rounded-full bg-primary/10 text-sm font-semibold text-primary"
                                        >
                                            {Array.from(
                                                user.name.trim(),
                                            )[0]?.toLocaleUpperCase()}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <bdi className="block truncate text-sm font-semibold">
                                                {user.name}
                                            </bdi>
                                            <bdi className="block truncate text-xs text-muted-foreground">
                                                {user.identifier}
                                            </bdi>
                                        </span>
                                        <span className="flex max-w-[45%] flex-wrap justify-end gap-1 text-xs">
                                            {user.eligible ? (
                                                user.roles.map((role) => (
                                                    <bdi
                                                        key={role}
                                                        className="rounded-full bg-muted px-2 py-1"
                                                    >
                                                        {role}
                                                    </bdi>
                                                ))
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    {copy.not_eligible}
                                                </span>
                                            )}
                                        </span>
                                    </button>
                                    {selected?.id === user.id && (
                                        <Form
                                            {...start.form(user.id)}
                                            className="m-2 flex flex-wrap items-end gap-2 rounded-xl border bg-card p-3"
                                        >
                                            {({ errors, processing }) => (
                                                <>
                                                    <label className="grid min-w-36 flex-1 gap-1 text-sm">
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
                                    )}
                                </li>
                            ))}
                        </ul>
                        <div className="mt-2 flex gap-2">
                            {users.prev_page_url && (
                                <Button variant="outline" asChild>
                                    <Link
                                        href={users.prev_page_url}
                                        onSuccess={() => setSelectedId(null)}
                                    >
                                        {copy.previous}
                                    </Link>
                                </Button>
                            )}
                            {users.next_page_url && (
                                <Button variant="outline" asChild>
                                    <Link
                                        href={users.next_page_url}
                                        onSuccess={() => setSelectedId(null)}
                                    >
                                        {copy.next}
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </div>
                </DialogContent>
            </Dialog>
            {history.length > 0 && (
                <section className="space-y-2">
                    <h2 className="font-semibold">{copy.history}</h2>
                    <ul className="divide-y rounded-2xl border bg-card text-sm">
                        {history.map((item, i) => (
                            <li key={i} className="p-3">
                                <RowSerial number={i + 1} />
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
                                <RowSerial number={i + 1} />
                                <bdi>{action.target}</bdi> · {action.method}{' '}
                                <bdi>{action.route}</bdi> · {action.status} ·{' '}
                                {action.at}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </WorkspacePage>
    );
}
