import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { ResidentDashboard } from '../../lib/api';
import { residentDashboard } from '../../test/fakeApi';
import { ResidentHomePage } from './ResidentHomePage';

function renderHome(overrides: Partial<ResidentDashboard> = {}) {
    render(<ResidentHomePage lineLinked dashboard={{ ...residentDashboard, ...overrides }} />);
}

describe('ResidentHomePage', () => {
    it('自分が今週の当番の場合、あなたが当番だと表示すること', () => {
        renderHome({
            current_week: { ...residentDashboard.current_week, assignee: { name: '花子', is_me: true, color: 0 } },
        });

        expect(screen.getByText('今週はあなたが当番です')).toBeInTheDocument();
    });

    it('ほかの住人が今週の当番の場合、その名前と自分の次の当番を表示すること', () => {
        renderHome();

        expect(screen.getByText('今週の当番は 二郎さん')).toBeInTheDocument();
        expect(screen.getByText(/あなたの次の当番：1月19日からの週（2週間後）/)).toBeInTheDocument();
    });

    it('当番が決まっていない場合、まだ決まっていないと表示すること', () => {
        renderHome({ current_week: { ...residentDashboard.current_week, assignee: null }, my_next_duty: null });

        expect(screen.getByText('今週の当番はまだ決まっていません')).toBeInTheDocument();
    });

    it('次の収集が明後日の場合、相対的な日付とゴミの種類と出す時間を表示すること', () => {
        renderHome();

        const section = screen.getByRole('region', { name: '次の収集' });
        expect(section).toHaveTextContent('明後日1/13（火） 燃えるゴミ');
        expect(section).toHaveTextContent('朝8時30分までに出してください。');
    });

    it('次の収集の通知を止めている場合、通知しないことと理由を表示すること', () => {
        renderHome({
            next_collection: { ...residentDashboard.next_collection!, skipped: true, skip_reason: '祝日' },
        });

        expect(screen.getByRole('status')).toHaveTextContent('この日は通知しません：祝日');
    });

    it('今後の予定に見込みの週がある場合、予定と表示すること', () => {
        renderHome();

        const rows = within(screen.getByRole('list', { name: '今後の予定' })).getAllByRole('listitem');
        expect(rows[0]).not.toHaveTextContent('予定');
        expect(rows[1]).toHaveTextContent('予定');
    });

    it('今後の予定に自分の週がある場合、その週に自分だと表示すること', () => {
        renderHome();

        const rows = within(screen.getByRole('list', { name: '今後の予定' })).getAllByRole('listitem');
        expect(rows[2]).toHaveTextContent('花子（あなた）');
    });
});
