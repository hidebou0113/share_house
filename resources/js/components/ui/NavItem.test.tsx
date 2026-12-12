import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { NavItem } from './NavItem';

describe('NavItem', () => {
    it('表示中のページの場合、aria-current=pageと薄緑の背景になること', () => {
        render(
            <NavItem href="/resident" current>
                ホーム
            </NavItem>,
        );

        const link = screen.getByRole('link', { name: 'ホーム' });
        expect(link).toHaveAttribute('aria-current', 'page');
        expect(link).toHaveClass('bg-primary-light', 'text-primary-hover');
    });

    it('表示中でないページの場合、aria-currentを付けずホバーで背景を変えること', () => {
        render(<NavItem href="/resident/schedule">予定</NavItem>);

        const link = screen.getByRole('link', { name: '予定' });
        expect(link).not.toHaveAttribute('aria-current');
        expect(link).toHaveClass('hover:bg-background');
    });

    it('キーボードでフォーカスした場合、primaryの輪を表示するクラスを持つこと', () => {
        render(<NavItem href="/resident">ホーム</NavItem>);

        const link = screen.getByRole('link');
        link.focus();

        expect(link).toHaveFocus();
        expect(link).toHaveClass('focus-visible:outline-primary');
    });
});
