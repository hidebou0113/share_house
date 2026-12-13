import { useLoaderData, useNavigate, useRouteContext, useRouter, useSearch } from '@tanstack/react-router';
import { Skeleton } from '../components/ui/Skeleton';
import type { LoginPortal } from '../lib/api';
import { homePathFor } from '../lib/auth';
import { lineFriendUrl, useCurrentUser, useLineUnlink, useLogOut } from '../lib/session';
import { LineLinkPage } from './LineLinkPage';
import { LineLinkSection } from './LineLinkSection';
import { ResidentHomePage } from './resident/ResidentHomePage';
import { LoginPage } from './LoginPage';
import { SettingsPage } from './SettingsPage';

/**
 * A login page: remembers the account and opens its first page.
 */
export function LoginRoutePage({ portal }: { portal: LoginPortal }) {
    const { auth } = useRouteContext({ from: '__root__' });
    const navigate = useNavigate();

    return (
        <LoginPage
            portal={portal}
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
    const { unlinking, error: unlinkError, unlink } = useLineUnlink();

    return (
        <SettingsPage
            user={user}
            onLogOut={handleLogOut}
            loggingOut={loggingOut}
            error={error}
            lineLink={
                user.role === 'resident' ? (
                    <LineLinkSection
                        linked={user.line_linked}
                        friendUrl={lineFriendUrl()}
                        onUnlink={unlink}
                        unlinking={unlinking}
                        error={unlinkError}
                    />
                ) : undefined
            }
        />
    );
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
                portal="resident"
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

/**
 * The resident's home page, which asks a resident without a LINE link to link first.
 */
export function ResidentHomeRoutePage() {
    const user = useCurrentUser();
    const dashboard = useLoaderData({ from: '/resident/' });

    return <ResidentHomePage lineLinked={user.line_linked} dashboard={dashboard} />;
}

/**
 * Shown while the home page loads.
 */
export function ResidentHomeLoading() {
    return (
        <div className="flex flex-col gap-6">
            <p role="status" className="sr-only">
                読み込んでいます
            </p>
            <Skeleton className="h-16 w-full" />
            <Skeleton className="h-12 w-2/3" />
            <Skeleton className="h-40 w-full" />
        </div>
    );
}
