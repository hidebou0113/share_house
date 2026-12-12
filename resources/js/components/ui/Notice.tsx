import { CircleAlert, CircleCheck, Info, TriangleAlert, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '../../lib/cn';

type NoticeTone = 'info' | 'warning' | 'danger' | 'success';

const tones: Record<NoticeTone, { icon: LucideIcon; classes: string }> = {
    info: { icon: Info, classes: 'bg-info-light text-info' },
    warning: { icon: TriangleAlert, classes: 'bg-warning-light text-warning' },
    danger: { icon: CircleAlert, classes: 'bg-danger-light text-danger' },
    success: { icon: CircleCheck, classes: 'bg-success-light text-success' },
};

type NoticeProps = {
    tone: NoticeTone;
    children: ReactNode;
    action?: ReactNode;
};

/**
 * A full-width band with an icon and text. Danger notices are announced immediately as alerts.
 */
export function Notice({ tone, children, action }: NoticeProps) {
    const { icon: Icon, classes } = tones[tone];

    return (
        <div
            role={tone === 'danger' ? 'alert' : 'status'}
            className={cn('flex items-start gap-3 rounded-md px-4 py-3', classes)}
        >
            <Icon aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
            <div className="min-w-0 flex-1">{children}</div>
            {action !== undefined && <div className="shrink-0">{action}</div>}
        </div>
    );
}
