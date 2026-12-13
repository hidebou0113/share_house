import { createMemoryHistory, RouterProvider } from '@tanstack/react-router';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { createAuthStore } from './lib/auth';
import { createAppRouter } from './router';
import { todayInJapan } from './lib/dates';
import { admin, json, master, noContent, resident, residentCalendar, stubApi } from './test/fakeApi';

function renderAt(path: string) {
    const router = createAppRouter(createAuthStore(), createMemoryHistory({ initialEntries: [path] }));

    render(<RouterProvider router={router} />);

    return router;
}

const signedOut = { 'GET /api/me': () => json(401, { message: 'Unauthenticated.' }) };
const signedInAs = (user: typeof resident) => ({ 'GET /api/me': () => json(200, { data: user }) });

describe('router', () => {
    it('未ログインで住人の画面を開いた場合、住人のログイン画面になること', async () => {
        stubApi(signedOut);

        const router = renderAt('/resident');

        expect(await screen.findByRole('heading', { name: '住人のログイン' })).toBeInTheDocument();
        expect(router.state.location.pathname).toBe('/resident/login');
    });

    it('未ログインで管理者の画面を開いた場合、管理者のログイン画面になること', async () => {
        stubApi(signedOut);

        const router = renderAt('/admin');

        expect(await screen.findByRole('heading', { name: '管理者のログイン' })).toBeInTheDocument();
        expect(router.state.location.pathname).toBe('/admin/login');
    });

    it('未ログインでトップを開いた場合、住人のログイン画面になること', async () => {
        stubApi(signedOut);

        const router = renderAt('/');

        await screen.findByRole('heading', { name: '住人のログイン' });
        expect(router.state.location.pathname).toBe('/resident/login');
    });

    it('以前のログイン画面のURLを開いた場合、住人のログイン画面になること', async () => {
        stubApi(signedOut);

        const router = renderAt('/login');

        await screen.findByRole('heading', { name: '住人のログイン' });
        expect(router.state.location.pathname).toBe('/resident/login');
    });

    it('ログイン済みの管理者が管理者のログイン画面を開いた場合、管理者のホームになること', async () => {
        stubApi(signedInAs(admin));

        const router = renderAt('/admin/login');

        await screen.findByText('管理者の画面は準備中です');
        expect(router.state.location.pathname).toBe('/admin');
    });

    it('ログイン済みの住人がトップを開いた場合、住人のホームになること', async () => {
        stubApi(signedInAs(resident));

        const router = renderAt('/');

        await screen.findByRole('heading', { name: '今後の予定' });
        expect(router.state.location.pathname).toBe('/resident');
    });

    it('ログイン済みの住人がログイン画面を開いた場合、住人のホームになること', async () => {
        stubApi(signedInAs(resident));

        const router = renderAt('/resident/login');

        await screen.findByRole('heading', { name: '今後の予定' });
        expect(router.state.location.pathname).toBe('/resident');
    });

    it('住人が管理者の画面を開いた場合、住人のホームになること', async () => {
        stubApi(signedInAs(resident));

        const router = renderAt('/admin');

        await screen.findByRole('heading', { name: '今後の予定' });
        expect(router.state.location.pathname).toBe('/resident');
    });

    it('管理者が住人の画面を開いた場合、管理者のホームになること', async () => {
        stubApi(signedInAs(admin));

        const router = renderAt('/resident/schedule');

        await screen.findByText('管理者の画面は準備中です');
        expect(router.state.location.pathname).toBe('/admin');
    });

    it('管理者がログイン後の画面を開いた場合、管理者用の帯を出すこと', async () => {
        stubApi(signedInAs(admin));

        renderAt('/admin');

        await screen.findByText('管理者の画面は準備中です');
        expect(screen.getByText('管理者用')).toBeInTheDocument();
    });

    it('住人がログイン後の画面を開いた場合、管理者用の帯を出さないこと', async () => {
        stubApi(signedInAs(resident));

        renderAt('/resident');

        await screen.findByRole('heading', { name: '今後の予定' });
        expect(screen.queryByText('管理者用')).not.toBeInTheDocument();
    });

    it('マスターが管理者の画面を開いた場合、管理者のホームを表示すること', async () => {
        stubApi(signedInAs(master));

        const router = renderAt('/admin');

        await screen.findByText('管理者の画面は準備中です');
        expect(router.state.location.pathname).toBe('/admin');
    });

    it('ログインに成功した場合、住人のホームを表示すること', async () => {
        let signedIn = false;
        const fetchMock = stubApi({
            'GET /api/me': () => (signedIn ? json(200, { data: resident }) : json(401, {})),
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/login': () => {
                signedIn = true;

                return noContent();
            },
        });
        const router = renderAt('/resident/login');

        fireEvent.change(await screen.findByLabelText('メールアドレス'), { target: { value: resident.email } });
        fireEvent.change(screen.getByLabelText('パスワード'), { target: { value: 'password' } });
        fireEvent.click(screen.getByRole('button', { name: 'ログイン' }));

        await screen.findByRole('heading', { name: '今後の予定' });
        expect(router.state.location.pathname).toBe('/resident');
        expect(fetchMock).toHaveBeenCalledWith(
            '/api/login',
            expect.objectContaining({
                body: JSON.stringify({ email: resident.email, password: 'password', portal: 'resident' }),
            }),
        );
    });

    it('管理者がログインに成功した場合、管理者のホームを表示すること', async () => {
        let signedIn = false;
        stubApi({
            'GET /api/me': () => (signedIn ? json(200, { data: admin }) : json(401, {})),
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/login': () => {
                signedIn = true;

                return noContent();
            },
        });
        const router = renderAt('/admin/login');

        fireEvent.change(await screen.findByLabelText('メールアドレス'), { target: { value: admin.email } });
        fireEvent.change(screen.getByLabelText('パスワード'), { target: { value: 'password' } });
        fireEvent.click(screen.getByRole('button', { name: 'ログイン' }));

        await screen.findByText('管理者の画面は準備中です');
        expect(router.state.location.pathname).toBe('/admin');
    });

    it('住人が設定画面でログアウトした場合、住人のログイン画面に戻ること', async () => {
        stubApi({
            ...signedInAs(resident),
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/logout': () => noContent(),
        });
        const router = renderAt('/resident/settings');

        fireEvent.click(within(await screen.findByRole('main')).getByRole('button', { name: 'ログアウト' }));

        await screen.findByRole('heading', { name: '住人のログイン' });
        expect(router.state.location.pathname).toBe('/resident/login');
    });

    it('管理者がログアウトした場合、管理者のログイン画面に戻ること', async () => {
        stubApi({
            ...signedInAs(admin),
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/logout': () => noContent(),
        });
        const router = renderAt('/admin');

        fireEvent.click(within(await screen.findByRole('banner')).getByRole('button', { name: 'ログアウト' }));

        await screen.findByRole('heading', { name: '管理者のログイン' });
        expect(router.state.location.pathname).toBe('/admin/login');
    });

    it('ログアウトに失敗した場合、エラーを表示して画面に留まること', async () => {
        stubApi({
            ...signedInAs(resident),
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/logout': () => json(500, {}),
        });
        const router = renderAt('/resident/settings');

        fireEvent.click(within(await screen.findByRole('main')).getByRole('button', { name: 'ログアウト' }));

        expect(
            await screen.findByText('ログアウトできませんでした。時間をおいてもう一度お試しください。'),
        ).toBeInTheDocument();
        expect(router.state.location.pathname).toBe('/resident/settings');
    });

    it('ログイン状態を確認できなかった場合、再読み込みを促すエラーを表示すること', async () => {
        stubApi({ 'GET /api/me': () => json(500, {}) });

        renderAt('/resident');

        expect(await screen.findByRole('alert')).toHaveTextContent('画面を読み込めませんでした');
    });

    it('存在しないページを開いた場合、ページが見つからないと表示すること', async () => {
        stubApi(signedInAs(resident));

        renderAt('/resident/unknown');

        expect(await screen.findByRole('heading', { name: 'ページが見つかりません' })).toBeInTheDocument();
    });

    it('住人の下の階層を開いた場合、そのページのナビにだけaria-current=pageを付けること', async () => {
        stubApi({
            ...signedInAs(resident),
            [`GET /api/resident/calendar?month=${todayInJapan().slice(0, 7)}`]: () =>
                json(200, { data: residentCalendar }),
        });

        renderAt('/resident/schedule');

        await screen.findByRole('heading', { name: '2026年1月' });
        await waitFor(() => {
            const current = document.querySelectorAll('[aria-current="page"]');

            expect([...current].map((element) => element.textContent)).toEqual(['予定', '予定']);
        });
    });

    it('未ログインでLINEの連携ページを開いた場合、同じページでログインを求めること', async () => {
        stubApi(signedOut);

        const router = renderAt('/line/link?linkToken=abc');

        expect(await screen.findByText('LINE と連携するには、まずアプリにログインしてください。')).toBeInTheDocument();
        expect(router.state.location.pathname).toBe('/line/link');
    });

    it('LINEの連携ページでログインした場合、同じページで連携を続けられること', async () => {
        let signedIn = false;
        stubApi({
            'GET /api/me': () => (signedIn ? json(200, { data: resident }) : json(401, {})),
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/login': () => {
                signedIn = true;

                return noContent();
            },
        });
        const router = renderAt('/line/link?linkToken=abc');

        fireEvent.change(await screen.findByLabelText('メールアドレス'), { target: { value: resident.email } });
        fireEvent.change(screen.getByLabelText('パスワード'), { target: { value: 'password' } });
        fireEvent.click(screen.getByRole('button', { name: 'ログイン' }));

        expect(await screen.findByRole('button', { name: '連携する' })).toBeInTheDocument();
        expect(router.state.location.pathname).toBe('/line/link');
    });

    it('連携トークンが数字だけの場合、数値にせず文字列のまま読むこと', async () => {
        stubApi(signedInAs(resident));

        const router = renderAt('/line/link?linkToken=12345678901234567890');

        await screen.findByRole('button', { name: '連携する' });
        await router.navigate({ to: '/line/link', search: { linkToken: '12345678901234567890' } });
        expect(router.state.location.search).toEqual({ linkToken: '12345678901234567890' });
        expect(router.state.location.href).toBe('/line/link?linkToken=12345678901234567890');
    });

    it('LINEと未連携の住人がホームを開いた場合、連携を促すお知らせを出すこと', async () => {
        stubApi(signedInAs(resident));

        renderAt('/resident');

        expect(await screen.findByText('LINE連携をすると当番の通知が届きます')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: '連携する' })).toHaveAttribute('href', '/resident/settings');
    });

    it('LINEと連携済みの住人がホームを開いた場合、連携を促すお知らせを出さないこと', async () => {
        stubApi(signedInAs({ ...resident, line_linked: true }));

        renderAt('/resident');

        await screen.findByRole('heading', { name: '今後の予定' });
        expect(screen.queryByText('LINE連携をすると当番の通知が届きます')).not.toBeInTheDocument();
    });

    it('設定画面でLINE連携を解除した場合、未連携の表示に変わること', async () => {
        const fetchMock = stubApi({
            ...signedInAs({ ...resident, line_linked: true }),
            'GET /sanctum/csrf-cookie': () => noContent(),
            'DELETE /api/resident/line-link': () => noContent(),
        });
        renderAt('/resident/settings');

        fireEvent.click(await screen.findByRole('button', { name: '連携を解除する' }));
        fireEvent.click(screen.getByRole('button', { name: '解除する' }));

        expect(await screen.findByText('未連携')).toBeInTheDocument();
        expect(fetchMock).toHaveBeenCalledWith(
            '/api/resident/line-link',
            expect.objectContaining({ method: 'DELETE' }),
        );
    });

    it('LINEアプリで連携してからタブに戻った場合、連携済みの表示に変わること', async () => {
        let linked = false;
        stubApi({ 'GET /api/me': () => json(200, { data: { ...resident, line_linked: linked } }) });
        renderAt('/resident/settings');
        await screen.findByText('未連携');

        linked = true;
        document.dispatchEvent(new Event('visibilitychange'));

        expect(await screen.findByText('連携済み')).toBeInTheDocument();
    });

    it('トークンが数字だけの再設定のリンクを開いた場合、トークンを文字列のまま送ること', async () => {
        const fetchMock = stubApi({
            ...signedOut,
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/reset-password': () => noContent(),
        });
        renderAt('/resident/reset-password?token=12345&email=name%2Btag%40example.com');

        fireEvent.change(await screen.findByLabelText('新しいパスワード'), { target: { value: 'new-password-2026' } });
        fireEvent.change(screen.getByLabelText('新しいパスワード（確認）'), { target: { value: 'new-password-2026' } });
        fireEvent.click(screen.getByRole('button', { name: 'パスワードを変更する' }));

        await screen.findByRole('link', { name: 'ログイン画面へ' });
        expect(fetchMock).toHaveBeenCalledWith(
            '/api/reset-password',
            expect.objectContaining({
                body: JSON.stringify({
                    token: '12345',
                    email: 'name+tag@example.com',
                    password: 'new-password-2026',
                    password_confirmation: 'new-password-2026',
                }),
            }),
        );
    });

    it('管理者のパスワード再設定の画面を開いた場合、メールアドレスの入力欄を出すこと', async () => {
        stubApi(signedOut);
        const router = renderAt('/admin/forgot-password');

        expect(await screen.findByRole('heading', { name: 'パスワードの再設定' })).toBeInTheDocument();
        expect(router.state.location.pathname).toBe('/admin/forgot-password');
    });

    it('連携トークンが短い数字だけの場合、文字列に戻して連携ページを出すこと', async () => {
        stubApi(signedInAs(resident));

        renderAt('/line/link?linkToken=12345');

        expect(await screen.findByRole('button', { name: '連携する' })).toBeInTheDocument();
    });
});
