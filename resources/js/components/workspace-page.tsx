import type { ReactNode } from 'react';

export default function WorkspacePage({ children }: { children: ReactNode }) {
    return (
        <div className="@container w-full min-w-0 space-y-5 px-4 py-5 sm:px-6 sm:py-6 lg:space-y-6 xl:px-8">
            {children}
        </div>
    );
}
