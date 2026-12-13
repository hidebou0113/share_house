import {
    createRootRouteWithContext,
    createRoute,
    createRouter,
    Link,
    parseSearchWith,
    redirect,
    stringifySearchWith,
    useSearch,
    type RouterHistory,
} from '@tanstack/react-router';
import { CalendarDays, House, LayoutDashboard, Settings, Users } from 'lucide-react';
import { Notice } from './components/ui/Notice';
import { HeaderLogOut, SidebarAccount } from './layouts/AccountActions';
import { AppShell } from './layouts/AppShell';
import { OperatorBanner } from './layouts/OperatorBanner';
import { RootLayout } from './layouts/RootLayout';
import type { NavigationItem } from './layouts/navigation';
import { homePathFor, isOperator, PASSWORD_PAGES, type AuthStore } from './lib/auth';
import { todayInJapan } from './lib/dates';
import {
    fetchAdminResidents,
    fetchResidentCalendar,
    fetchResidentDashboard,
    type LoginPortal,
    type PasswordPurpose,
} from './lib/api';
import { AdminHomePage } from './pages/admin/AdminHomePage';
import { AdminNewResidentPage } from './pages/admin/AdminNewResidentPage';
import { AdminResidentsRoutePage } from './pages/admin/AdminResidentsPage';
import { ForgotPasswordPage } from './pages/ForgotPasswordPage';
import { ResetPasswordPage } from './pages/ResetPasswordPage';
import { ResidentSchedulePage } from './pages/resident/ResidentSchedulePage';
import {
    LineLinkRoutePage,
    LoginRoutePage,
    ResidentHomeLoading,
    ResidentHomeRoutePage,
    SettingsRoutePage,
} from './pages/routePages';

export type RouterContext = {
    auth: AuthStore;
};

/**
 * The root loads the signed-in account before any page, so each page can decide whether it may be shown.
 */
const rootRoute = createRootRouteWithContext<RouterContext>()({
    beforeLoad: async ({ context }) => ({ user: await context.auth.currentUser() }),
    component: RootLayout,
    errorComponent: () => (
        <main id="main" className="mx-auto w-full max-w-sm px-4 py-12">
            <Notice tone="danger">画面を読み込めませんでした。時間をおいてページを再読み込みしてください。</Notice>
        </main>
    ),
    notFoundComponent: () => (
        <main id="main" className="mx-auto flex w-full max-w-sm flex-col gap-4 px-4 py-12">
            <h1 className="text-2xl font-semibold text-text-primary">ページが見つかりません</h1>
            <Link to="/" className="text-primary underline">
                トップに戻る
            </Link>
        </main>
    ),
});

const indexRoute = createRoute({
    getParentRoute: () => rootRoute,
    path: '/',
    beforeLoad: ({ context }) => {
        throw redirect({ to: context.user === null ? '/resident/login' : homePathFor(context.user) });
    },
});

/**
 * The login page before administrators and residents had separate ones. Old links open the residents' page.
 */
const legacyLoginRoute = createRoute({
    getParentRoute: () => rootRoute,
    path: '/login',
    beforeLoad: () => {
        throw redirect({ to: '/resident/login' });
    },
});

/**
 * A login page of one kind of account. These sit outside the guarded `/resident` and `/admin` pages.
 */
function createLoginRoute(portal: LoginPortal) {
    return createRoute({
        getParentRoute: () => rootRoute,
        path: portal === 'admin' ? '/admin/login' : '/resident/login',
        beforeLoad: ({ context }) => {
            if (context.user !== null) {
                throw redirect({ to: homePathFor(context.user) });
            }
        },
        component: () => <LoginRoutePage portal={portal} />,
    });
}

const residentLoginRoute = createLoginRoute('resident');
const adminLoginRoute = createLoginRoute('admin');

/**
 * Asks for the email address to send a password reset link to. Linked from each login page.
 */
function createForgotPasswordRoute(portal: LoginPortal) {
    return createRoute({
        getParentRoute: () => rootRoute,
        path: PASSWORD_PAGES[portal].forgot,
        component: () => <ForgotPasswordPage portal={portal} />,
    });
}

type ResetPasswordSearch = {
    token?: string;
    email?: string;
};

/**
 * Opened from the reset email with `?token=…&email=…`. Shown whether or not someone is signed in on this browser,
 * because the link is for the account in the email.
 */
function createResetPasswordRoute(portal: LoginPortal, purpose: PasswordPurpose = 'reset') {
    return createRoute({
        getParentRoute: () => rootRoute,
        path: purpose === 'invitation' ? PASSWORD_PAGES[portal].setPassword : PASSWORD_PAGES[portal].reset,
        validateSearch: (search: Record<string, unknown>): ResetPasswordSearch => ({
            token: queryText(search.token),
            email: queryText(search.email),
        }),
        component: function ResetPasswordRoutePage() {
            const { token, email } = useSearch({ strict: false }) as ResetPasswordSearch;

            return <ResetPasswordPage portal={portal} token={token} email={email} purpose={purpose} />;
        },
    });
}

const forgotPasswordRoutes = {
    resident: createForgotPasswordRoute('resident'),
    admin: createForgotPasswordRoute('admin'),
};

const resetRoutes = {
    resident: createResetPasswordRoute('resident'),
    admin: createResetPasswordRoute('admin'),
};

/**
 * Pages for the first password of an invited account (#101).
 */
const setPasswordRoutes = {
    resident: createResetPasswordRoute('resident', 'invitation'),
    admin: createResetPasswordRoute('admin', 'invitation'),
};

/**
 * A query value as the exact text in the URL, or undefined when it is missing or empty.
 * The router's URL decoder turns values such as `12345` or `true` into a number or boolean, but only when turning
 * them back gives the same text, so `String()` restores the text exactly.
 */
function queryText(value: unknown): string | undefined {
    if (typeof value === 'number' || typeof value === 'boolean') {
        return String(value);
    }

    return typeof value === 'string' && value !== '' ? value : undefined;
}

type LineLinkSearch = {
    linkToken?: string;
};

/**
 * Opened from LINE with `?linkToken=…`. Any account may open it; the page itself explains what each one can do.
 */
const lineLinkRoute = createRoute({
    getParentRoute: () => rootRoute,
    path: '/line/link',
    validateSearch: (search: Record<string, unknown>): LineLinkSearch => ({
        linkToken: queryText(search.linkToken),
    }),
    component: LineLinkRoutePage,
});

const residentNavigation: NavigationItem[] = [
    { to: '/resident', label: 'ホーム', icon: House },
    { to: '/resident/schedule', label: '予定', icon: CalendarDays },
    { to: '/resident/settings', label: '設定', icon: Settings },
];

/**
 * Resident pages: only for resident accounts. Administrators are sent to their own pages.
 */
const residentRoute = createRoute({
    getParentRoute: () => rootRoute,
    path: '/resident',
    beforeLoad: ({ context }) => {
        if (context.user === null) {
            throw redirect({ to: '/resident/login' });
        }

        if (context.user.role !== 'resident') {
            throw redirect({ to: homePathFor(context.user) });
        }
    },
    component: () => <AppShell items={residentNavigation} sidebarFooter={<SidebarAccount />} />,
});

/**
 * The resident's home page loads this week's duty and the coming weeks before it is shown.
 */
const residentHomeRoute = createRoute({
    getParentRoute: () => residentRoute,
    path: '/',
    loader: () => fetchResidentDashboard(),
    component: ResidentHomeRoutePage,
    pendingComponent: ResidentHomeLoading,
    errorComponent: () => (
        <Notice tone="danger">ホーム画面を読み込めませんでした。時間をおいてページを再読み込みしてください。</Notice>
    ),
});

type ScheduleSearch = {
    /** `YYYY-MM`; the current month when missing. */
    month?: string;
};

/**
 * The month calendar of the duty schedule (#105). `?month=YYYY-MM` picks the month.
 */
const residentScheduleRoute = createRoute({
    getParentRoute: () => residentRoute,
    path: '/schedule',
    validateSearch: (search: Record<string, unknown>): ScheduleSearch => {
        const month = queryText(search.month);

        return month !== undefined && /^\d{4}-(0[1-9]|1[0-2])$/.test(month) ? { month } : {};
    },
    loaderDeps: ({ search }) => ({ month: search.month }),
    loader: ({ deps }) => fetchResidentCalendar(deps.month ?? todayInJapan().slice(0, 7)),
    component: function ResidentScheduleRoutePage() {
        const calendar = residentScheduleRoute.useLoaderData();

        return <ResidentSchedulePage calendar={calendar} />;
    },
    pendingComponent: () => (
        <p role="status" className="text-sm text-text-secondary">
            読み込んでいます
        </p>
    ),
    errorComponent: () => (
        <Notice tone="danger">
            予定を読み込めませんでした。表示できるのは前後の決まった範囲の月だけです。時間をおいてもう一度お試しください。
        </Notice>
    ),
});

const residentSettingsRoute = createRoute({
    getParentRoute: () => residentRoute,
    path: '/settings',
    component: SettingsRoutePage,
});

const adminNavigation: NavigationItem[] = [
    { to: '/admin', label: 'ホーム', icon: LayoutDashboard },
    { to: '/admin/residents', label: '住人', icon: Users },
];

/**
 * Administrator pages: for administrator accounts and the master account. Residents are sent to their own pages.
 */
const adminRoute = createRoute({
    getParentRoute: () => rootRoute,
    path: '/admin',
    beforeLoad: ({ context }) => {
        if (context.user === null) {
            throw redirect({ to: '/admin/login' });
        }

        if (!isOperator(context.user)) {
            throw redirect({ to: homePathFor(context.user) });
        }
    },
    component: () => (
        <AppShell
            items={adminNavigation}
            pageTitles={{ '/admin/residents/new': '住人を追加する' }}
            sidebarFooter={<SidebarAccount />}
            headerAction={<HeaderLogOut />}
            banner={<OperatorBanner />}
        />
    ),
});

const adminHomeRoute = createRoute({
    getParentRoute: () => adminRoute,
    path: '/',
    component: AdminHomePage,
});

const adminResidentsRoute = createRoute({
    getParentRoute: () => adminRoute,
    path: '/residents',
});

const adminResidentListRoute = createRoute({
    getParentRoute: () => adminResidentsRoute,
    path: '/',
    loader: () => fetchAdminResidents(),
    component: AdminResidentsRoutePage,
    pendingComponent: () => (
        <p role="status" className="text-sm text-text-secondary">
            読み込んでいます
        </p>
    ),
    errorComponent: () => (
        <Notice tone="danger">住人の一覧を読み込めませんでした。時間をおいてページを再読み込みしてください。</Notice>
    ),
});

const adminNewResidentRoute = createRoute({
    getParentRoute: () => adminResidentsRoute,
    path: '/new',
    component: AdminNewResidentPage,
});

const routeTree = rootRoute.addChildren([
    indexRoute,
    legacyLoginRoute,
    residentLoginRoute,
    adminLoginRoute,
    forgotPasswordRoutes.resident,
    forgotPasswordRoutes.admin,
    resetRoutes.resident,
    resetRoutes.admin,
    setPasswordRoutes.resident,
    setPasswordRoutes.admin,
    lineLinkRoute,
    residentRoute.addChildren([residentHomeRoute, residentScheduleRoute, residentSettingsRoute]),
    adminRoute.addChildren([
        adminHomeRoute,
        adminResidentsRoute.addChildren([adminResidentListRoute, adminNewResidentRoute]),
    ]),
]);

export function createAppRouter(auth: AuthStore, history?: RouterHistory) {
    return createRouter({
        routeTree,
        context: { auth },
        history,
        // Keep every query value as the exact string in the URL, both when reading and when writing it back.
        // The defaults treat values such as "12345" as JSON: reading turns an opaque token from LINE into a
        // number, and writing wraps it in quotes.
        parseSearch: parseSearchWith((value) => value),
        stringifySearch: stringifySearchWith(JSON.stringify),
    });
}

declare module '@tanstack/react-router' {
    interface Register {
        router: ReturnType<typeof createAppRouter>;
    }
}
