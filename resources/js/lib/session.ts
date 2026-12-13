import { useNavigate, useRouteContext, useRouter } from '@tanstack/react-router';
import { useEffect, useState } from 'react';
import { logOut, unlinkLine, type CurrentUser } from './api';
import { loginPathFor } from './auth';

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
 * Sign out, forget the account, and go back to the login page of the account's kind.
 * When the server could not end the session, the page stays signed in and says so, so nobody leaves a shared device
 * believing they signed out.
 */
export function useLogOut() {
    const { auth } = useRouteContext({ from: '__root__' });
    const user = useCurrentUser();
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

        const loginPath = loginPathFor(user);
        auth.signedOut();
        await navigate({ to: loginPath });
    }

    return { loggingOut, error: failed ? LOG_OUT_FAILED : null, logOut: () => void handleLogOut() };
}

const UNLINK_FAILED = 'LINE 連携を解除できませんでした。時間をおいてもう一度お試しください。';

/**
 * Unlink the signed-in resident's LINE account and show the new state.
 */
export function useLineUnlink() {
    const { auth } = useRouteContext({ from: '__root__' });
    const user = useCurrentUser();
    const router = useRouter();
    const [unlinking, setUnlinking] = useState(false);
    const [failed, setFailed] = useState(false);

    async function handleUnlink() {
        setUnlinking(true);
        setFailed(false);

        try {
            await unlinkLine();
        } catch {
            setFailed(true);

            return;
        } finally {
            setUnlinking(false);
        }

        auth.signedIn({ ...user, line_linked: false });
        await router.invalidate();
    }

    return { unlinking, error: failed ? UNLINK_FAILED : null, unlink: () => void handleUnlink() };
}

/**
 * The LINE Official Account's friend-add URL, from VITE_LINE_FRIEND_URL, or undefined when it is not set.
 */
export function lineFriendUrl(): string | undefined {
    const url: unknown = import.meta.env.VITE_LINE_FRIEND_URL;

    return typeof url === 'string' && url.startsWith('https://') ? url : undefined;
}

/**
 * Load the signed-in account again whenever the tab becomes visible, so the pages show changes made elsewhere,
 * such as a LINE link completed in the LINE app, or a session that ended.
 */
export function useRefreshUserOnReturn() {
    const { auth } = useRouteContext({ from: '__root__' });
    const router = useRouter();

    useEffect(() => {
        async function handleVisibilityChange() {
            if (document.visibilityState !== 'visible') {
                return;
            }

            await auth.refresh();
            await router.invalidate();
        }

        const listener = () => void handleVisibilityChange();
        document.addEventListener('visibilitychange', listener);

        return () => document.removeEventListener('visibilitychange', listener);
    }, [auth, router]);
}
