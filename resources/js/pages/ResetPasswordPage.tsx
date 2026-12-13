import { useState, type FormEvent } from 'react';
import { Button } from '../components/ui/Button';
import { Field, Input } from '../components/ui/Field';
import { Notice } from '../components/ui/Notice';
import { ApiError, resetPassword, type LoginPortal, type PasswordPurpose } from '../lib/api';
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

/** The words of each purpose; an invitation sets the first password, a reset replaces a forgotten one. */
const TEXTS = {
    reset: {
        title: '新しいパスワードの設定',
        badLink: 'リンクが正しくありません。メールのリンクをもう一度開くか、再設定のリンクを送り直してください。',
        messages: MESSAGES,
        password: '新しいパスワード',
        confirmation: '新しいパスワード（確認）',
        submit: 'パスワードを変更する',
        submitting: '変更しています…',
        done: 'パスワードを変更しました。新しいパスワードでログインしてください。',
        offersNewLink: true,
    },
    invitation: {
        title: 'パスワードの設定',
        badLink: 'リンクが正しくありません。招待メールのリンクをもう一度開いてください。',
        messages: {
            ...MESSAGES,
            link: 'この招待リンクは使えないか、有効期限が切れています。管理者に招待の再送を頼んでください。',
            password: `パスワードを確認してください。${PASSWORD_RULE}確認用にも同じパスワードを入力してください。`,
            other: '設定できませんでした。時間をおいてもう一度お試しください。',
        },
        password: 'パスワード',
        confirmation: 'パスワード（確認）',
        submit: 'パスワードを設定する',
        submitting: '設定しています…',
        done: 'パスワードを設定しました。ログインしてください。',
        offersNewLink: false,
    },
} satisfies Record<PasswordPurpose, unknown>;

type ResetPasswordPageProps = {
    portal: LoginPortal;
    /** From the link in the email; missing when the link was cut short. */
    token?: string;
    email?: string;
    /** Defaults to a forgotten-password reset. */
    purpose?: PasswordPurpose;
};

/**
 * Sets a new password with the link from the reset email.
 */
export function ResetPasswordPage({ portal, token, email, purpose = 'reset' }: ResetPasswordPageProps) {
    const [password, setPassword] = useState('');
    const [passwordConfirmation, setPasswordConfirmation] = useState('');
    const [failure, setFailure] = useState<Failure | null>(null);
    const [submitting, setSubmitting] = useState(false);
    const [done, setDone] = useState(false);
    const pages = PASSWORD_PAGES[portal];
    const texts = TEXTS[purpose];

    if (token === undefined || email === undefined) {
        return (
            <PasswordPageLayout portal={portal} title={texts.title}>
                <Notice tone="danger">{texts.badLink}</Notice>
                {texts.offersNewLink && (
                    <a href={pages.forgot} className="self-center text-sm text-primary underline">
                        再設定のリンクを送る
                    </a>
                )}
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
            await resetPassword(
                {
                    token: resetToken,
                    email: resetEmail,
                    password,
                    passwordConfirmation,
                },
                purpose,
            );
            setDone(true);
        } catch (caught) {
            setFailure(failureOf(caught));
        } finally {
            setSubmitting(false);
        }
    }

    if (done) {
        return (
            <PasswordPageLayout portal={portal} title={texts.title}>
                <Notice tone="success">{texts.done}</Notice>
                <a href={pages.login} className="self-center text-sm text-primary underline">
                    ログイン画面へ
                </a>
            </PasswordPageLayout>
        );
    }

    return (
        <PasswordPageLayout portal={portal} title={texts.title}>
            <form className="flex flex-col gap-5" onSubmit={(event) => void handleSubmit(event)} noValidate>
                {failure !== null && <Notice tone="danger">{texts.messages[failure]}</Notice>}
                <Field label={texts.password} hint={PASSWORD_RULE}>
                    <Input
                        type="password"
                        name="password"
                        autoComplete="new-password"
                        required
                        value={password}
                        onChange={(event) => setPassword(event.target.value)}
                    />
                </Field>
                <Field label={texts.confirmation}>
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
                    {submitting ? texts.submitting : texts.submit}
                </Button>
            </form>
            {failure === 'link' && texts.offersNewLink && (
                <a href={pages.forgot} className="self-center text-sm text-primary underline">
                    再設定のリンクを送る
                </a>
            )}
        </PasswordPageLayout>
    );
}
