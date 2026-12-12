import type { AnchorHTMLAttributes, ReactNode } from 'react';
import { cn } from '../../lib/cn';
import { focusRing } from './focusRing';

type NavItemProps = AnchorHTMLAttributes<HTMLAnchorElement> & {
    href: string;
    current?: boolean;
    icon?: ReactNode;
    children: ReactNode;
};

/**
 * A navigation link. The page being shown gets aria-current="page" and the light green highlight.
 */
export function NavItem({ current = false, icon, children, className, ...props }: NavItemProps) {
    return (
        <a
            aria-current={current ? 'page' : undefined}
            className={cn(
                'flex min-h-11 items-center gap-3 rounded-sm px-3 text-sm font-medium transition-colors',
                current
                    ? 'bg-primary-light text-primary-hover'
                    : 'text-text-primary hover:bg-background hover:text-text-primary',
                focusRing,
                className,
            )}
            {...props}
        >
            {icon !== undefined && (
                <span aria-hidden="true" className="inline-flex size-4 items-center">
                    {icon}
                </span>
            )}
            {children}
        </a>
    );
}
