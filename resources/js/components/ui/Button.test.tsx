import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { Button } from './Button';

describe('Button', () => {
    it('種類を指定しない場合、primaryの見た目でtype=buttonになること', () => {
        render(<Button>保存</Button>);

        const button = screen.getByRole('button', { name: '保存' });
        expect(button).toHaveAttribute('type', 'button');
        expect(button).toHaveClass('bg-primary', 'text-white');
    });

    it('ホバーした場合、背景を一段濃くするクラスを持つこと', () => {
        render(<Button>保存</Button>);

        expect(screen.getByRole('button')).toHaveClass('hover:bg-primary-hover');
    });

    it('キーボードでフォーカスした場合、primaryの輪を表示するクラスを持つこと', () => {
        render(<Button>保存</Button>);

        const button = screen.getByRole('button');
        button.focus();

        expect(button).toHaveFocus();
        expect(button).toHaveClass('focus-visible:outline-2', 'focus-visible:outline-solid', 'focus-visible:outline-primary');
        expect(button).not.toHaveClass('outline-none');
    });

    it('無効の場合、クリックしても処理が呼ばれないこと', () => {
        const onClick = vi.fn();
        render(
            <Button disabled onClick={onClick}>
                保存
            </Button>,
        );

        fireEvent.click(screen.getByRole('button'));

        expect(screen.getByRole('button')).toBeDisabled();
        expect(onClick).not.toHaveBeenCalled();
    });

    it('無効の場合、半透明にしてカーソルを変えるクラスを持つこと', () => {
        render(<Button disabled>保存</Button>);

        expect(screen.getByRole('button')).toHaveClass('disabled:opacity-50', 'disabled:cursor-not-allowed');
    });

    it('dangerを指定した場合、danger色の背景でホバーすると一段濃くなること', () => {
        render(<Button variant="danger">削除</Button>);

        expect(screen.getByRole('button')).toHaveClass('bg-danger', 'hover:bg-danger-hover');
    });

    it('operatorを指定した場合、管理者用の濃い色の見た目になること', () => {
        render(<Button variant="operator">ログイン</Button>);

        expect(screen.getByRole('button')).toHaveClass('bg-operator', 'text-white', 'hover:bg-operator-hover');
    });
});
