import { useNavigate, useRouteContext } from '@tanstack/react-router';
import { useState } from 'react';
import { logOut, type CurrentUser } from './api';

/**
 * The signed-in account, for pages under the resident and administrator routes, which only signed-in accounts reach.
 */
export function useCurrentUser(): CurrentUser {
    const { user } = useRouteContext({ from: '__root__' });

    if (user === null) {
        throw new Error('This page is only shown to signed-in accounts.');
    }

    return user;
}

const LOG_OUT_FAILED = 'ログアウトできませんでした。時間をおいてもう一度お試しください。';

/**
 * Sign out, forget the account, and go back to the login page.
 * When the server could not end the session, the page stays signed in and says so, so nobody leaves a shared device
 * believing they signed out.
 */
export function useLogOut() {
    const { auth } = useRouteContext({ from: '__root__' });
    const navigate = useNavigate();
    const [loggingOut, setLoggingOut] = useState(false);
    const [failed, setFailed] = useState(false);

    async function handleLogOut() {
        setLoggingOut(true);
        setFailed(false);

        try {
            await logOut();
        } catch {
            setFailed(true);
            setLoggingOut(false);

            return;
        }

        auth.signedOut();
        await navigate({ to: '/login' });
    }

    return { loggingOut, error: failed ? LOG_OUT_FAILED : null, logOut: () => void handleLogOut() };
}
