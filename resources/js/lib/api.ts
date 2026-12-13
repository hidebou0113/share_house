export type UserRole = 'master' | 'admin' | 'resident';

/** The login page an account signs in from: `/admin/login` or `/resident/login`. */
export type LoginPortal = 'admin' | 'resident';

export type CurrentUser = {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    move_in_date: string | null;
    move_out_date: string | null;
    /** Whether duty reminders can reach the account on LINE. */
    line_linked: boolean;
};

/**
 * Thrown when an API request fails. `status` is 0 when the request never reached the server.
 */
export class ApiError extends Error {
    constructor(
        public readonly status: number,
        message: string,
    ) {
        super(message);
        this.name = 'ApiError';
    }
}

/**
 * Read Laravel's XSRF-TOKEN cookie, which Sanctum checks through the X-XSRF-TOKEN header.
 */
function readXsrfToken(): string | null {
    const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('XSRF-TOKEN='));

    return cookie === undefined ? null : decodeURIComponent(cookie.slice('XSRF-TOKEN='.length));
}

async function send(path: string, init: RequestInit = {}): Promise<Response> {
    const headers = new Headers(init.headers);
    headers.set('Accept', 'application/json');

    const token = readXsrfToken();

    if (token !== null) {
        headers.set('X-XSRF-TOKEN', token);
    }

    try {
        return await fetch(path, { ...init, headers, credentials: 'same-origin' });
    } catch {
        throw new ApiError(0, 'Network request failed.');
    }
}

/**
 * Ask Laravel for a fresh CSRF cookie before a request that changes state.
 */
async function prepareCsrfCookie(): Promise<void> {
    const response = await send('/sanctum/csrf-cookie');

    if (!response.ok) {
        throw new ApiError(response.status, 'Could not prepare the CSRF cookie.');
    }
}

/**
 * Return the signed-in account, or null when nobody is signed in.
 */
export async function fetchCurrentUser(): Promise<CurrentUser | null> {
    const response = await send('/api/me');

    if (response.status === 401) {
        return null;
    }

    if (!response.ok) {
        throw new ApiError(response.status, 'Could not load the signed-in account.');
    }

    const body = (await response.json()) as { data: CurrentUser };

    return body.data;
}

/**
 * Sign in with an email and password from one of the login pages. Rejects with an ApiError whose status is 422 for
 * wrong credentials, and also for an account of the other kind.
 */
export async function logIn(email: string, password: string, portal: LoginPortal): Promise<CurrentUser> {
    await prepareCsrfCookie();

    const response = await send('/api/login', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ email, password, portal }),
    });

    if (!response.ok) {
        throw new ApiError(response.status, 'Could not sign in.');
    }

    const user = await fetchCurrentUser();

    if (user === null) {
        throw new ApiError(401, 'The session was not kept after signing in.');
    }

    return user;
}

/**
 * End the current session.
 */
export async function logOut(): Promise<void> {
    await prepareCsrfCookie();

    const response = await send('/api/logout', { method: 'POST' });

    if (!response.ok && response.status !== 401) {
        throw new ApiError(response.status, 'Could not sign out.');
    }
}

/**
 * Start LINE's account linking for the signed-in resident. Returns the LINE URL to open next.
 */
export async function startLineLink(linkToken: string): Promise<string> {
    await prepareCsrfCookie();

    const response = await send('/api/resident/line-link', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ link_token: linkToken }),
    });

    if (!response.ok) {
        throw new ApiError(response.status, 'Could not start LINE account linking.');
    }

    const body = (await response.json()) as { data: { redirect_url: string } };

    return body.data.redirect_url;
}

/**
 * Unlink the signed-in resident's LINE account, so reminders are no longer sent to it.
 */
export async function unlinkLine(): Promise<void> {
    await prepareCsrfCookie();

    const response = await send('/api/resident/line-link', { method: 'DELETE' });

    if (!response.ok) {
        throw new ApiError(response.status, 'Could not unlink the LINE account.');
    }
}
