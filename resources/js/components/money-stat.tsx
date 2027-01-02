import type { ReactNode } from 'react';

export default function MoneyStat({
    label,
    value,
    caption,
}: {
    label: string;
    value: ReactNode;
    caption?: string;
}) {
    return (
        <div className="min-w-0 rounded-2xl border bg-card p-3 sm:p-4">
            <dt className="text-sm leading-snug font-medium text-muted-foreground">
                {label}
            </dt>
            <dd className="mt-1 text-lg font-semibold wrap-anywhere tabular-nums">
                {value}
            </dd>
            {caption && (
                <dd className="mt-1 text-xs text-muted-foreground">
                    {caption}
                </dd>
            )}
        </div>
    );
}
