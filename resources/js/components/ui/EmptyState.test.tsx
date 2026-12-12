import { render, screen } from '@testing-library/react';
import { Inbox } from 'lucide-react';
import { describe, expect, it } from 'vitest';
import { EmptyState } from './EmptyState';

describe('EmptyState', () => {
    it('データがない場合、見出しと説明と操作を表示すること', () => {
        render(
            <EmptyState
                icon={Inbox}
                title="通知の履歴はまだありません"
                description="最初の通知を送ると、ここに表示されます"
                action={<button type="button">更新</button>}
            />,
        );

        expect(screen.getByText('通知の履歴はまだありません')).toBeInTheDocument();
        expect(screen.getByText('最初の通知を送ると、ここに表示されます')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: '更新' })).toBeInTheDocument();
    });
});
