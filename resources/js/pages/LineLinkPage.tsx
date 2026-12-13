import { useState } from 'react';
import { Button } from '../components/ui/Button';
import { Notice } from '../components/ui/Notice';
import { ApiError, startLineLink, type CurrentUser } from '../lib/api';

type LineLinkPageProps = {
    user: CurrentUser;
    linkToken: string | undefined;
    /** Opens the LINE URL that completes the link. */
    openUrl?: (url: string) => void;
};

const INVALID_LINK = 'リンクが正しくないか、期限が切れています。LINE で公式アカウントにもう一度メッセージを送り、新しいリンクを開いてください。';

function messageFor(error: unknown): string {
    if (error instanceof ApiError && error.status === 422) {
        return INVALID_LINK;
    }

    return '連携を始められませんでした。時間をおいてもう一度お試しください。';
}

/**
 * Opened from the link that the LINE Official Account sends. The resident confirms, and is then sent to LINE,
 * which checks that the LINE account belongs to them and tells this app the result.
 */
export function LineLinkPage({ user, linkToken, openUrl = (url) => window.location.assign(url) }: LineLinkPageProps) {
    const [error, setError] = useState<string | null>(null);
    const [starting, setStarting] = useState(false);

    async function handleStart(token: string) {
        setStarting(true);
        setError(null);

        try {
            openUrl(await startLineLink(token));
        } catch (caught) {
            setError(messageFor(caught));
            setStarting(false);
        }
    }

    return (
        <main id="main" className="mx-auto flex min-h-dvh w-full max-w-sm flex-col justify-center gap-6 px-4 py-12">
            <header className="flex flex-col gap-1">
                <p className="text-[13px] font-medium text-text-secondary">シェアハウス</p>
                <h1 className="text-2xl font-semibold text-text-primary">LINE と連携する</h1>
            </header>
            {user.role !== 'resident' ? (
                <Notice tone="warning">LINE と連携できるのは住人のアカウントだけです。住人のアカウントでログインし直してください。</Notice>
            ) : linkToken === undefined ? (
                <Notice tone="danger">{INVALID_LINK}</Notice>
            ) : (
                <>
                    <p className="text-text-primary">
                        {user.name} さんのアカウントと、この LINE アカウントを連携します。連携すると、ゴミ当番の日の前日に LINE でお知らせが届きます。
                    </p>
                    <p className="text-[13px] text-text-secondary">連携は、アプリの設定画面からいつでも解除できます。</p>
                    {error !== null && <Notice tone="danger">{error}</Notice>}
                    <Button onClick={() => void handleStart(linkToken)} disabled={starting}>
                        {starting ? 'LINE に移動しています…' : '連携する'}
                    </Button>
                </>
            )}
        </main>
    );
}
