import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { logout } from '@/routes';
import { update } from '@/routes/first-password';

type Props = {
    copy: {
        title: string;
        description: string;
        current: string;
        new: string;
        confirm: string;
        submit: string;
        logout: string;
        show: string;
        hide: string;
    };
    passwordRules: string;
};

export default function FirstPassword({ copy, passwordRules }: Props) {
    const fields = [
        { name: 'current_password', label: copy.current },
        { name: 'password', label: copy.new },
        { name: 'password_confirmation', label: copy.confirm },
    ] as const;

    return (
        <>
            <Head title={copy.title} />
            <div>
                <h1 className="text-xl font-medium">{copy.title}</h1>
                <p className="mt-2 text-sm text-muted-foreground">
                    {copy.description}
                </p>
            </div>
            <Form
                {...update.form()}
                resetOnError={fields.map(({ name }) => name)}
            >
                {({ processing, errors }) => (
                    <div className="space-y-4">
                        {fields.map(({ name, label }) => (
                            <div className="grid gap-2" key={name}>
                                <Label htmlFor={name}>{label}</Label>
                                <PasswordInput
                                    id={name}
                                    name={name}
                                    required
                                    className="min-h-12"
                                    autoComplete={
                                        name === 'current_password'
                                            ? 'current-password'
                                            : 'new-password'
                                    }
                                    passwordrules={
                                        name === 'password'
                                            ? passwordRules
                                            : undefined
                                    }
                                    showLabel={copy.show}
                                    hideLabel={copy.hide}
                                />
                                <InputError message={errors[name]} />
                            </div>
                        ))}
                        <Button
                            className="min-h-12 w-full"
                            disabled={processing}
                        >
                            {copy.submit}
                        </Button>
                    </div>
                )}
            </Form>
            <Link href={logout()} as="button" className="min-h-12 underline">
                {copy.logout}
            </Link>
        </>
    );
}
