import { Link } from '@tanstack/react-router';
import { focusRing } from '../components/ui/focusRing';
import { cn } from '../lib/cn';
import { ACTIVE_OPTIONS, type NavigationItem } from './navigation';

type BottomNavProps = {
    items: NavigationItem[];
    current: NavigationItem | undefined;
};

/**
 * The fixed navigation at the bottom of the screen below 1024px wide. It stays clear of the iPhone home indicator.
 */
export function BottomNav({ items, current }: BottomNavProps) {
    return (
        <nav
            aria-label="メインメニュー"
            className="fixed inset-x-0 bottom-0 z-10 border-t border-border bg-surface pb-[env(safe-area-inset-bottom)] lg:hidden"
        >
            <ul className="flex">
                {items.map((item) => {
                    const isCurrent = item === current;

                    return (
                        <li key={item.to} className="flex-1">
                            <Link
                                to={item.to}
                                activeOptions={ACTIVE_OPTIONS}
                                aria-current={isCurrent ? 'page' : undefined}
                                className={cn(
                                    'flex min-h-14 flex-col items-center justify-center gap-1 text-xs font-medium transition-colors',
                                    isCurrent ? 'text-primary-hover' : 'text-text-secondary hover:text-text-primary',
                                    focusRing,
                                )}
                            >
                                <item.icon aria-hidden="true" className="size-5" />
                                {item.label}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
