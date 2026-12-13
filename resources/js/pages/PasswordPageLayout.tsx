import type { ReactNode } from 'react';
import { OperatorBanner } from '../layouts/OperatorBanner';
import type { LoginPortal } from '../lib/api';

/**
 * The narrow, centered page shared by the signed-out pages. The administrators' pages carry the band at the top.
 */
export function PasswordPageLayout({
    portal,
    title,
    children,
}: {
    portal: LoginPortal;
    title: string;
    children: ReactNode;
}) {
    return (
        <div className="flex min-h-dvh flex-col">
            {portal === 'admin' && <OperatorBanner />}
            <main id="main" className="mx-auto flex w-full max-w-sm flex-1 flex-col justify-center gap-8 px-4 py-12">
                <header className="flex flex-col gap-1">
                    <p className="text-[13px] font-medium text-text-secondary">シェアハウス</p>
                    <h1 className="text-2xl font-semibold text-text-primary">{title}</h1>
                </header>
                {children}
            </main>
        </div>
    );
}
