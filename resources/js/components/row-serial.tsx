import { usePage } from '@inertiajs/react';

export default function RowSerial({ number }: { number: number }) {
    const { ui } = usePage().props;

    return (
        <span className="me-2 inline-flex w-fit items-center rounded-md bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground tabular-nums">
            {ui.table_serial} {number}
        </span>
    );
}
