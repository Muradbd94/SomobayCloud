import { router } from '@inertiajs/react';

const delay = 200;

export function startPageLoader() {
    // app.tsx is also evaluated on the server, where there is no DOM.
    if (typeof document === 'undefined') {
        return () => {};
    }

    const loader = document.querySelector<HTMLElement>('[data-page-loader]');
    const status = document.querySelector<HTMLElement>(
        '[data-page-loader-status]',
    );
    const template = document.querySelector<HTMLTemplateElement>(
        '[data-page-loader-image]',
    );

    const labelElement = loader?.querySelector('[data-page-loader-label]');

    if (!loader || !status || !template || !labelElement) {
        return () => {};
    }

    const visits = new Set<string>();
    let booting = true;
    let timer: number | undefined;

    const syncLoader = () => {
        if (booting || visits.size > 0) {
            if (timer === undefined && loader.hidden) {
                timer = window.setTimeout(() => {
                    timer = undefined;
                    const locale =
                        document.documentElement.lang === 'bn' ? 'bn' : 'en';
                    const label = loader.dataset[locale] ?? '';
                    labelElement.textContent = label;
                    loader.prepend(template.content.cloneNode(true));
                    loader.hidden = false;
                    status.textContent = label;
                }, delay);
            }

            return;
        }

        window.clearTimeout(timer);
        timer = undefined;
        if (!loader.hidden) {
            loader.hidden = true;
            loader.querySelector('[data-page-loader-art]')?.remove();
            status.textContent = '';
        }
    };

    router.on('start', ({ detail: { visit } }) => {
        if (!visit.prefetch && !visit.async) {
            visits.add(visit.id);
            syncLoader();
        }
    });

    router.on('finish', ({ detail: { visit } }) => {
        if (visits.delete(visit.id)) {
            syncLoader();
        }
    });

    syncLoader();

    return () => {
        booting = false;
        syncLoader();
    };
}
