import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { Badge } from './Badge';

describe('Badge', () => {
    it('種類を指定しない場合、neutralの見た目で文字を表示すること', () => {
        render(<Badge>未送信</Badge>);

        expect(screen.getByText('未送信')).toHaveClass('bg-background', 'text-text-primary');
    });

    it('primaryを指定した場合、薄緑の背景に濃い緑の文字になること', () => {
        render(<Badge tone="primary">燃えるゴミ</Badge>);

        expect(screen.getByText('燃えるゴミ')).toHaveClass('bg-primary-light', 'text-primary-hover');
    });

    it('アイコンを指定した場合、アイコンを読み上げ対象から外すこと', () => {
        const { container } = render(<Badge icon={<svg />}>送信済み</Badge>);

        expect(container.querySelector('[aria-hidden="true"] svg')).not.toBeNull();
    });
});
