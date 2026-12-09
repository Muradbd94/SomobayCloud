import { Head, Link, usePage } from '@inertiajs/react';
import { dashboard, login } from '@/routes';

type Props = {
    title: string;
    logoUrl: string | null;
    signIn: string;
    dashboardLabel: string;
    locale: string;
    localeAction: string;
    csrfToken: string;
};

export default function Welcome({
    title,
    logoUrl,
    signIn,
    dashboardLabel,
    locale,
    localeAction,
    csrfToken,
}: Props) {
    const { auth } = usePage().props;

    return (
        <main className="grid min-h-svh place-items-center bg-[#f5f7f6] p-6 text-[#17251c]">
            <Head title={title} />
            <section className="w-full max-w-lg rounded-2xl border border-[#e2e8f0] bg-white p-6 sm:p-10">
                {logoUrl && (
                    <img
                        src={logoUrl}
                        alt=""
                        width={96}
                        height={96}
                        className="mb-4 size-24 object-contain"
                    />
                )}
                <h1 className="mb-6 text-2xl leading-snug font-semibold">
                    {title}
                </h1>
                <Link
                    className="inline-flex min-h-12 items-center rounded-xl bg-[#07583c] px-5 font-medium text-white"
                    href={auth.user ? dashboard() : login()}
                >
                    {auth.user ? dashboardLabel : signIn}
                </Link>
                <form action={localeAction} method="post" className="mt-3">
                    <input type="hidden" name="_token" value={csrfToken} />
                    <button
                        type="submit"
                        className="min-h-12 cursor-pointer rounded-xl px-5 font-medium text-[#07583c] underline"
                        lang={locale === 'bn' ? 'en' : 'bn'}
                    >
                        {locale === 'bn' ? 'English' : 'বাংলা'}
                    </button>
                </form>
            </section>
        </main>
    );
}
