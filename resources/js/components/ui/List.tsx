import type { HTMLAttributes, ReactNode } from 'react';
import { cn } from '../../lib/cn';

type ListProps = {
    label?: string;
    children: ReactNode;
};

/**
 * A list separated by lines instead of cards.
 */
export function List({ label, children }: ListProps) {
    return (
        <ul aria-label={label} className="divide-y divide-border">
            {children}
        </ul>
    );
}

export function ListRow({ className, ...props }: HTMLAttributes<HTMLLIElement>) {
    return <li className={cn('flex min-h-12 items-center gap-3 py-3', className)} {...props} />;
}
