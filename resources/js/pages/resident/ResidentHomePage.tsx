import { Link } from '@tanstack/react-router';
import { House } from 'lucide-react';
import { EmptyState } from '../../components/ui/EmptyState';
import { focusRing } from '../../components/ui/focusRing';
import { Notice } from '../../components/ui/Notice';
import { cn } from '../../lib/cn';

type ResidentHomePageProps = {
    lineLinked: boolean;
};

export function ResidentHomePage({ lineLinked }: ResidentHomePageProps) {
    return (
        <>
            {!lineLinked && (
                <Notice
                    tone="info"
                    action={
                        <Link
                            to="/resident/settings"
                            className={cn('inline-flex min-h-11 items-center rounded-sm px-2 font-medium underline', focusRing)}
                        >
                            連携する
                        </Link>
                    }
                >
                    LINE連携をすると当番の通知が届きます
                </Notice>
            )}
            <EmptyState icon={House} title="ホーム画面は準備中です" description="今週の当番と次の収集日が、ここに表示されるようになります。" />
        </>
    );
}
