import { cn } from '@/lib/utils';

export default function WorkspaceStatus({
    label,
    status,
}: {
    label: string;
    status: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex max-w-full items-center gap-2 rounded-full px-3 py-1 text-xs leading-relaxed font-semibold break-words',
                status === 'approved' || status === 'active'
                    ? 'bg-accent text-primary'
                    : status === 'rejected' || status === 'suspended'
                      ? 'bg-destructive/10 text-destructive-foreground'
                      : 'bg-muted text-muted-foreground',
            )}
        >
            <span
                className="size-1.5 shrink-0 rounded-full bg-current"
                aria-hidden
            />
            {label}
        </span>
    );
}
