import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { AdminResident } from '../../lib/api';
import { noContent, stubApi } from '../../test/fakeApi';
import {
    createMemoryHistory,
    createRootRoute,
    createRoute,
    createRouter,
    RouterProvider,
} from '@tanstack/react-router';
import { AdminResidentsPage } from './AdminResidentsPage';

/**
 * The page inside a small router, because it links to the add page.
 */
async function renderPage(residents: AdminResident[]) {
    const rootRoute = createRootRoute();
    const page = createRoute({
        getParentRoute: () => rootRoute,
        path: '/admin/residents',
        component: () => <AdminResidentsPage residents={residents} onChanged={() => {}} />,
    });
    const router = createRouter({
        routeTree: rootRoute.addChildren([page]),
        history: createMemoryHistory({ initialEntries: ['/admin/residents'] }),
    });

    render(<RouterProvider router={router} />);
    await screen.findByRole('heading', { name: '住人の一覧' });
}

const invited: AdminResident = {
    id: 7,
    name: '花子',
    email: 'hanako@example.com',
    move_in_date: '2026-01-15',
    move_out_date: null,
    line_linked: false,
    rotation: { position: 3, starts_on: '2026-01-19', ends_on: null },
    invitation: 'pending',
};

describe('AdminResidentsPage', () => {
    it('招待中の住人がいる場合、招待中と順番を表示すること', async () => {
        await renderPage([invited]);

        expect(screen.getByText('招待中')).toBeInTheDocument();
        expect(screen.getByText('当番 3番目・1月19日からの週から')).toBeInTheDocument();
    });

    it('パスワードを設定済みの住人の場合、招待の再送ボタンを出さないこと', async () => {
        await renderPage([{ ...invited, invitation: null }]);

        expect(screen.queryByRole('button', { name: '招待メールを送り直す' })).not.toBeInTheDocument();
    });

    it('招待を送り直した場合、送り直したことを表示すること', async () => {
        stubApi({
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/admin/residents/7/invitation': () => noContent(),
        });
        await renderPage([invited]);

        fireEvent.click(screen.getByRole('button', { name: '招待メールを送り直す' }));

        expect(await screen.findByText('花子さんに招待メールを送り直しました。')).toBeInTheDocument();
    });

    it('一覧の場合、追加のページへのリンクを出すこと', async () => {
        await renderPage([]);

        expect(screen.getByRole('link', { name: '住人を追加する' })).toHaveAttribute('href', '/admin/residents/new');
    });
});
