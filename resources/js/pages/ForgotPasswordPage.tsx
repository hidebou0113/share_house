import { useState, type FormEvent } from 'react';
import { Button } from '../components/ui/Button';
import { Field, Input } from '../components/ui/Field';
import { Notice } from '../components/ui/Notice';
import { ApiError, requestPasswordReset, type LoginPortal } from '../lib/api';
import { PASSWORD_PAGES } from '../lib/auth';
import { PasswordPageLayout } from './PasswordPageLayout';

function messageFor(error: unknown): string {
    if (error instanceof ApiError && error.status === 422) {
        return 'メールアドレスを正しい形式で入力してください。';
    }

    if (error instanceof ApiError && error.status === 429) {
        return '送信の回数が多すぎます。しばらく待ってからもう一度お試しください。';
    }

    return '送信できませんでした。時間をおいてもう一度お試しください。';
}

/**
 * Asks for the email address to send a password reset link to.
 */
export function ForgotPasswordPage({ portal }: { portal: LoginPortal }) {
    const [email, setEmail] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [submitting, setSubmitting] = useState(false);
    const [sent, setSent] = useState(false);

    async function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setSubmitting(true);
        setError(null);

        try {
            await requestPasswordReset(email);
            setSent(true);
        } catch (caught) {
            setError(messageFor(caught));
        } finally {
            setSubmitting(false);
        }
    }

    const backToLogin = (
        <a href={PASSWORD_PAGES[portal].login} className="self-center text-sm text-primary underline">
            ログイン画面に戻る
        </a>
    );

    if (sent) {
        return (
            <PasswordPageLayout portal={portal} title="パスワードの再設定">
                <Notice tone="success">
                    入力したメールアドレスが登録されている場合は、再設定のリンクを送りました。メールを確認してください。リンクの有効期限は60分です。
                </Notice>
                {backToLogin}
            </PasswordPageLayout>
        );
    }

    return (
        <PasswordPageLayout portal={portal} title="パスワードの再設定">
            <p className="text-sm text-text-secondary">
                登録しているメールアドレスを入力してください。パスワードを再設定するためのリンクを送ります。
            </p>
            <form className="flex flex-col gap-5" onSubmit={(event) => void handleSubmit(event)} noValidate>
                {error !== null && <Notice tone="danger">{error}</Notice>}
                <Field label="メールアドレス">
                    <Input
                        type="email"
                        name="email"
                        autoComplete="email"
                        required
                        value={email}
                        onChange={(event) => setEmail(event.target.value)}
                    />
                </Field>
                <Button type="submit" variant={portal === 'admin' ? 'operator' : 'primary'} disabled={submitting}>
                    {submitting ? '送信しています…' : '再設定のリンクを送る'}
                </Button>
            </form>
            {backToLogin}
        </PasswordPageLayout>
    );
}
