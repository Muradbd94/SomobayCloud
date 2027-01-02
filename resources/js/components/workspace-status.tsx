import {
    CalendarClock,
    CircleCheck,
    CircleMinus,
    Clock,
    TriangleAlert,
} from 'lucide-react';
import { cn } from '@/lib/utils';

const tones = {
    success: {
        icon: CircleCheck,
        className: 'bg-status-success-bg text-status-success',
    },
    warning: {
        icon: Clock,
        className: 'bg-status-warning-bg text-status-warning',
    },
    danger: {
        icon: TriangleAlert,
        className: 'bg-status-danger-bg text-status-danger',
    },
    info: {
        icon: CalendarClock,
        className: 'bg-status-info-bg text-status-info',
    },
    neutral: { icon: CircleMinus, className: 'bg-muted text-muted-foreground' },
};

const statusTones: Partial<Record<string, keyof typeof tones>> = {
    active: 'success',
    approved: 'success',
    issued: 'success',
    paid: 'success',
    posted: 'success',
    verified: 'success',
    pending: 'warning',
    overdue: 'danger',
    rejected: 'danger',
    reversed: 'danger',
    suspended: 'danger',
    upcoming: 'info',
    scheduled: 'info',
    withdrawn: 'neutral',
    cancelled: 'neutral',
    locked: 'neutral',
};

export default function WorkspaceStatus({
    label,
    status,
}: {
    label: string;
    status: string;
}) {
    const { icon: Icon, className } = tones[statusTones[status] ?? 'neutral'];

    return (
        <span
            className={cn(
                'inline-flex max-w-full items-center gap-1.5 rounded-full px-2.5 py-1 text-xs leading-relaxed font-semibold wrap-anywhere',
                className,
            )}
        >
            <Icon className="size-4 shrink-0" aria-hidden />
            {label}
        </span>
    );
}
