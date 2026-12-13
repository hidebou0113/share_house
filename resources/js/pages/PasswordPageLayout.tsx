import type { ReactNode } from 'react';

/**
 * The narrow, centered page shared by the signed-out pages.
 */
export function PasswordPageLayout({ title, children }: { title: string; children: ReactNode }) {
    return (
        <main id="main" className="mx-auto flex min-h-dvh w-full max-w-sm flex-col justify-center gap-8 px-4 py-12">
            <header className="flex flex-col gap-1">
                <p className="text-[13px] font-medium text-text-secondary">シェアハウス</p>
                <h1 className="text-2xl font-semibold text-text-primary">{title}</h1>
            </header>
            {children}
        </main>
    );
}
