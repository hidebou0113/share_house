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
        /** The request fields Laravel rejected, for a 422 answer. */
        public readonly fields: readonly string[] = [],
        /** Laravel's first message for each rejected field, already in Japanese. */
        public readonly messages: Readonly<Record<string, string>> = {},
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
 * The names of the fields in a Laravel validation error (422), or none for any other answer.
 */
async function rejectedFields(response: Response): Promise<string[]> {
    if (response.status !== 422) {
        return [];
    }

    try {
        const body = (await response.json()) as { errors?: Record<string, unknown> };

        return Object.keys(body.errors ?? {});
    } catch {
        return [];
    }
}

/**
 * The rejected fields of a 422 answer and the first message of each.
 */
async function rejectedErrors(response: Response): Promise<[string[], Record<string, string>]> {
    if (response.status !== 422) {
        return [[], {}];
    }

    try {
        const body = (await response.json()) as { errors?: Record<string, string[]> };
        const errors = body.errors ?? {};
        const messages = Object.fromEntries(Object.entries(errors).map(([field, list]) => [field, list[0] ?? '']));

        return [Object.keys(errors), messages];
    } catch {
        return [[], {}];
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

/**
 * Ask for a password reset link by email. The answer is the same whether or not the address has an account.
 */
export async function requestPasswordReset(email: string): Promise<void> {
    await prepareCsrfCookie();

    const response = await send('/api/forgot-password', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ email }),
    });

    if (!response.ok) {
        throw new ApiError(response.status, 'Could not request a password reset.', await rejectedFields(response));
    }
}

export type PasswordResetInput = {
    token: string;
    email: string;
    password: string;
    passwordConfirmation: string;
};

/**
 * Set a new password with the token from the reset link. A rejected link fails with the field `token`, a password
 * that breaks the rules with the field `password`.
 */
export async function resetPassword(input: PasswordResetInput, purpose: PasswordPurpose = 'reset'): Promise<void> {
    await prepareCsrfCookie();

    const response = await send(purpose === 'invitation' ? '/api/accept-invitation' : '/api/reset-password', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            token: input.token,
            email: input.email,
            password: input.password,
            password_confirmation: input.passwordConfirmation,
        }),
    });

    if (!response.ok) {
        throw new ApiError(response.status, 'Could not reset the password.', await rejectedFields(response));
    }
}

/** `reset` for a forgotten password, `invitation` for the first password of an invited account. */
export type PasswordPurpose = 'reset' | 'invitation';

export type CollectionDay = {
    /** `YYYY-MM-DD` in Japan. */
    date: string;
    garbage_type: 'burnable' | 'plastic';
    garbage_label: string;
    /** The reminder for this day is stopped. */
    skipped: boolean;
    skip_reason: string | null;
    /** The assignee pressed 「出しました」 in the LINE reminder. */
    reported: boolean;
};

export type DutyWeek = {
    /** The Monday of the week, `YYYY-MM-DD`. */
    week_start: string;
    /** `color` is 0–5, one per resident, for the calendar. */
    assignee: { name: string; is_me: boolean; color: number } | null;
    /** False for a week whose assignee is only projected from the rotation order. */
    confirmed: boolean;
    collections: CollectionDay[];
};

export type ResidentDashboard = {
    today: string;
    current_week: DutyWeek;
    my_next_duty: { week_start: string; weeks_until: number; confirmed: boolean } | null;
    next_collection: CollectionDay | null;
    upcoming_weeks: DutyWeek[];
};

/**
 * Load the signed-in resident's home page data.
 */
export async function fetchResidentDashboard(): Promise<ResidentDashboard> {
    const response = await send('/api/resident/dashboard');

    if (!response.ok) {
        throw new ApiError(response.status, 'Could not load the home page.');
    }

    const body = (await response.json()) as { data: ResidentDashboard };

    return body.data;
}

export type AdminResident = {
    id: number;
    name: string;
    email: string;
    move_in_date: string | null;
    move_out_date: string | null;
    line_linked: boolean;
    rotation: { position: number; starts_on: string; ends_on: string | null } | null;
    /** `pending` until the resident sets a password, `expired` after the link expired, null once set. */
    invitation: 'pending' | 'expired' | null;
};

export type NewResident = {
    name: string;
    email: string;
    moveInDate: string;
    rotationStartsOn: string;
};

/**
 * Load every resident for the administrator pages.
 */
export async function fetchAdminResidents(): Promise<AdminResident[]> {
    const response = await send('/api/admin/residents');

    if (!response.ok) {
        throw new ApiError(response.status, 'Could not load the residents.');
    }

    const body = (await response.json()) as { data: AdminResident[] };

    return body.data;
}

/**
 * Add a resident to the rotation and email the invitation.
 */
export async function createResident(input: NewResident): Promise<AdminResident> {
    await prepareCsrfCookie();

    const response = await send('/api/admin/residents', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            name: input.name,
            email: input.email,
            move_in_date: input.moveInDate,
            rotation_starts_on: input.rotationStartsOn,
        }),
    });

    if (!response.ok) {
        throw new ApiError(response.status, 'Could not add the resident.', ...(await rejectedErrors(response)));
    }

    const body = (await response.json()) as { data: AdminResident };

    return body.data;
}

/**
 * Email the invitation again to a resident who has not set a password.
 */
export async function resendInvitation(residentId: number): Promise<void> {
    await prepareCsrfCookie();

    const response = await send(`/api/admin/residents/${residentId}/invitation`, { method: 'POST' });

    if (!response.ok) {
        throw new ApiError(response.status, 'Could not send the invitation.', ...(await rejectedErrors(response)));
    }
}

export type ResidentCalendar = {
    /** `YYYY-MM` */
    month: string;
    today: string;
    /** The earliest and latest months that can be shown, `YYYY-MM`. */
    min_month: string;
    max_month: string;
    /** Every week, Monday to Sunday, that has a day in the month. */
    weeks: DutyWeek[];
};

/**
 * Load one month of the duty schedule for the calendar.
 */
export async function fetchResidentCalendar(month: string): Promise<ResidentCalendar> {
    const response = await send(`/api/resident/calendar?month=${encodeURIComponent(month)}`);

    if (!response.ok) {
        throw new ApiError(response.status, 'Could not load the calendar.');
    }

    const body = (await response.json()) as { data: ResidentCalendar };

    return body.data;
}
