import { Form, usePage } from '@inertiajs/react';
import { Eye } from 'lucide-react';
import { stop } from '@/routes/view-as';

export default function ViewAsBanner() {
    const { viewAs } = usePage().props;

    if (viewAs === null) {
        return null;
    }

    return (
        <div
            role="status"
            className="sticky top-0 z-50 flex flex-wrap items-center justify-between gap-2 border-b-2 border-amber-600 bg-amber-50 px-4 py-2 text-amber-950 dark:bg-amber-950 dark:text-amber-50"
        >
            <p className="flex items-center gap-2 text-sm font-medium">
                <Eye className="size-5 shrink-0" aria-hidden />
                {viewAs.banner}
            </p>
            <Form {...stop.form()}>
                {({ processing }) => (
                    <button
                        type="submit"
                        disabled={processing}
                        className="min-h-12 rounded-xl border-2 border-amber-700 bg-white px-4 font-semibold text-amber-900 dark:bg-amber-900 dark:text-amber-50"
                    >
                        {viewAs.stop}
                    </button>
                )}
            </Form>
        </div>
    );
}
