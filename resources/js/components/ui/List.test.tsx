import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { List, ListRow } from './List';

describe('List', () => {
    it('行を渡した場合、区切り線で分けた一覧として表示すること', () => {
        render(
            <List label="今後の予定">
                <ListRow>1月5日の週</ListRow>
                <ListRow>1月12日の週</ListRow>
            </List>,
        );

        const list = screen.getByRole('list', { name: '今後の予定' });
        expect(list).toHaveClass('divide-y', 'divide-border');
        expect(screen.getAllByRole('listitem')).toHaveLength(2);
    });
});
