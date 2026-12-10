import { usePage } from '@inertiajs/react';

import { Sprout } from 'lucide-react';

export default function AppLogo() {
    const { societyBrand } = usePage().props;

    return (
        <>
            <div className="flex aspect-square size-8 shrink-0 items-center justify-center overflow-hidden rounded-md bg-sidebar-primary text-sidebar-primary-foreground">
                {societyBrand.logoUrl ? (
                    <img
                        src={societyBrand.logoUrl}
                        className="size-full bg-white object-contain p-0.5"
                        alt=""
                    />
                ) : (
                    <Sprout className="size-5" aria-hidden />
                )}
            </div>
            <div className="ml-1 grid min-w-0 flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    {societyBrand.name}
                </span>
            </div>
        </>
    );
}
