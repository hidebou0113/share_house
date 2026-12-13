import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { json, noContent, stubApi } from '../test/fakeApi';
import { ForgotPasswordPage } from './ForgotPasswordPage';

function submit(email = 'hanako@example.com') {
    fireEvent.change(screen.getByLabelText('メールアドレス'), { target: { value: email } });
    fireEvent.click(screen.getByRole('button', { name: '再設定のリンクを送る' }));
}

describe('ForgotPasswordPage', () => {
    it('送信に成功した場合、登録の有無を言わずにメールを確認するよう表示すること', async () => {
        const fetchMock = stubApi({
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/forgot-password': () => noContent(),
        });
        render(<ForgotPasswordPage portal="resident" />);

        submit();

        expect(await screen.findByRole('status')).toHaveTextContent('入力したメールアドレスが登録されている場合は');
        expect(fetchMock).toHaveBeenCalledWith(
            '/api/forgot-password',
            expect.objectContaining({ body: JSON.stringify({ email: 'hanako@example.com' }) }),
        );
    });

    it('送信の回数が多すぎる場合、しばらく待つよう表示すること', async () => {
        stubApi({
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/forgot-password': () => json(429, { message: 'Too Many Attempts.' }),
        });
        render(<ForgotPasswordPage portal="resident" />);

        submit();

        expect(await screen.findByRole('alert')).toHaveTextContent('しばらく待ってから');
    });

    it('管理者の場合、管理者のログイン画面に戻るリンクを出すこと', () => {
        render(<ForgotPasswordPage portal="admin" />);

        expect(screen.getByRole('link', { name: 'ログイン画面に戻る' })).toHaveAttribute('href', '/admin/login');
    });

    it('管理者の場合、管理者用の帯を出すこと', () => {
        render(<ForgotPasswordPage portal="admin" />);

        expect(screen.getByText('管理者用')).toBeInTheDocument();
    });
});
