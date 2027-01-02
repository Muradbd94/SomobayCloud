import { Link, usePage } from '@inertiajs/react';
import { Eye, Pencil, Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';

export default function ReceiptActions({
    viewUrl,
    reverseUrl,
    printUrl,
    printLabel,
}: {
    viewUrl: string | null;
    reverseUrl: string | null;
    printUrl?: string | null;
    printLabel?: string;
}) {
    const { ui } = usePage().props;

    if (!viewUrl && !reverseUrl && !printUrl) {
        return (
            <span className="text-muted-foreground">
                {ui.no_receipt_actions}
            </span>
        );
    }

    return (
        <div className="flex flex-wrap gap-2">
            {viewUrl && (
                <Button variant="outline" asChild>
                    <a href={viewUrl}>
                        <Eye aria-hidden />
                        {ui.view_receipt}
                    </a>
                </Button>
            )}
            {reverseUrl && (
                <Button variant="outline" asChild>
                    <Link href={reverseUrl}>
                        <Pencil aria-hidden />
                        {ui.correct_payment}
                    </Link>
                </Button>
            )}
            {printUrl && printLabel && (
                <Button variant="outline" asChild>
                    <a href={printUrl}>
                        <Printer aria-hidden />
                        {printLabel}
                    </a>
                </Button>
            )}
        </div>
    );
}
