import { useState, type FormEvent } from 'react';
import { Button } from '../components/ui/Button';
import { Field, Input } from '../components/ui/Field';
import { Notice } from '../components/ui/Notice';
import { ApiError, resetPassword, type LoginPortal } from '../lib/api';
import { PASSWORD_PAGES } from '../lib/auth';
import { PasswordPageLayout } from './PasswordPageLayout';

const PASSWORD_RULE = '12文字以上で、英字と数字をどちらも含めてください。';

type Failure = 'link' | 'password' | 'tooMany' | 'other';

function failureOf(error: unknown): Failure {
    if (error instanceof ApiError && error.status === 422 && error.fields.includes('token')) {
        return 'link';
    }

    if (error instanceof ApiError && error.status === 422) {
        return 'password';
    }

    if (error instanceof ApiError && error.status === 429) {
        return 'tooMany';
    }

    return 'other';
}

const MESSAGES: Record<Failure, string> = {
    link: 'このリンクは使えないか、有効期限が切れています。もう一度、再設定のリンクを送ってください。',
    password: `新しいパスワードを確認してください。${PASSWORD_RULE}確認用にも同じパスワードを入力してください。`,
    tooMany: '試行回数が多すぎます。しばらく待ってからもう一度お試しください。',
    other: '再設定できませんでした。時間をおいてもう一度お試しください。',
};

type ResetPasswordPageProps = {
    portal: LoginPortal;
    /** From the link in the email; missing when the link was cut short. */
    token?: string;
    email?: string;
};

/**
 * Sets a new password with the link from the reset email.
 */
export function ResetPasswordPage({ portal, token, email }: ResetPasswordPageProps) {
    const [password, setPassword] = useState('');
    const [passwordConfirmation, setPasswordConfirmation] = useState('');
    const [failure, setFailure] = useState<Failure | null>(null);
    const [submitting, setSubmitting] = useState(false);
    const [done, setDone] = useState(false);
    const pages = PASSWORD_PAGES[portal];

    if (token === undefined || email === undefined) {
        return (
            <PasswordPageLayout portal={portal} title="新しいパスワードの設定">
                <Notice tone="danger">
                    リンクが正しくありません。メールのリンクをもう一度開くか、再設定のリンクを送り直してください。
                </Notice>
                <a href={pages.forgot} className="self-center text-sm text-primary underline">
                    再設定のリンクを送る
                </a>
            </PasswordPageLayout>
        );
    }

    const resetToken = token;
    const resetEmail = email;

    async function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setSubmitting(true);
        setFailure(null);

        try {
            await resetPassword({
                token: resetToken,
                email: resetEmail,
                password,
                passwordConfirmation,
            });
            setDone(true);
        } catch (caught) {
            setFailure(failureOf(caught));
        } finally {
            setSubmitting(false);
        }
    }

    if (done) {
        return (
            <PasswordPageLayout portal={portal} title="新しいパスワードの設定">
                <Notice tone="success">パスワードを変更しました。新しいパスワードでログインしてください。</Notice>
                <a href={pages.login} className="self-center text-sm text-primary underline">
                    ログイン画面へ
                </a>
            </PasswordPageLayout>
        );
    }

    return (
        <PasswordPageLayout portal={portal} title="新しいパスワードの設定">
            <form className="flex flex-col gap-5" onSubmit={(event) => void handleSubmit(event)} noValidate>
                {failure !== null && <Notice tone="danger">{MESSAGES[failure]}</Notice>}
                <Field label="新しいパスワード" hint={PASSWORD_RULE}>
                    <Input
                        type="password"
                        name="password"
                        autoComplete="new-password"
                        required
                        value={password}
                        onChange={(event) => setPassword(event.target.value)}
                    />
                </Field>
                <Field label="新しいパスワード（確認）">
                    <Input
                        type="password"
                        name="password_confirmation"
                        autoComplete="new-password"
                        required
                        value={passwordConfirmation}
                        onChange={(event) => setPasswordConfirmation(event.target.value)}
                    />
                </Field>
                <Button type="submit" variant={portal === 'admin' ? 'operator' : 'primary'} disabled={submitting}>
                    {submitting ? '変更しています…' : 'パスワードを変更する'}
                </Button>
            </form>
            {failure === 'link' && (
                <a href={pages.forgot} className="self-center text-sm text-primary underline">
                    再設定のリンクを送る
                </a>
            )}
        </PasswordPageLayout>
    );
}
