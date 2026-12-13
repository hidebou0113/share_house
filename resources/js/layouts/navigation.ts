import { createLink, type LinkProps } from '@tanstack/react-router';
import type { LucideIcon } from 'lucide-react';
import { NavItem } from '../components/ui/NavItem';

export type NavigationItem = {
    to: NonNullable<LinkProps['to']>;
    label: string;
    icon: LucideIcon;
};

/**
 * NavItem as a router link: the router builds its href and handles clicks, and the route paths are type-checked.
 */
export const NavLink = createLink(NavItem);

/**
 * The router marks a link active only on its exact path, so "Home" is not also marked on the pages below it.
 * `currentNavigationItem` decides which item is current; the router's mark only has to agree with it.
 */
export const ACTIVE_OPTIONS = { exact: true } as const;

/**
 * The item for the page being shown: the longest `to` that is the current path or a parent of it.
 */
export function currentNavigationItem(items: NavigationItem[], pathname: string): NavigationItem | undefined {
    const path = pathname.replace(/\/+$/, '') || '/';

    return items
        .filter((item) => path === item.to || path.startsWith(`${item.to}/`))
        .sort((a, b) => b.to.length - a.to.length)[0];
}
