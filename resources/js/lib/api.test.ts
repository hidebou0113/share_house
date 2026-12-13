import { afterEach, describe, expect, it } from 'vitest';
import { json, noContent, resident, stubApi } from '../test/fakeApi';
import { ApiError, fetchCurrentUser, logIn } from './api';

afterEach(() => {
    document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT';
});

describe('fetchCurrentUser', () => {
    it('未ログインで401が返った場合、nullを返すこと', async () => {
        stubApi({ 'GET /api/me': () => json(401, {}) });

        await expect(fetchCurrentUser()).resolves.toBeNull();
    });

    it('ログイン済みの場合、アカウントを返すこと', async () => {
        stubApi({ 'GET /api/me': () => json(200, { data: resident }) });

        await expect(fetchCurrentUser()).resolves.toEqual(resident);
    });

    it('サーバーエラーの場合、ApiErrorにすること', async () => {
        stubApi({ 'GET /api/me': () => json(500, {}) });

        await expect(fetchCurrentUser()).rejects.toBeInstanceOf(ApiError);
    });
});

describe('logIn', () => {
    it('XSRF-TOKENのCookieがある場合、デコードしてX-XSRF-TOKENヘッダーで送ること', async () => {
        document.cookie = `XSRF-TOKEN=${encodeURIComponent('token=with/chars')}`;
        const fetchMock = stubApi({
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/login': () => noContent(),
            'GET /api/me': () => json(200, { data: resident }),
        });

        await logIn(resident.email, 'password', 'resident');

        const [, init] = fetchMock.mock.calls.find(([path]) => path === '/api/login') ?? [];
        expect(new Headers(init?.headers).get('X-XSRF-TOKEN')).toBe('token=with/chars');
    });

    it('ログインの前に、CSRFのCookieを用意すること', async () => {
        const fetchMock = stubApi({
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/login': () => noContent(),
            'GET /api/me': () => json(200, { data: resident }),
        });

        await logIn(resident.email, 'password', 'resident');

        expect(fetchMock.mock.calls.map(([path]) => path)).toEqual(['/sanctum/csrf-cookie', '/api/login', '/api/me']);
    });
});
