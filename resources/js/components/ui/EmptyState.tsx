import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

type EmptyStateProps = {
    icon: LucideIcon;
    title: string;
    description?: string;
    action?: ReactNode;
};

/**
 * Shown when there is no data yet.
 */
export function EmptyState({ icon: Icon, title, description, action }: EmptyStateProps) {
    return (
        <div className="flex flex-col items-center gap-2 px-4 py-10 text-center">
            <Icon aria-hidden="true" className="size-6 text-text-secondary" />
            <p className="font-medium text-text-primary">{title}</p>
            {description !== undefined && <p className="text-[13px] text-text-secondary">{description}</p>}
            {action !== undefined && <div className="mt-2">{action}</div>}
        </div>
    );
}
