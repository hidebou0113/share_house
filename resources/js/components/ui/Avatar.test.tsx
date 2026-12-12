import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { Avatar } from './Avatar';

describe('Avatar', () => {
    it('英字の名前の場合、頭文字を大文字で表示すること', () => {
        render(<Avatar name="alice" />);

        expect(screen.getByRole('img', { name: 'alice' })).toHaveTextContent('A');
    });

    it('日本語の名前の場合、最初の1文字を表示すること', () => {
        render(<Avatar name="鈴木 花子" />);

        expect(screen.getByRole('img', { name: '鈴木 花子' })).toHaveTextContent('鈴');
    });

    it('名前が空の場合、?を表示すること', () => {
        render(<Avatar name=" " />);

        expect(screen.getByRole('img')).toHaveTextContent('?');
    });
});
