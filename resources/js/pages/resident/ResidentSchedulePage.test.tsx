import {
    createMemoryHistory,
    createRootRoute,
    createRoute,
    createRouter,
    RouterProvider,
} from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { ResidentCalendar } from '../../lib/api';
import { residentCalendar } from '../../test/fakeApi';
import { ResidentSchedulePage } from './ResidentSchedulePage';

/**
 * The page inside a small router, because it links to the other months.
 */
async function renderCalendar(overrides: Partial<ResidentCalendar> = {}) {
    const rootRoute = createRootRoute();
    const page = createRoute({
        getParentRoute: () => rootRoute,
        path: '/resident/schedule',
        component: () => <ResidentSchedulePage calendar={{ ...residentCalendar, ...overrides }} />,
    });
    const router = createRouter({
        routeTree: rootRoute.addChildren([page]),
        history: createMemoryHistory({ initialEntries: ['/resident/schedule'] }),
    });

    render(<RouterProvider router={router} />);
    await screen.findByRole('heading', { name: '2026年1月' });
}

describe('ResidentSchedulePage', () => {
    it('月を開いた場合、日曜から土曜の順に曜日を並べること', async () => {
        await renderCalendar();

        expect(screen.getAllByRole('columnheader').map((header) => header.textContent)).toEqual([
            '日',
            '月',
            '火',
            '水',
            '木',
            '金',
            '土',
        ]);
    });

    it('週を表示する場合、その週の月曜の前の日曜から行を始めること', async () => {
        await renderCalendar();

        const rows = screen.getAllByRole('row');
        expect(within(rows[1]).getAllByRole('gridcell')[0]).toHaveAccessibleName(/^1月4日/);
    });

    it('月を開いた場合、この月の当番を頭文字と名前の凡例として表示すること', async () => {
        await renderCalendar();

        const legend = screen.getByRole('list', { name: 'この月の当番' });
        const names = within(legend)
            .getAllByRole('listitem')
            .map((item) => item.querySelector('span:not([aria-hidden])')?.textContent);
        expect(names).toEqual(['二郎', '三郎', '花子（あなた）']);
    });

    it('収集日の場合、日付とゴミの種類を読み上げられるようにすること', async () => {
        await renderCalendar();

        expect(screen.getByRole('gridcell', { name: '1月6日、燃えるゴミ、当番は二郎さん' })).toBeInTheDocument();
    });

    it('通知を止めた日の場合、通知なしと読み上げられるようにすること', async () => {
        await renderCalendar();

        expect(
            screen.getByRole('gridcell', { name: '1月13日、燃えるゴミ、当番は三郎さん（予定）、通知なし' }),
        ).toBeInTheDocument();
    });

    it('出しましたの報告がある日の場合、出しましたと読み上げられるようにすること', async () => {
        const weeks = residentCalendar.weeks.map((week, index) =>
            index === 0
                ? { ...week, collections: week.collections.map((collection) => ({ ...collection, reported: true })) }
                : week,
        );
        await renderCalendar({ weeks });

        expect(
            screen.getByRole('gridcell', { name: '1月6日、燃えるゴミ、当番は二郎さん、出しました' }),
        ).toBeInTheDocument();
    });

    it('収集日に自分が当番の場合、その日の頭文字に下線を引くこと', async () => {
        const weeks = [
            {
                ...residentCalendar.weeks[2],
                collections: [
                    {
                        date: '2026-01-20',
                        garbage_type: 'burnable' as const,
                        garbage_label: '燃えるゴミ',
                        skipped: false,
                        skip_reason: null,
                        reported: false,
                    },
                ],
            },
        ];
        await renderCalendar({ weeks });

        const day = screen.getByRole('gridcell', { name: '1月20日、燃えるゴミ、当番はあなた（予定）' });
        expect(within(day).getByText('花')).toHaveClass('underline');
    });

    it('前後の月がある場合、その月へのリンクを出すこと', async () => {
        await renderCalendar();

        expect(screen.getByRole('link', { name: '前の月' })).toHaveAttribute(
            'href',
            '/resident/schedule?month=2025-12',
        );
        expect(screen.getByRole('link', { name: '次の月' })).toHaveAttribute(
            'href',
            '/resident/schedule?month=2026-02',
        );
    });

    it('表示できる最後の月の場合、次の月へのリンクを出さないこと', async () => {
        await renderCalendar({ max_month: '2026-01' });

        expect(screen.queryByRole('link', { name: '次の月' })).not.toBeInTheDocument();
    });
});
