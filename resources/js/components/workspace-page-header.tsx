import type { ReactNode } from 'react';

export default function WorkspacePageHeader({
    title,
    description,
    back,
    action,
}: {
    title: string;
    description?: string;
    back?: ReactNode;
    action?: ReactNode;
}) {
    return (
        <header className="flex flex-col gap-3 border-b pb-4 sm:flex-row sm:items-center sm:justify-between">
            <div className="min-w-0 space-y-1">
                {back}
                <h1 className="text-2xl leading-snug font-semibold break-words sm:text-3xl">
                    {title}
                </h1>
                {description && (
                    <p className="max-w-prose text-sm text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {action && <div className="shrink-0">{action}</div>}
        </header>
    );
}
