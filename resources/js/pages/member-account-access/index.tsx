import { Head, Link, router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';

type Account = {
    id: number;
    name: string;
    memberNumber: string | null;
    suspended: boolean;
    actionUrl: string;
};

type Props = {
    accounts: {
        data: Account[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    csrfToken: string;
    copy: Record<string, string>;
};

export default function MemberAccountAccess({
    accounts,
    csrfToken,
    copy,
}: Props) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');
    const [result, setResult] = useState<{
        account: string;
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
                account: account.name,
                password: body.temporaryPassword,
            });
            router.reload({ only: ['accounts'] });
        } catch {
            setError(copy.error);
        } finally {
            setProcessing(false);
        }
    }

    return (
        <div className="mx-auto w-full max-w-3xl space-y-4 p-4 sm:p-6">
            <Head title={copy.title} />
            <h1 className="text-2xl font-semibold">{copy.title}</h1>
            <p className="text-sm text-muted-foreground">{copy.warning}</p>
            {error && (
                <p role="alert" className="text-destructive">
                    {error}
                </p>
            )}
            {result && (
                <section role="status" className="rounded-lg border p-4">
                    <p>
                        {result.account} — {copy.updated}
                    </p>
                    {result.password && (
                        <>
                            <p className="mt-2">
                                {copy.password}: <code>{result.password}</code>
                            </p>
                            <p className="my-2 text-sm">{copy.delivery}</p>
                            <Button
                                variant="outline"
                                onClick={() => setResult(undefined)}
                            >
                                {copy.dismiss}
                            </Button>
                        </>
                    )}
                </section>
            )}
            {accounts.data.length === 0 && <p>{copy.empty}</p>}
            {accounts.data.map((account) => (
                <form
                    key={account.id}
                    className="space-y-3 rounded-lg border p-4"
                    onSubmit={(event) => void update(event, account)}
                >
                    <div>
                        <h2 className="font-medium">{account.name}</h2>
                        <p className="text-sm text-muted-foreground">
                            {account.memberNumber &&
                                `${account.memberNumber} · `}
                            {account.suspended ? copy.suspended : copy.active}
                        </p>
                    </div>
                    <select
                        name="action"
                        required
                        aria-label={copy.choose}
                        className="min-h-12 w-full rounded-md border bg-background px-3"
                    >
                        <option value="">{copy.choose}</option>
                        {account.suspended ? (
                            <option value="reactivate">
                                {copy.reactivate}
                            </option>
                        ) : (
                            <>
                                <option value="recover">{copy.recover}</option>
                                <option value="suspend">{copy.suspend}</option>
                            </>
                        )}
                    </select>
                    <label className="flex min-h-12 items-center gap-2">
                        <input
                            type="checkbox"
                            name="identity_verified"
                            value="1"
                            required
                        />
                        {copy.identity}
                    </label>
                    <Button className="min-h-12" disabled={processing}>
                        {copy.apply}
                    </Button>
                </form>
            ))}
            <div className="flex gap-4">
                {accounts.prev_page_url && (
                    <Link
                        href={accounts.prev_page_url}
                        className="inline-flex min-h-12 items-center underline"
                    >
                        {copy.previous}
                    </Link>
                )}
                {accounts.next_page_url && (
                    <Link
                        href={accounts.next_page_url}
                        className="inline-flex min-h-12 items-center underline"
                    >
                        {copy.next}
                    </Link>
                )}
            </div>
        </div>
    );
}
