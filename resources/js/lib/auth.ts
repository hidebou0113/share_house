import { fetchCurrentUser, type CurrentUser } from './api';

export type AuthStore = {
    /** The signed-in account, loaded from the API once and then kept until sign-in or sign-out. */
    currentUser: () => Promise<CurrentUser | null>;
    signedIn: (user: CurrentUser) => void;
    signedOut: () => void;
    /**
     * Load the account again, for changes made outside this tab, such as linking LINE in the LINE app.
     * When the load fails, the account already known is kept.
     */
    refresh: () => Promise<void>;
};

/**
 * Keep the signed-in account for the router, so each navigation does not ask the API again.
 */
export function createAuthStore(load: () => Promise<CurrentUser | null> = fetchCurrentUser): AuthStore {
    let current: Promise<CurrentUser | null> | null = null;

    return {
        currentUser() {
            if (current === null) {
                current = load().catch((error: unknown) => {
                    // Forget a failed load so the next navigation tries again.
                    current = null;
                    throw error;
                });
            }

            return current;
        },
        signedIn(user) {
            current = Promise.resolve(user);
        },
        signedOut() {
            current = Promise.resolve(null);
        },
        async refresh() {
            try {
                const user = await load();
                current = Promise.resolve(user);
            } catch {
                // Keep showing what is known; the next navigation or return to the tab tries again.
            }
        },
    };
}

/**
 * Whether the account has administrator powers: an administrator or the master account.
 */
export function isOperator(user: CurrentUser): boolean {
    return user.role === 'master' || user.role === 'admin';
}

/**
 * The login page of each kind of account.
 */
export function loginPathFor(user: CurrentUser): '/admin/login' | '/resident/login' {
    return isOperator(user) ? '/admin/login' : '/resident/login';
}

/**
 * The pages of each login page's password reset.
 */
export const PASSWORD_PAGES = {
    admin: {
        login: '/admin/login',
        forgot: '/admin/forgot-password',
        reset: '/admin/reset-password',
        setPassword: '/admin/set-password',
    },
    resident: {
        login: '/resident/login',
        forgot: '/resident/forgot-password',
        reset: '/resident/reset-password',
        setPassword: '/resident/set-password',
    },
} as const;

/**
 * The first page of each kind of account. The master account uses the administrator pages.
 */
export function homePathFor(user: CurrentUser): '/admin' | '/resident' {
    return isOperator(user) ? '/admin' : '/resident';
}
