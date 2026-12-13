import type { ReactNode } from 'react';
import { ACTIVE_OPTIONS, NavLink, type NavigationItem } from './navigation';

type SidebarProps = {
    items: NavigationItem[];
    current: NavigationItem | undefined;
    footer?: ReactNode;
};

/**
 * The 220px navigation on the left, shown from 1024px wide.
 */
export function Sidebar({ items, current, footer }: SidebarProps) {
    return (
        <aside className="hidden w-[220px] shrink-0 flex-col gap-6 border-r border-border bg-surface px-3 py-6 lg:flex">
            <p className="px-3 text-[13px] font-semibold text-text-primary">シェアハウス</p>
            <nav aria-label="メインメニュー" className="flex flex-col gap-1">
                {items.map((item) => (
                    <NavLink
                        key={item.to}
                        to={item.to}
                        activeOptions={ACTIVE_OPTIONS}
                        icon={<item.icon className="size-4" />}
                        current={item === current}
                    >
                        {item.label}
                    </NavLink>
                ))}
            </nav>
            {footer !== undefined && <div className="mt-auto flex flex-col gap-2 px-3">{footer}</div>}
        </aside>
    );
}
