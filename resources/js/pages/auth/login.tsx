import { Form, Head, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { help } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';
/* @chisel-passkeys */
import PasskeyVerify from '@/components/passkey-verify';
/* @end-chisel-passkeys */

type Props = {
    status?: string;
    canResetPassword: boolean;
    loginCopy: {
        submit: string;
        identifier: string;
        password: string;
        forgot: string;
        remember: string;
        passkey: string;
        passkeyLoading: string;
        passkeySeparator: string;
        showPassword: string;
        hidePassword: string;
    };
};

export default function Login({ status, canResetPassword, loginCopy }: Props) {
    const { ui } = usePage().props;

    return (
        <>
            <Head title={loginCopy.submit} />

            {/* @chisel-passkeys */}
            <PasskeyVerify
                label={loginCopy.passkey}
                loadingLabel={loginCopy.passkeyLoading}
                separator={loginCopy.passkeySeparator}
            />
            {/* @end-chisel-passkeys */}

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    {loginCopy.identifier}
                                </Label>
                                <Input
                                    id="email"
                                    className="min-h-12"
                                    type="text"
                                    name="email"
                                    required
                                    autoFocus
                                    tabIndex={1}
                                    autoComplete="username"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <div className="flex items-center">
                                    <Label htmlFor="password">
                                        {loginCopy.password}
                                    </Label>
                                    {canResetPassword && (
                                        <TextLink
                                            href={request()}
                                            className="ml-auto text-sm"
                                            tabIndex={5}
                                        >
                                            {loginCopy.forgot}
                                        </TextLink>
                                    )}
                                </div>
                                <PasswordInput
                                    id="password"
                                    className="min-h-12"
                                    name="password"
                                    required
                                    tabIndex={2}
                                    autoComplete="current-password"
                                    placeholder={loginCopy.password}
                                    showLabel={loginCopy.showPassword}
                                    hideLabel={loginCopy.hidePassword}
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="flex items-center space-x-3">
                                <Checkbox
                                    id="remember"
                                    name="remember"
                                    tabIndex={3}
                                />
                                <Label htmlFor="remember">
                                    {loginCopy.remember}
                                </Label>
                            </div>

                            <Button
                                type="submit"
                                className="min-h-12 w-full rounded-xl"
                                tabIndex={4}
                                disabled={processing}
                                data-test="login-button"
                            >
                                {processing && <Spinner />}
                                {loginCopy.submit}
                            </Button>
                        </div>
                    </>
                )}
            </Form>

            <a
                href={help().url}
                className="inline-flex min-h-12 items-center justify-center text-sm font-medium text-primary underline underline-offset-4"
            >
                {ui.help}
            </a>

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    {status}
                </div>
            )}
        </>
    );
}
