import { useState, type FormEvent } from 'react';
import { Button } from '../components/ui/Button';
import { Field, Input } from '../components/ui/Field';
import { Notice } from '../components/ui/Notice';
import { ApiError, logIn, type CurrentUser, type LoginPortal } from '../lib/api';
import { PASSWORD_PAGES } from '../lib/auth';

type LoginPageProps = {
    portal: LoginPortal;
    onSignedIn: (user: CurrentUser) => void | Promise<void>;
    /** Shown above the form, such as why the page asks to sign in. */
    notice?: string;
};

/**
 * The message for a failed sign-in. Wrong credentials and moved-out accounts get the same message, as the API intends.
 */
function messageFor(error: unknown): string {
    if (error instanceof ApiError && error.status === 422) {
        return 'メールアドレスまたはパスワードが正しくありません。';
    }

    if (error instanceof ApiError && error.status === 429) {
        return 'ログインの試行回数が多すぎます。しばらく待ってからもう一度お試しください。';
    }

    return 'ログインできませんでした。時間をおいてもう一度お試しください。';
}

const TITLES: Record<LoginPortal, string> = {
    admin: '管理者のログイン',
    resident: '住人のログイン',
};

export function LoginPage({ portal, onSignedIn, notice }: LoginPageProps) {
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [submitting, setSubmitting] = useState(false);

    async function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setSubmitting(true);
        setError(null);

        try {
            await onSignedIn(await logIn(email, password, portal));
        } catch (caught) {
            setError(messageFor(caught));
            setSubmitting(false);
        }
    }

    return (
        <main id="main" className="mx-auto flex min-h-dvh w-full max-w-sm flex-col justify-center gap-8 px-4 py-12">
            <header className="flex flex-col gap-1">
                <p className="text-[13px] font-medium text-text-secondary">シェアハウス</p>
                <h1 className="text-2xl font-semibold text-text-primary">{TITLES[portal]}</h1>
            </header>
            {notice !== undefined && <Notice tone="info">{notice}</Notice>}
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
                <Field label="パスワード">
                    <Input
                        type="password"
                        name="password"
                        autoComplete="current-password"
                        required
                        value={password}
                        onChange={(event) => setPassword(event.target.value)}
                    />
                </Field>
                <Button type="submit" disabled={submitting}>
                    {submitting ? 'ログインしています…' : 'ログイン'}
                </Button>
            </form>
            <a href={PASSWORD_PAGES[portal].forgot} className="self-center text-sm text-primary underline">
                パスワードを忘れた場合
            </a>
        </main>
    );
}
