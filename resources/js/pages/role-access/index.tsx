import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { rolePermission, userRole } from '@/routes/role-access';

type Permission = { id: number; code: string };
type Role = { id: number; name: string; permissions: Permission[] };
type Account = {
    id: number;
    name: string;
    identifier: string | null;
    roles: string[];
};
type Props = {
    accounts: {
        data: Account[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    roles: Role[];
    permissions: Permission[];
    copy: Record<string, string>;
};

function Choice({
    name,
    label,
    options,
    error,
}: {
    name: string;
    label: string;
    options: { value: string | number; label: string }[];
    error?: string;
}) {
    return (
        <label className="grid gap-1 text-sm">
            {label}
            <select
                name={name}
                required
                defaultValue=""
                className="min-h-12 w-full rounded-md border bg-background px-3"
            >
                <option value="" disabled>
                    {label}
                </option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
            <InputError message={error} />
        </label>
    );
}

export default function RoleAccess({
    accounts,
    roles,
    permissions,
    copy,
}: Props) {
    const roleOptions = roles.map((role) => ({
        value: role.id,
        label: role.name,
    }));
    const changes = [
        { value: '1', label: copy.grant },
        { value: '0', label: copy.revoke },
    ];

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <h1 className="text-2xl font-semibold">{copy.title}</h1>
            <div className="grid gap-6 md:grid-cols-2">
                <section className="space-y-4 rounded-lg border p-4">
                    <h2 className="text-lg font-medium">
                        {copy.account_roles}
                    </h2>
                    <Form
                        {...userRole.form()}
                        resetOnSuccess
                        className="grid gap-3"
                    >
                        {({ errors, processing }) => (
                            <>
                                <Choice
                                    name="subject_id"
                                    label={copy.account}
                                    error={errors.subject_id}
                                    options={accounts.data.map((account) => ({
                                        value: account.id,
                                        label: account.identifier
                                            ? `${account.name} (${account.identifier})`
                                            : account.name,
                                    }))}
                                />
                                <Choice
                                    name="role_id"
                                    label={copy.role}
                                    error={errors.role_id}
                                    options={roleOptions}
                                />
                                <Choice
                                    name="granted"
                                    label={copy.change}
                                    error={errors.granted}
                                    options={changes}
                                />
                                <Button
                                    className="min-h-12"
                                    disabled={processing}
                                >
                                    {copy.save}
                                </Button>
                            </>
                        )}
                    </Form>
                    <ul className="divide-y text-sm">
                        {accounts.data.map((account, rowIndex) => (
                            <li key={account.id} className="py-2">
                                <RowSerial number={rowIndex + 1} />
                                <p className="font-medium">{account.name}</p>
                                <p className="text-muted-foreground">
                                    {account.roles.join(', ') ||
                                        copy.unassigned}
                                </p>
                            </li>
                        ))}
                    </ul>
                    <div className="flex gap-4">
                        {accounts.prev_page_url && (
                            <Link
                                className="inline-flex min-h-12 items-center underline"
                                href={accounts.prev_page_url}
                            >
                                {copy.previous}
                            </Link>
                        )}
                        {accounts.next_page_url && (
                            <Link
                                className="inline-flex min-h-12 items-center underline"
                                href={accounts.next_page_url}
                            >
                                {copy.next}
                            </Link>
                        )}
                    </div>
                </section>
                <section className="space-y-4 rounded-lg border p-4">
                    <h2 className="text-lg font-medium">
                        {copy.role_permissions}
                    </h2>
                    <Form
                        {...rolePermission.form()}
                        resetOnSuccess
                        className="grid gap-3"
                    >
                        {({ errors, processing }) => (
                            <>
                                <Choice
                                    name="role_id"
                                    label={copy.role}
                                    error={errors.role_id}
                                    options={roleOptions}
                                />
                                <Choice
                                    name="permission_id"
                                    label={copy.permission}
                                    error={errors.permission_id}
                                    options={permissions.map((permission) => ({
                                        value: permission.id,
                                        label: permission.code,
                                    }))}
                                />
                                <Choice
                                    name="granted"
                                    label={copy.change}
                                    error={errors.granted}
                                    options={changes}
                                />
                                <Button
                                    className="min-h-12"
                                    disabled={processing}
                                >
                                    {copy.save}
                                </Button>
                            </>
                        )}
                    </Form>
                    <ul className="divide-y text-sm">
                        {roles.map((role, rowIndex) => (
                            <li key={role.id} className="py-2">
                                <RowSerial number={rowIndex + 1} />
                                <p className="font-medium">{role.name}</p>
                                <p className="text-muted-foreground">
                                    {role.permissions
                                        .map(({ code }) => code)
                                        .join(', ') || copy.unassigned}
                                </p>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </WorkspacePage>
    );
}
