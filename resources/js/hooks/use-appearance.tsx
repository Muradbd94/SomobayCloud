import { useSyncExternalStore } from 'react';

export type Appearance = 'light' | 'dark';
export type ResolvedAppearance = Appearance;

const listeners = new Set<() => void>();
let currentAppearance: Appearance = 'light';

function subscribe(listener: () => void) {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

function applyTheme(mode: Appearance) {
    document.documentElement.classList.toggle('dark', mode === 'dark');
}

export function initializeTheme() {
    // app.tsx is also evaluated on the server, where there is no DOM.
    if (typeof document === 'undefined') {
        return;
    }

    currentAppearance = document.documentElement.classList.contains('dark')
        ? 'dark'
        : 'light';
    try {
        const saved = localStorage.getItem('appearance');
        if (saved === 'light' || saved === 'dark') {
            currentAppearance = saved;
        }
    } catch {
        // The server-rendered theme still works when browser storage is blocked.
    }

    applyTheme(currentAppearance);
    listeners.forEach((listener) => listener());
}

function updateAppearance(mode: Appearance) {
    currentAppearance = mode;
    applyTheme(mode);
    document.cookie = `appearance=${mode};path=/;max-age=31536000;SameSite=Lax`;
    try {
        localStorage.setItem('appearance', mode);
    } catch {
        // The cookie also persists the preference.
    }

    listeners.forEach((listener) => listener());
}

export function useAppearance() {
    const appearance = useSyncExternalStore<Appearance>(
        subscribe,
        () => currentAppearance,
        () => 'light',
    );

    return { appearance, resolvedAppearance: appearance, updateAppearance };
}
