import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useRef } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

export default function ConfirmSubmit({
    label,
    description,
    icon,
    disabled,
}: {
    label: string;
    description: string;
    icon?: ReactNode;
    disabled?: boolean;
}) {
    const { ui } = usePage().props;
    const submit = useRef<HTMLButtonElement>(null);

    return (
        <Dialog>
            <button ref={submit} type="submit" hidden disabled={disabled} />
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    className="text-destructive-foreground"
                    disabled={disabled}
                >
                    {icon}
                    {label}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{label}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button type="button" variant="outline" autoFocus>
                            {ui.row_cancel}
                        </Button>
                    </DialogClose>
                    <DialogClose asChild>
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={() => submit.current?.click()}
                        >
                            {label}
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
