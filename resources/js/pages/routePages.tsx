import { useNavigate, useRouteContext } from '@tanstack/react-router';
import { homePathFor } from '../lib/auth';
import { useCurrentUser, useLogOut } from '../lib/session';
import { LoginPage } from './LoginPage';
import { SettingsPage } from './SettingsPage';

/**
 * The login page: remembers the account and opens its first page.
 */
export function LoginRoutePage() {
    const { auth } = useRouteContext({ from: '__root__' });
    const navigate = useNavigate();

    return (
        <LoginPage
            onSignedIn={async (user) => {
                auth.signedIn(user);
                await navigate({ to: homePathFor(user) });
            }}
        />
    );
}

/**
 * The settings page for the signed-in account.
 */
export function SettingsRoutePage() {
    const user = useCurrentUser();
    const { loggingOut, error, logOut: handleLogOut } = useLogOut();

    return <SettingsPage user={user} onLogOut={handleLogOut} loggingOut={loggingOut} error={error} />;
}
