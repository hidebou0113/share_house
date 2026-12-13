import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { json, noContent, stubApi } from '../test/fakeApi';
import { LoginPage } from './LoginPage';

function submit(email = 'hanako@example.com', password = 'password') {
    fireEvent.change(screen.getByLabelText('メールアドレス'), { target: { value: email } });
    fireEvent.change(screen.getByLabelText('パスワード'), { target: { value: password } });
    fireEvent.click(screen.getByRole('button', { name: 'ログイン' }));
}

function stubLogin(status: number) {
    stubApi({
        'GET /sanctum/csrf-cookie': () => noContent(),
        'POST /api/login': () => json(status, { message: 'error' }),
    });
}

describe('LoginPage', () => {
    it('メールアドレスかパスワードが違う場合、どちらが違うかを言わないエラーを表示すること', async () => {
        stubLogin(422);
        render(<LoginPage portal="resident" onSignedIn={vi.fn()} />);

        submit();

        expect(await screen.findByRole('alert')).toHaveTextContent('メールアドレスまたはパスワードが正しくありません。');
    });

    it('試行回数の上限を超えた場合、しばらく待つよう表示すること', async () => {
        stubLogin(429);
        render(<LoginPage portal="resident" onSignedIn={vi.fn()} />);

        submit();

        expect(await screen.findByRole('alert')).toHaveTextContent('ログインの試行回数が多すぎます。');
    });

    it('サーバーに接続できない場合、時間をおくよう表示すること', async () => {
        stubApi({
            'GET /sanctum/csrf-cookie': () => {
                throw new TypeError('Network request failed.');
            },
        });
        render(<LoginPage portal="resident" onSignedIn={vi.fn()} />);

        submit();

        expect(await screen.findByRole('alert')).toHaveTextContent('ログインできませんでした。');
    });

    it('送信中の場合、ボタンを押せなくすること', async () => {
        stubApi({
            'GET /sanctum/csrf-cookie': () => new Promise<Response>(() => undefined),
        });
        render(<LoginPage portal="resident" onSignedIn={vi.fn()} />);

        submit();

        expect(await screen.findByRole('button', { name: 'ログインしています…' })).toBeDisabled();
    });

    it('入力欄の場合、ブラウザの自動入力に対応する属性を持つこと', () => {
        render(<LoginPage portal="resident" onSignedIn={vi.fn()} />);

        expect(screen.getByLabelText('メールアドレス')).toHaveAttribute('autocomplete', 'email');
        expect(screen.getByLabelText('パスワード')).toHaveAttribute('autocomplete', 'current-password');
    });

    it('管理者のログイン画面の場合、管理者のパスワード再設定へのリンクを出すこと', () => {
        render(<LoginPage portal="admin" onSignedIn={vi.fn()} />);

        expect(screen.getByRole('link', { name: 'パスワードを忘れた場合' })).toHaveAttribute(
            'href',
            '/admin/forgot-password',
        );
    });

    it('管理者のログイン画面の場合、管理者用の帯と濃い色のボタンを出すこと', () => {
        render(<LoginPage portal="admin" onSignedIn={vi.fn()} />);

        expect(screen.getByText('管理者用')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'ログイン' })).toHaveClass('bg-operator');
    });

    it('住人のログイン画面の場合、管理者用の帯を出さないこと', () => {
        render(<LoginPage portal="resident" onSignedIn={vi.fn()} />);

        expect(screen.queryByText('管理者用')).not.toBeInTheDocument();
    });
});
