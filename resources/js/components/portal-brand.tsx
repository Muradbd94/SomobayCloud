import { Link } from '@inertiajs/react';
import { Sprout } from 'lucide-react';
import { home } from '@/routes';

export default function PortalBrand({
    name,
    logoUrl,
}: {
    name: string;
    logoUrl?: string | null;
}) {
    return (
        <Link
            href={home()}
            className="inline-flex min-h-12 min-w-0 items-center gap-3 rounded-lg font-semibold focus-visible:outline-2 focus-visible:outline-ring"
        >
            <span className="grid size-11 shrink-0 place-items-center overflow-hidden rounded-xl bg-primary text-primary-foreground">
                {logoUrl ? (
                    <img
                        src={logoUrl}
                        alt=""
                        className="size-full bg-white object-contain p-1"
                    />
                ) : (
                    <Sprout className="size-6" aria-hidden />
                )}
            </span>
            <span className="leading-snug">{name}</span>
        </Link>
    );
}
