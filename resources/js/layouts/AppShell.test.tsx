import {
    createMemoryHistory,
    createRootRoute,
    createRouter,
    RouterProvider,
} from '@tanstack/react-router';
import { render, screen } from '@testing-library/react';
import { House } from 'lucide-react';
import { describe, expect, it } from 'vitest';
import { AppShell } from './AppShell';
import type { NavigationItem } from './navigation';

const items: NavigationItem[] = [{ to: '/resident', label: 'ホーム', icon: House }];

async function renderShell() {
    const rootRoute = createRootRoute({
        component: () => (
            <AppShell items={items} sidebarFooter={<p>山田 花子</p>} headerAction={<button type="button">操作</button>}>
                <p>本文</p>
            </AppShell>
        ),
    });
    const router = createRouter({ routeTree: rootRoute, history: createMemoryHistory({ initialEntries: ['/resident'] }) });

    render(<RouterProvider router={router} />);

    await screen.findByText('本文');
}

describe('AppShell', () => {
    it('PC幅の場合、サイドバーを表示し下部ナビを隠すクラスを持つこと', async () => {
        await renderShell();

        const [sidebarNav, bottomNav] = screen.getAllByRole('navigation', { name: 'メインメニュー' });
        expect(sidebarNav.closest('aside')).toHaveClass('hidden', 'lg:flex');
        expect(bottomNav).toHaveClass('fixed', 'bottom-0', 'lg:hidden');
    });

    it('スマホ幅の場合、下部ナビがiPhoneの画面下端を避けるクラスを持つこと', async () => {
        await renderShell();

        const [, bottomNav] = screen.getAllByRole('navigation', { name: 'メインメニュー' });
        expect(bottomNav).toHaveClass('pb-[env(safe-area-inset-bottom)]');
    });

    it('上部の操作の場合、PC幅では隠すクラスを持つこと', async () => {
        await renderShell();

        expect(screen.getByRole('button', { name: '操作' }).parentElement).toHaveClass('lg:hidden');
    });

    it('表示中のページの場合、その名前を見出しにすること', async () => {
        await renderShell();

        expect(screen.getByRole('heading', { level: 1, name: 'ホーム' })).toBeInTheDocument();
    });

    it('本文へスキップするリンクの場合、本文を指し、フォーカスしたときだけ表示するクラスを持つこと', async () => {
        await renderShell();

        const skipLink = screen.getByRole('link', { name: '本文へスキップ' });
        expect(skipLink).toHaveAttribute('href', '#main');
        expect(skipLink).toHaveClass('sr-only', 'focus:not-sr-only');
        expect(screen.getByRole('main')).toHaveAttribute('id', 'main');
    });

    it('ナビのリンクの場合、キーボードのフォーカスでprimaryの輪を表示するクラスを持つこと', async () => {
        await renderShell();

        for (const link of screen.getAllByRole('link', { name: 'ホーム' })) {
            expect(link).toHaveClass('focus-visible:outline-primary');
        }
    });
});
