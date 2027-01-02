import WorkspacePage from '@/components/workspace-page';
import { DataTable } from '@/components/data-table';
import type { DataPage } from '@/components/data-table';
import { Form, Head, router, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogTitle,
    DialogDescription,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import WorkspaceStatus from '@/components/workspace-status';
import { index } from '@/routes/member-account-access';

type Account = {
    id: number;
    name: string;
    memberNumber: string | null;
    suspended: boolean;
    actionUrl: string;
};

type Props = {
    accounts: DataPage<Account>;
    search: string;
    status: string;
    csrfToken: string;
    copy: Record<string, string>;
};

export default function MemberAccountAccess({
    accounts,
    search,
    status,
    csrfToken,
    copy,
}: Props) {
    const { ui } = usePage().props;
    const opener = useRef<HTMLButtonElement | null>(null);
    const [selected, setSelected] = useState<Account | null>(null);
    const [action, setAction] = useState('');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');
    const [result, setResult] = useState<{
        password: string | null;
    }>();

    async function update(event: FormEvent<HTMLFormElement>, account: Account) {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        setProcessing(true);
        setError('');
        setResult(undefined);

        try {
            const response = await fetch(account.actionUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: data,
            });
            if (!response.ok) {
                setError(
                    response.status === 422 ? copy.invalid_state : copy.error,
                );
                return;
            }

            const body = (await response.json()) as {
                temporaryPassword: string | null;
            };
            setResult({
                password: body.temporaryPassword,
            });
            router.reload({ only: ['accounts'] });
        } catch {
            setError(copy.error);
        } finally {
            setProcessing(false);
        }
    }

    function selectAccount(account: Account | null) {
        setSelected(account);
        setAction('');
        setError('');
        setResult(undefined);
    }

    const selectClass = 'min-h-12 w-full rounded-xl border bg-background px-3';

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <Form
                {...index.form()}
                className="grid items-end gap-3 rounded-2xl border bg-card p-4 sm:grid-cols-[minmax(0,1fr)_minmax(10rem,14rem)_auto]"
            >
                <label className="grid min-w-0 gap-1 text-sm">
                    {ui.table_search}
                    <Input
                        name="q"
                        defaultValue={search}
                        maxLength={100}
                        placeholder={copy.search}
                        className="min-h-12"
                    />
                </label>
                <label className="grid min-w-0 gap-1 text-sm">
                    {ui.table_status}
                    <select
                        name="status"
                        defaultValue={status}
                        className={selectClass}
                    >
                        <option value="">{ui.table_all_statuses}</option>
                        <option value="active">{copy.active}</option>
                        <option value="suspended">{copy.suspended}</option>
                    </select>
                </label>
                <Button>{ui.table_apply}</Button>
            </Form>
            <DataTable
                label={copy.title}
                page={accounts}
                rowKey={(account) => account.id}
                empty={copy.empty}
                columns={[
                    {
                        title: ui.table_name,
                        cell: (account) => (
                            <bdi className="font-medium">{account.name}</bdi>
                        ),
                    },
                    {
                        title: ui.table_member_id,
                        cell: (account) => (
                            <bdi>{account.memberNumber ?? '—'}</bdi>
                        ),
                    },
                    {
                        title: ui.table_status,
                        cell: (account) => (
                            <WorkspaceStatus
                                label={
                                    account.suspended
                                        ? copy.suspended
                                        : copy.active
                                }
                                status={
                                    account.suspended ? 'suspended' : 'active'
                                }
                            />
                        ),
                    },
                    {
                        title: ui.table_actions,
                        cell: (account) => (
                            <Button
                                variant="outline"
                                onClick={(event) => {
                                    opener.current = event.currentTarget;
                                    selectAccount(account);
                                }}
                            >
                                {copy.manage}
                            </Button>
                        ),
                    },
                ]}
            />
            <Dialog
                open={selected !== null}
                onOpenChange={(open) => {
                    if (!open && !processing) selectAccount(null);
                }}
            >
                {selected && (
                    <DialogContent
                        className="max-h-[85dvh] overflow-y-auto"
                        onCloseAutoFocus={(event) => {
                            event.preventDefault();
                            opener.current?.focus();
                        }}
                    >
                        <DialogTitle>{copy.manage}</DialogTitle>
                        <DialogDescription>
                            <bdi>{selected.name}</bdi>
                            {selected.memberNumber && (
                                <>
                                    {' '}
                                    · <bdi>{selected.memberNumber}</bdi>
                                </>
                            )}
                        </DialogDescription>
                        {result ? (
                            <div
                                role="status"
                                className="space-y-3 rounded-xl bg-muted p-4"
                            >
                                <p>{copy.updated}</p>
                                {result.password && (
                                    <>
                                        <p>{copy.password}</p>
                                        <code
                                            className="block rounded-lg bg-card p-3 break-all"
                                            dir="ltr"
                                        >
                                            {result.password}
                                        </code>
                                        <p className="text-sm">
                                            {copy.delivery}
                                        </p>
                                    </>
                                )}
                                <Button
                                    variant="outline"
                                    onClick={() => selectAccount(null)}
                                >
                                    {result.password
                                        ? copy.dismiss
                                        : ui.row_cancel}
                                </Button>
                            </div>
                        ) : (
                            <form
                                className="space-y-4"
                                onSubmit={(event) =>
                                    void update(event, selected)
                                }
                            >
                                <label className="grid gap-1 text-sm">
                                    {copy.choose}
                                    <select
                                        name="action"
                                        required
                                        value={action}
                                        onChange={(event) =>
                                            setAction(event.target.value)
                                        }
                                        className={selectClass}
                                    >
                                        <option value="">{copy.choose}</option>
                                        {selected.suspended ? (
                                            <option value="reactivate">
                                                {copy.reactivate}
                                            </option>
                                        ) : (
                                            <>
                                                <option value="recover">
                                                    {copy.recover}
                                                </option>
                                                <option value="suspend">
                                                    {copy.suspend}
                                                </option>
                                            </>
                                        )}
                                    </select>
                                </label>
                                {action && (
                                    <p className="rounded-xl bg-muted p-3 text-sm">
                                        {copy.warning}
                                    </p>
                                )}
                                {(action === 'reactivate' ||
                                    action === 'recover') && (
                                    <label className="flex min-h-12 items-center gap-3 text-sm">
                                        <input
                                            type="checkbox"
                                            name="identity_verified"
                                            value="1"
                                            required
                                            className="size-5 shrink-0 accent-primary"
                                        />
                                        {copy.identity}
                                    </label>
                                )}
                                {error && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {error}
                                    </p>
                                )}
                                <div className="flex flex-wrap justify-end gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={processing}
                                        onClick={() => selectAccount(null)}
                                    >
                                        {ui.row_cancel}
                                    </Button>
                                    <Button
                                        variant={
                                            action === 'suspend'
                                                ? 'destructive'
                                                : 'default'
                                        }
                                        disabled={!action || processing}
                                    >
                                        {copy.apply}
                                    </Button>
                                </div>
                            </form>
                        )}
                    </DialogContent>
                )}
            </Dialog>
        </WorkspacePage>
    );
}
