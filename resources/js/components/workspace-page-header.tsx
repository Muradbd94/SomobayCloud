import type { ReactNode } from 'react';

export default function WorkspacePageHeader({
    title,
    action,
}: {
    title: string;
    action?: ReactNode;
}) {
    return (
        <header className="flex flex-col gap-3 border-b pb-4 sm:flex-row sm:items-center sm:justify-between">
            <h1 className="text-2xl leading-snug font-semibold break-words sm:text-3xl">
                {title}
            </h1>
            {action && <div className="shrink-0">{action}</div>}
        </header>
    );
}
