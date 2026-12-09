import { Head, usePage } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import Heading from '@/components/heading';
import { edit as editAppearance } from '@/routes/appearance';

export default function Appearance() {
    const { ui } = usePage().props;
    return (
        <>
            <Head title={ui.appearance} />

            <h1 className="sr-only">{ui.appearance}</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={ui.appearance}
                    description={ui.theme_description}
                />
                <AppearanceTabs />
            </div>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'Appearance settings',
            href: editAppearance(),
        },
    ],
};
