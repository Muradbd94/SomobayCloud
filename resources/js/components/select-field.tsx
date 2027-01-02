import { useId } from 'react';
import type { ComponentProps } from 'react';
import InputError from '@/components/input-error';
import { cn } from '@/lib/utils';

export default function SelectField({
    label,
    error,
    className,
    children,
    ...props
}: ComponentProps<'select'> & {
    label: string;
    error?: string;
}) {
    const id = useId();

    return (
        <label className="grid min-w-0 content-start gap-1 text-sm font-medium">
            {label}
            <select
                {...props}
                className={cn(
                    'min-h-12 w-full rounded-xl border border-input bg-background px-3 text-sm font-normal focus-visible:ring-2 focus-visible:ring-ring',
                    className,
                )}
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? id : props['aria-describedby']}
            >
                {children}
            </select>
            {error && <InputError id={id} message={error} />}
        </label>
    );
}
