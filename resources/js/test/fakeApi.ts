import { vi } from 'vitest';
import type { CurrentUser } from '../lib/api';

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
export function stubApi(handlers: Record<string, Handler>) {
    const fetchMock = vi.fn<typeof fetch>(async (input, init) => {
        const key = `${init?.method ?? 'GET'} ${String(input)}`;
        const handler = handlers[key];

        if (handler === undefined) {
            throw new Error(`Unexpected request: ${key}`);
        }

        return handler(init);
    });

    vi.stubGlobal('fetch', fetchMock);

    return fetchMock;
}
