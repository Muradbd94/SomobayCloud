import { Inbox } from 'lucide-react';
import type { ReactNode } from 'react';

export default function EmptyState({
    message,
    action,
}: {
    message: string;
    action?: ReactNode;
}) {
    return (
        <div className="grid justify-items-center gap-3 p-6 text-center">
            <span className="grid size-10 place-items-center rounded-xl bg-muted text-muted-foreground">
                <Inbox className="size-5" aria-hidden />
            </span>
            <p className="text-sm text-muted-foreground">{message}</p>
            {action}
        </div>
    );
}
