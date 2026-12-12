import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { Notice } from './Notice';

describe('Notice', () => {
    it('infoの場合、statusとして文字とアイコンを表示すること', () => {
        const { container } = render(<Notice tone="info">LINE連携をすると当番の通知が届きます</Notice>);

        expect(screen.getByRole('status')).toHaveTextContent('LINE連携をすると当番の通知が届きます');
        expect(screen.getByRole('status')).toHaveClass('bg-info-light', 'text-info');
        expect(container.querySelector('svg[aria-hidden="true"]')).not.toBeNull();
    });

    it('dangerの場合、alertとしてすぐ読み上げられること', () => {
        render(<Notice tone="danger">保存できませんでした</Notice>);

        expect(screen.getByRole('alert')).toHaveTextContent('保存できませんでした');
    });

    it('warningの場合、warningの色になること', () => {
        render(<Notice tone="warning">この日は通知しません</Notice>);

        expect(screen.getByRole('status')).toHaveClass('bg-warning-light', 'text-warning');
    });

    it('操作を指定した場合、文字の横に表示すること', () => {
        render(
            <Notice tone="info" action={<button type="button">連携する</button>}>
                LINE未連携です
            </Notice>,
        );

        expect(screen.getByRole('button', { name: '連携する' })).toBeInTheDocument();
    });
});
