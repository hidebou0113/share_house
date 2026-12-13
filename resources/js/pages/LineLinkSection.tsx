import { CircleCheck, CircleDashed } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '../components/ui/Badge';
import { Button } from '../components/ui/Button';
import { Notice } from '../components/ui/Notice';
import { Section } from '../components/ui/Section';

type LineLinkSectionProps = {
    linked: boolean;
    /** The LINE Official Account's friend-add URL. Without it, the steps are shown as text only. */
    friendUrl: string | undefined;
    onUnlink: () => void;
    unlinking: boolean;
    error: string | null;
};

/**
 * The LINE link state on the settings screen: how to link when not linked, and how to unlink when linked.
 */
export function LineLinkSection({ linked, friendUrl, onUnlink, unlinking, error }: LineLinkSectionProps) {
    const [confirming, setConfirming] = useState(false);

    return (
        <Section title="LINE 連携">
            <div>
                {linked ? (
                    <Badge tone="primary" icon={<CircleCheck className="size-3.5" />}>
                        連携済み
                    </Badge>
                ) : (
                    <Badge icon={<CircleDashed className="size-3.5" />}>未連携</Badge>
                )}
            </div>
            {linked ? (
                <>
                    <p className="text-text-primary">ゴミ当番の日の前日に、LINE でお知らせが届きます。</p>
                    {error !== null && <Notice tone="danger">{error}</Notice>}
                    {confirming ? (
                        <div className="flex flex-col gap-3">
                            <p className="text-text-primary">連携を解除すると、当番のお知らせが LINE に届かなくなります。解除しますか？</p>
                            <div className="flex flex-wrap gap-2">
                                <Button variant="danger" onClick={onUnlink} disabled={unlinking}>
                                    解除する
                                </Button>
                                <Button variant="secondary" onClick={() => setConfirming(false)} disabled={unlinking}>
                                    やめる
                                </Button>
                            </div>
                        </div>
                    ) : (
                        <div>
                            <Button variant="secondary" onClick={() => setConfirming(true)}>
                                連携を解除する
                            </Button>
                        </div>
                    )}
                </>
            ) : (
                <ol className="flex list-decimal flex-col gap-2 pl-5 text-text-primary">
                    <li>
                        {friendUrl !== undefined ? (
                            <a href={friendUrl} className="font-medium text-primary underline" target="_blank" rel="noreferrer">
                                シェアハウスの LINE 公式アカウントを友だち追加する
                            </a>
                        ) : (
                            'シェアハウスの LINE 公式アカウントを友だち追加する'
                        )}
                    </li>
                    <li>公式アカウントとのトークで、何かメッセージを送る</li>
                    <li>届いたリンクを開いて、「連携する」を押す</li>
                </ol>
            )}
        </Section>
    );
}
