import { useNavigate, useRouteContext, useRouter, useSearch } from '@tanstack/react-router';
import { homePathFor } from '../lib/auth';
import { useCurrentUser, useLogOut } from '../lib/session';
import { LineLinkPage } from './LineLinkPage';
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

/**
 * The page LINE opens to link accounts. A signed-out visitor signs in on the same page and then continues.
 */
export function LineLinkRoutePage() {
    const { auth, user } = useRouteContext({ from: '__root__' });
    const { linkToken } = useSearch({ from: '/line/link' });
    const router = useRouter();

    if (user === null) {
        return (
            <LoginPage
                notice="LINE と連携するには、まずアプリにログインしてください。"
                onSignedIn={async (signedInUser) => {
                    auth.signedIn(signedInUser);
                    await router.invalidate();
                }}
            />
        );
    }

    return <LineLinkPage user={user} linkToken={linkToken} />;
}
