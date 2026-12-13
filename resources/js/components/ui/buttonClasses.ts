import { cn } from '../../lib/cn';
import { disabledLook, focusRing } from './focusRing';

export type ButtonVariant = 'primary' | 'secondary' | 'ghost' | 'danger' | 'operator';
export type ButtonSize = 'sm' | 'md';

const variantClasses: Record<ButtonVariant, string> = {
    primary: 'bg-primary text-white hover:bg-primary-hover',
    secondary: 'border border-border-strong bg-surface text-text-primary hover:bg-background',
    ghost: 'bg-transparent text-text-primary hover:bg-primary-light hover:text-primary-hover',
    danger: 'bg-danger text-white hover:bg-danger-hover',
    /** The main action on the pages of the master and administrator accounts. */
    operator: 'bg-operator text-white hover:bg-operator-hover',
};

const sizeClasses: Record<ButtonSize, string> = {
    sm: 'min-h-9 px-3 text-[13px]',
    md: 'min-h-11 px-4 text-sm',
};

/**
 * The look of a button, for a link that moves to another page but should read as the page's main action.
 */
export function buttonClasses(variant: ButtonVariant = 'primary', size: ButtonSize = 'md'): string {
    return cn(
        'inline-flex items-center justify-center gap-2 rounded-sm font-medium transition-colors',
        variantClasses[variant],
        sizeClasses[size],
        focusRing,
        disabledLook,
    );
}
