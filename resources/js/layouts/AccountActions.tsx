import { LogOut } from 'lucide-react';
import { Button } from '../components/ui/Button';
import { useCurrentUser, useLogOut } from '../lib/session';

/**
 * The account name and a sign-out button at the bottom of the sidebar.
 */
export function SidebarAccount() {
    const user = useCurrentUser();
    const { loggingOut, error, logOut: handleLogOut } = useLogOut();

    return (
        <>
            <p className="truncate text-[13px] text-text-secondary">{user.name}</p>
            {error !== null && (
                <p role="alert" className="text-xs text-danger">
                    {error}
                </p>
            )}
            <Button variant="ghost" size="sm" className="justify-start" onClick={handleLogOut} disabled={loggingOut}>
                <LogOut aria-hidden="true" className="size-4" />
                ログアウト
            </Button>
        </>
    );
}

/**
 * A sign-out button for the top bar below 1024px wide, for pages without a settings page.
 */
export function HeaderLogOut() {
    const { loggingOut, error, logOut: handleLogOut } = useLogOut();

    return (
        <div className="flex items-center gap-2">
            {error !== null && (
                <p role="alert" className="text-xs text-danger">
                    {error}
                </p>
            )}
            <Button variant="ghost" size="sm" onClick={handleLogOut} disabled={loggingOut}>
                ログアウト
            </Button>
        </div>
    );
}
