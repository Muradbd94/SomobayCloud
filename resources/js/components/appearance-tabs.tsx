import { usePage } from '@inertiajs/react';
import { Moon, Sun } from 'lucide-react';
import { useAppearance } from '@/hooks/use-appearance';
import { cn } from '@/lib/utils';

const options = [
    { value: 'light', Icon: Sun },
    { value: 'dark', Icon: Moon },
] as const;

export default function AppearanceToggleTab({
    compact = false,
}: {
    compact?: boolean;
}) {
    const { ui } = usePage().props;
    const { appearance, updateAppearance } = useAppearance();

    return (
        <div
            role="group"
            aria-label={ui.theme}
            className="inline-flex shrink-0 gap-1 rounded-xl border bg-muted p-0.5"
        >
            {options.map(({ value, Icon }) => (
                <button
                    key={value}
                    type="button"
                    aria-label={ui[value]}
                    aria-pressed={appearance === value}
                    title={ui[value]}
                    onClick={() => updateAppearance(value)}
                    className={cn(
                        'inline-flex min-h-12 min-w-12 cursor-pointer items-center justify-center gap-2 rounded-lg text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-ring',
                        compact ? 'px-2' : 'px-4',
                        appearance === value
                            ? 'bg-card text-primary shadow-xs'
                            : 'text-muted-foreground hover:bg-accent hover:text-foreground',
                    )}
                >
                    <Icon className="size-4" aria-hidden />
                    {!compact && ui[value]}
                </button>
            ))}
        </div>
    );
}
