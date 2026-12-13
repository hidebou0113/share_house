import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { LineLinkSection } from './LineLinkSection';

const FRIEND_URL = 'https://line.me/R/ti/p/@example';

function renderSection(props: Partial<Parameters<typeof LineLinkSection>[0]> = {}) {
    const onUnlink = vi.fn();

    render(
        <LineLinkSection linked={false} friendUrl={FRIEND_URL} onUnlink={onUnlink} unlinking={false} error={null} {...props} />,
    );

    return onUnlink;
}

describe('LineLinkSection', () => {
    it('未連携の場合、未連携と表示し友だち追加から連携までの手順を出すこと', () => {
        renderSection();

        expect(screen.getByText('未連携')).toBeInTheDocument();
        expect(screen.getAllByRole('listitem')).toHaveLength(3);
        expect(screen.queryByRole('button', { name: '連携を解除する' })).not.toBeInTheDocument();
    });

    it('未連携で友だち追加のURLがある場合、そのURLへのリンクを出すこと', () => {
        renderSection();

        expect(screen.getByRole('link', { name: 'シェアハウスの LINE 公式アカウントを友だち追加する' })).toHaveAttribute(
            'href',
            FRIEND_URL,
        );
    });

    it('未連携で友だち追加のURLがない場合、リンクにせず文章で手順を出すこと', () => {
        renderSection({ friendUrl: undefined });

        expect(screen.queryByRole('link')).not.toBeInTheDocument();
        expect(screen.getByText('シェアハウスの LINE 公式アカウントを友だち追加する')).toBeInTheDocument();
    });

    it('連携済みの場合、連携済みと表示し手順は出さないこと', () => {
        renderSection({ linked: true });

        expect(screen.getByText('連携済み')).toBeInTheDocument();
        expect(screen.queryByRole('list')).not.toBeInTheDocument();
    });

    it('連携を解除するを押しただけの場合、確認を出して解除はしないこと', () => {
        const onUnlink = renderSection({ linked: true });

        fireEvent.click(screen.getByRole('button', { name: '連携を解除する' }));

        expect(screen.getByText(/解除しますか？/)).toBeInTheDocument();
        expect(onUnlink).not.toHaveBeenCalled();
    });

    it('確認で解除するを押した場合、解除すること', () => {
        const onUnlink = renderSection({ linked: true });

        fireEvent.click(screen.getByRole('button', { name: '連携を解除する' }));
        fireEvent.click(screen.getByRole('button', { name: '解除する' }));

        expect(onUnlink).toHaveBeenCalledTimes(1);
    });

    it('確認でやめるを押した場合、解除せずに元の表示に戻ること', () => {
        const onUnlink = renderSection({ linked: true });

        fireEvent.click(screen.getByRole('button', { name: '連携を解除する' }));
        fireEvent.click(screen.getByRole('button', { name: 'やめる' }));

        expect(onUnlink).not.toHaveBeenCalled();
        expect(screen.getByRole('button', { name: '連携を解除する' })).toBeInTheDocument();
    });

    it('解除に失敗した場合、エラーを表示すること', () => {
        renderSection({ linked: true, error: 'LINE 連携を解除できませんでした。' });

        expect(screen.getByRole('alert')).toHaveTextContent('LINE 連携を解除できませんでした。');
    });
});
