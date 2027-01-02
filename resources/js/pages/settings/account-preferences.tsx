import RowSerial from '@/components/row-serial';
import { Form, Head, Link } from '@inertiajs/react';
import LanguageSwitcher from '@/components/language-switcher';
import { Button } from '@/components/ui/button';
import {
    locale as saveLocale,
    passwordConfirmation,
} from '@/routes/account-preferences';

type Props = {
    copy: Record<string, string>;
    locale: 'bn' | 'en';
    dateStyle: 'short' | 'medium' | 'long';
    csrfToken: string;
    requirePasswordReconfirmation: boolean;
    history: {
        data: {
            id: number;
            occurredAt: string;
            network: string | null;
            viaRemember: boolean;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function AccountPreferences({
    copy,
    locale,
    dateStyle,
    csrfToken,
    requirePasswordReconfirmation,
    history,
}: Props) {
    const formatTime = new Intl.DateTimeFormat(locale, {
        dateStyle,
        timeStyle: 'short',
        timeZone: 'Asia/Dhaka',
    });
    const alternate = locale === 'bn' ? 'en' : 'bn';

    return (
        <>
            <Head title={copy.title} />
            <section className="space-y-3">
                <h1 className="text-lg font-semibold">{copy.language}</h1>
                <p className="text-sm text-muted-foreground">
                    {copy.language_help}
                </p>
                <LanguageSwitcher
                    action={saveLocale(alternate).url}
                    csrfToken={csrfToken}
                    locale={locale}
                />
            </section>
            <section className="space-y-3">
                <h2 className="text-lg font-semibold">{copy.reconfirmation}</h2>
                <p
                    id="reconfirmation-help"
                    className="text-sm text-muted-foreground"
                >
                    {copy.reconfirmation_help}
                </p>
                <Form {...passwordConfirmation.form()}>
                    {({ processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="require_reconfirmation"
                                value={
                                    requirePasswordReconfirmation ? '0' : '1'
                                }
                            />
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={processing}
                                aria-describedby="reconfirmation-help"
                            >
                                {requirePasswordReconfirmation
                                    ? copy.reuse_login_password
                                    : copy.require_separate_confirmation}
                            </Button>
                        </>
                    )}
                </Form>
            </section>
            <section className="space-y-3">
                <h2 className="text-lg font-semibold">{copy.history}</h2>
                <p className="text-sm text-muted-foreground">
                    {copy.history_help}
                </p>
                {history.data.length === 0 ? (
                    <p className="text-sm">{copy.empty}</p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {history.data.map((entry, rowIndex) => (
                            <li
                                key={entry.id}
                                className="space-y-1 px-4 py-3 text-sm"
                            >
                                <RowSerial number={rowIndex + 1} />
                                <time
                                    className="font-medium"
                                    dateTime={entry.occurredAt}
                                >
                                    {formatTime.format(
                                        new Date(entry.occurredAt),
                                    )}
                                </time>
                                <p className="text-muted-foreground">
                                    {entry.viaRemember
                                        ? copy.remembered
                                        : copy.standard}
                                    {entry.network && (
                                        <>
                                            {' '}
                                            · <bdi>{entry.network}</bdi>
                                        </>
                                    )}
                                </p>
                            </li>
                        ))}
                    </ul>
                )}
                <div className="flex gap-4">
                    {history.prev_page_url && (
                        <Link
                            href={history.prev_page_url}
                            className="inline-flex min-h-12 items-center underline"
                        >
                            {copy.previous}
                        </Link>
                    )}
                    {history.next_page_url && (
                        <Link
                            href={history.next_page_url}
                            className="inline-flex min-h-12 items-center underline"
                        >
                            {copy.next}
                        </Link>
                    )}
                </div>
            </section>
        </>
    );
}
