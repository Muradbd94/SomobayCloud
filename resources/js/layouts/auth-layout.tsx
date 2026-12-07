import { usePage } from '@inertiajs/react';
import AuthLayoutTemplate from '@/layouts/auth/auth-simple-layout';

export default function AuthLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: React.ReactNode;
}) {
    const { loginCopy } = usePage<{
        loginCopy?: { heading: string; description: string };
    }>().props;

    return (
        <AuthLayoutTemplate
            title={loginCopy?.heading ?? title}
            description={loginCopy?.description ?? description}
        >
            {children}
        </AuthLayoutTemplate>
    );
}
