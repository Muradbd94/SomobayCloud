import { Languages } from 'lucide-react';
import { Button } from '@/components/ui/button';

export default function LanguageSwitcher({
    action,
    csrfToken,
    locale,
    stayOnPage = false,
    compact = false,
}: {
    action: string;
    csrfToken: string;
    locale: string;
    stayOnPage?: boolean;
    compact?: boolean;
}) {
    const alternate = locale === 'bn' ? 'en' : 'bn';
    const label = alternate === 'en' ? 'English' : 'বাংলা';

    return (
        <form action={action} method="post" className="shrink-0">
            <input name="_token" type="hidden" value={csrfToken} />
            {stayOnPage && (
                <input name="stay_on_page" type="hidden" value="1" />
            )}
            <Button
                type="submit"
                variant="outline"
                className="min-h-12 min-w-12 rounded-xl"
                title={label}
                aria-label={label}
                lang={alternate}
            >
                <Languages className="size-4" aria-hidden />
                {!compact && label}
            </Button>
        </form>
    );
}
