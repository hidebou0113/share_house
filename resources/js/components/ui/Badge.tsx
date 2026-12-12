import type { ReactNode } from 'react';
import { cn } from '../../lib/cn';

type BadgeTone = 'neutral' | 'primary' | 'warning' | 'danger' | 'info';

const toneClasses: Record<BadgeTone, string> = {
    neutral: 'bg-background text-text-primary border border-border',
    primary: 'bg-primary-light text-primary-hover',
    warning: 'bg-warning-light text-warning',
    danger: 'bg-danger-light text-danger',
    info: 'bg-info-light text-info',
};

type BadgeProps = {
    tone?: BadgeTone;
    icon?: ReactNode;
    children: ReactNode;
};

/**
 * A short label such as a garbage type or a reminder state. The text carries the meaning, not the color.
 */
export function Badge({ tone = 'neutral', icon, children }: BadgeProps) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded-sm px-2 py-0.5 text-xs font-medium',
                toneClasses[tone],
            )}
        >
            {icon !== undefined && (
                <span aria-hidden="true" className="inline-flex size-3.5 items-center">
                    {icon}
                </span>
            )}
            {children}
        </span>
    );
}
