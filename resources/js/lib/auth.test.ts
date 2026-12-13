import { describe, expect, it, vi } from 'vitest';
import { admin, master, resident } from '../test/fakeApi';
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

describe('refresh', () => {
    it('読み直した場合、新しいアカウントの状態を返すこと', async () => {
        const load = vi.fn().mockResolvedValueOnce(resident).mockResolvedValueOnce({ ...resident, line_linked: true });
        const auth = createAuthStore(load);
        await auth.currentUser();

        await auth.refresh();

        await expect(auth.currentUser()).resolves.toEqual({ ...resident, line_linked: true });
    });

    it('読み直しに失敗した場合、前のアカウントの状態を残すこと', async () => {
        const load = vi.fn().mockResolvedValueOnce(resident).mockRejectedValueOnce(new Error('offline'));
        const auth = createAuthStore(load);
        await auth.currentUser();

        await auth.refresh();

        await expect(auth.currentUser()).resolves.toEqual(resident);
    });
});

describe('homePathFor', () => {
    it('管理者の場合、/adminを返すこと', () => {
        expect(homePathFor(admin)).toBe('/admin');
    });

    it('住人の場合、/residentを返すこと', () => {
        expect(homePathFor(resident)).toBe('/resident');
    });

    it('マスターの場合、/adminを返すこと', () => {
        expect(homePathFor(master)).toBe('/admin');
    });
});
