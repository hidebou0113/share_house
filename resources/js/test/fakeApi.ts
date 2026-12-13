import { vi } from 'vitest';
import type { CurrentUser, ResidentCalendar, ResidentDashboard } from '../lib/api';

export const resident: CurrentUser = {
    id: 1,
    name: '山田 花子',
    email: 'hanako@example.com',
    role: 'resident',
    move_in_date: '2026-01-05',
    move_out_date: null,
    line_linked: false,
};

export const master: CurrentUser = {
    id: 3,
    name: 'マスター',
    email: 'master@example.com',
    role: 'master',
    move_in_date: null,
    move_out_date: null,
    line_linked: false,
};

export const admin: CurrentUser = {
    id: 2,
    name: '管理者',
    email: 'admin@example.com',
    role: 'admin',
    move_in_date: null,
    move_out_date: null,
    line_linked: false,
};

type Handler = (init: RequestInit | undefined) => Response | Promise<Response>;

export function json(status: number, body: unknown): Response {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

export function noContent(status = 204): Response {
    return new Response(null, { status });
}

/**
 * Stub fetch with one handler per "METHOD path". A request without a handler fails the test.
 */
/**
 * A resident's home page data: 二郎 is on duty this week, and the signed-in resident (花子) the week after next.
 */
export const residentDashboard: ResidentDashboard = {
    today: '2026-01-11',
    current_week: {
        week_start: '2026-01-05',
        assignee: { name: '二郎', is_me: false, color: 1 },
        confirmed: true,
        collections: [],
    },
    my_next_duty: { week_start: '2026-01-19', weeks_until: 2, confirmed: false },
    next_collection: {
        date: '2026-01-13',
        garbage_type: 'burnable',
        garbage_label: '燃えるゴミ',
        skipped: false,
        skip_reason: null,
        reported: false,
    },
    upcoming_weeks: [
        {
            week_start: '2026-01-05',
            assignee: { name: '二郎', is_me: false, color: 1 },
            confirmed: true,
            collections: [
                {
                    date: '2026-01-06',
                    garbage_type: 'burnable',
                    garbage_label: '燃えるゴミ',
                    skipped: false,
                    skip_reason: null,
                    reported: false,
                },
            ],
        },
        {
            week_start: '2026-01-12',
            assignee: { name: '三郎', is_me: false, color: 2 },
            confirmed: false,
            collections: [
                {
                    date: '2026-01-13',
                    garbage_type: 'burnable',
                    garbage_label: '燃えるゴミ',
                    skipped: true,
                    skip_reason: '祝日',
                    reported: false,
                },
            ],
        },
        {
            week_start: '2026-01-19',
            assignee: { name: '花子', is_me: true, color: 0 },
            confirmed: false,
            collections: [],
        },
    ],
};

/** Requests every page test may make without listing them. */
/**
 * January 2026 with 二郎 on duty in the week of 2026-01-05 and the signed-in resident (花子) the week after.
 */
export const residentCalendar: ResidentCalendar = {
    month: '2026-01',
    today: '2026-01-11',
    min_month: '2025-01',
    max_month: '2026-07',
    weeks: residentDashboard.upcoming_weeks,
};

const defaultHandlers: Record<string, Handler> = {
    'GET /api/resident/dashboard': () => json(200, { data: residentDashboard }),
};

export function stubApi(handlers: Record<string, Handler>) {
    const fetchMock = vi.fn<typeof fetch>(async (input, init) => {
        const key = `${init?.method ?? 'GET'} ${String(input)}`;
        const handler = handlers[key] ?? defaultHandlers[key];

        if (handler === undefined) {
            throw new Error(`Unexpected request: ${key}`);
        }

        return handler(init);
    });

    vi.stubGlobal('fetch', fetchMock);

    return fetchMock;
}
