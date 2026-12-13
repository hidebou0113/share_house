import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { json, noContent, stubApi } from '../test/fakeApi';
import { ResetPasswordPage } from './ResetPasswordPage';

function submit(password = 'new-password-2026', confirmation = password) {
    fireEvent.change(screen.getByLabelText('新しいパスワード'), { target: { value: password } });
    fireEvent.change(screen.getByLabelText('新しいパスワード（確認）'), { target: { value: confirmation } });
    fireEvent.click(screen.getByRole('button', { name: 'パスワードを変更する' }));
}

function stubReset(answer: () => Response) {
    return stubApi({
        'GET /sanctum/csrf-cookie': () => noContent(),
        'POST /api/reset-password': answer,
    });
}

describe('ResetPasswordPage', () => {
    it('変更に成功した場合、ログイン画面へのリンクを出すこと', async () => {
        const fetchMock = stubReset(() => noContent());
        render(<ResetPasswordPage portal="resident" token="abc" email="hanako@example.com" />);

        submit();

        expect(await screen.findByRole('link', { name: 'ログイン画面へ' })).toHaveAttribute('href', '/resident/login');
        expect(fetchMock).toHaveBeenCalledWith(
            '/api/reset-password',
            expect.objectContaining({
                body: JSON.stringify({
                    token: 'abc',
                    email: 'hanako@example.com',
                    password: 'new-password-2026',
                    password_confirmation: 'new-password-2026',
                }),
            }),
        );
    });

    it('リンクが無効な場合、リンクを送り直すよう表示すること', async () => {
        stubReset(() => json(422, { message: 'invalid', errors: { token: ['invalid'] } }));
        render(<ResetPasswordPage portal="admin" token="abc" email="admin@example.com" />);

        submit();

        expect(await screen.findByRole('alert')).toHaveTextContent('有効期限が切れています');
        expect(screen.getByRole('link', { name: '再設定のリンクを送る' })).toHaveAttribute(
            'href',
            '/admin/forgot-password',
        );
    });

    it('パスワードが決まりに合わない場合、パスワードの決まりを表示すること', async () => {
        stubReset(() => json(422, { message: 'invalid', errors: { password: ['invalid'] } }));
        render(<ResetPasswordPage portal="resident" token="abc" email="hanako@example.com" />);

        submit('short');

        expect(await screen.findByRole('alert')).toHaveTextContent('12文字以上で、英字と数字をどちらも含めてください。');
    });

    it('リンクにトークンがない場合、入力欄を出さずにリンクが正しくないと表示すること', () => {
        render(<ResetPasswordPage portal="resident" email="hanako@example.com" />);

        expect(screen.getByRole('alert')).toHaveTextContent('リンクが正しくありません。');
        expect(screen.queryByLabelText('新しいパスワード')).not.toBeInTheDocument();
    });
});
