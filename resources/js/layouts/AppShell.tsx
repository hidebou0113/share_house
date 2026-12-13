import { Outlet, useRouterState } from '@tanstack/react-router';
import type { ReactNode } from 'react';
import { focusRing } from '../components/ui/focusRing';
import { cn } from '../lib/cn';
import { BottomNav } from './BottomNav';
import { currentNavigationItem, type NavigationItem } from './navigation';
import { Sidebar } from './Sidebar';

type AppShellProps = {
    items: NavigationItem[];
    /** Shown at the bottom of the sidebar from 1024px wide, such as the account name and a sign-out button. */
    sidebarFooter?: ReactNode;
    /** Shown at the right of the top bar below 1024px wide. */
    headerAction?: ReactNode;
    /** Shown across the top of every page, such as the administrators' band. */
    banner?: ReactNode;
    /** Titles of pages below a navigation item, by exact path; other pages take their item's label. */
    pageTitles?: Record<string, string>;
    /** Pages to show; defaults to the matched child route. */
    children?: ReactNode;
};

/**
 * The frame around every signed-in page: a sidebar from 1024px wide, and a top bar with a bottom navigation below it.
 */
export function AppShell({ items, sidebarFooter, headerAction, banner, pageTitles, children }: AppShellProps) {
    const pathname = useRouterState({
        select: (state) => state.location.pathname,
    });
    const current = currentNavigationItem(items, pathname);
    const title = pageTitles?.[pathname.replace(/\/+$/, '') || '/'] ?? current?.label ?? 'シェアハウス';

    return (
        <div className="flex min-h-dvh flex-col">
            {banner}
            <div className="flex flex-1">
                <a
                    href="#main"
                    className={cn(
                        'sr-only rounded-sm bg-surface px-3 py-2 text-sm font-medium text-text-primary focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-20',
                        focusRing,
                    )}
                >
                    本文へスキップ
                </a>
                <Sidebar items={items} current={current} footer={sidebarFooter} />
                <div className="flex min-w-0 flex-1 flex-col">
                    <header className="sticky top-0 z-10 flex min-h-12 items-center justify-between gap-3 border-b border-border bg-surface px-4 lg:static lg:mx-auto lg:w-full lg:max-w-[960px] lg:border-none lg:bg-transparent lg:px-8 lg:pt-10">
                        <h1 className="text-base font-semibold text-text-primary lg:text-2xl">{title}</h1>
                        {headerAction !== undefined && <div className="lg:hidden">{headerAction}</div>}
                    </header>
                    <main
                        id="main"
                        tabIndex={-1}
                        className="mx-auto flex w-full max-w-[960px] flex-1 flex-col gap-10 px-4 pt-6 pb-[calc(5rem+env(safe-area-inset-bottom))] outline-hidden lg:px-8 lg:pb-12"
                    >
                        {children ?? <Outlet />}
                    </main>
                </div>
                <BottomNav items={items} current={current} />
            </div>
        </div>
    );
}
