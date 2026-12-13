import { Outlet } from '@tanstack/react-router';
import { useRefreshUserOnReturn } from '../lib/session';

/**
 * Wraps every page and keeps the signed-in account up to date when the visitor returns to the tab.
 */
export function RootLayout() {
    useRefreshUserOnReturn();

    return <Outlet />;
}
