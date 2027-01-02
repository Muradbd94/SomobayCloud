import WorkspacePage from '@/components/workspace-page';
import { Head } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { store } from '@/routes/account-provision';

type Props = {
    copy: Record<string, string>;
    csrfToken: string;
    roles: { id: number; name: string }[];
};

const fields = [
    { name: 'name', type: 'text', autoComplete: 'off' },
    { name: 'email', type: 'email', autoComplete: 'off' },
    { name: 'mobile', type: 'tel', autoComplete: 'off' },
    { name: 'member_number', type: 'text', autoComplete: 'off' },
] as const;

export default function ProvisionAccount({ copy, csrfToken, roles }: Props) {
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string[]>>({});
    const [error, setError] = useState('');
    const [password, setPassword] = useState('');

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const form = event.currentTarget;
        setProcessing(true);
        setErrors({});
        setError('');
        setPassword('');

        try {
            const response = await fetch(store().url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: new FormData(form),
            });
            if (response.status === 422) {
                const body = (await response.json()) as {
                    errors: Record<string, string[]>;
                };
                setErrors(body.errors);
                return;
            }
            if (!response.ok) {
                setError(copy.retry);
                return;
            }

            const body = (await response.json()) as {
                temporaryPassword: string;
            };
            setPassword(body.temporaryPassword);
            form.reset();
        } catch {
            setError(copy.retry);
        } finally {
            setProcessing(false);
        }
    }

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <h1 className="text-2xl font-semibold">{copy.title}</h1>
            {error && (
                <p role="alert" className="text-destructive">
                    {error}
                </p>
            )}
            {password && (
                <section
                    role="status"
                    className="space-y-2 rounded-lg border p-4"
                >
                    <p>{copy.created}</p>
                    <p>
                        {copy.temporary_password}: <code>{password}</code>
                    </p>
                    <p className="text-sm">{copy.delivery}</p>
                    <Button variant="outline" onClick={() => setPassword('')}>
                        {copy.hide}
                    </Button>
                </section>
            )}
            <form
                className="grid items-start gap-x-4 gap-y-3 @lg:grid-cols-2 @4xl:grid-cols-3"
                onSubmit={(event) => void submit(event)}
            >
                {fields.map(({ name, type, autoComplete }) => (
                    <label
                        key={name}
                        className="grid min-w-0 content-start gap-1 text-sm"
                    >
                        {copy[name]}
                        <Input
                            name={name}
                            type={type}
                            autoComplete={autoComplete}
                            required={name === 'name'}
                            className="min-h-12"
                        />
                        <InputError message={errors[name]?.[0]} />
                    </label>
                ))}
                <p className="col-span-full text-sm text-muted-foreground">
                    {copy.identifier_help}
                </p>
                <InputError
                    className="col-span-full"
                    message={errors.identity?.[0]}
                />
                <label className="grid min-w-0 content-start gap-1 text-sm">
                    {copy.role}
                    <select
                        name="role_id"
                        required
                        defaultValue=""
                        className="min-h-12 rounded-md border bg-background px-3"
                    >
                        <option value="" disabled>
                            {copy.role}
                        </option>
                        {roles.map((role) => (
                            <option value={role.id} key={role.id}>
                                {role.name}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.role_id?.[0]} />
                </label>
                <label className="col-span-full flex min-h-12 items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        name="identity_verified"
                        value="1"
                        required
                    />
                    {copy.identity_verified}
                </label>
                <InputError
                    className="col-span-full"
                    message={errors.identity_verified?.[0]}
                />
                <Button
                    className="col-span-full min-h-12 justify-self-start"
                    disabled={processing}
                >
                    {copy.create}
                </Button>
            </form>
        </WorkspacePage>
    );
}
