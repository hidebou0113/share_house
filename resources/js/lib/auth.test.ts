import { describe, expect, it, vi } from 'vitest';
import { admin, resident } from '../test/fakeApi';
import { createAuthStore, homePathFor } from './auth';

describe('createAuthStore', () => {
    it('2回目以降の場合、APIに問い合わせず最初の結果を返すこと', async () => {
        const load = vi.fn().mockResolvedValue(resident);
        const auth = createAuthStore(load);

        await auth.currentUser();
        await auth.currentUser();

        expect(load).toHaveBeenCalledTimes(1);
    });

    it('読み込みに失敗した場合、次の呼び出しでもう一度問い合わせること', async () => {
        const load = vi.fn().mockRejectedValueOnce(new Error('failed')).mockResolvedValueOnce(resident);
        const auth = createAuthStore(load);

        await expect(auth.currentUser()).rejects.toThrow('failed');

        await expect(auth.currentUser()).resolves.toEqual(resident);
    });

    it('ログアウトした場合、nullを返すこと', async () => {
        const auth = createAuthStore(vi.fn().mockResolvedValue(resident));
        await auth.currentUser();

        auth.signedOut();

        await expect(auth.currentUser()).resolves.toBeNull();
    });
});

describe('homePathFor', () => {
    it('管理者の場合、/adminを返すこと', () => {
        expect(homePathFor(admin)).toBe('/admin');
    });

    it('住人の場合、/residentを返すこと', () => {
        expect(homePathFor(resident)).toBe('/resident');
    });
});
