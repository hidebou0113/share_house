import type { ButtonHTMLAttributes } from 'react';
import { cn } from '../../lib/cn';
import { disabledLook, focusRing } from './focusRing';

type ButtonVariant = 'primary' | 'secondary' | 'ghost' | 'danger' | 'operator';
type ButtonSize = 'sm' | 'md';

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & {
    variant?: ButtonVariant;
    size?: ButtonSize;
};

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

export function Button({ variant = 'primary', size = 'md', type = 'button', className, ...props }: ButtonProps) {
    return (
        <button
            type={type}
            className={cn(
                'inline-flex items-center justify-center gap-2 rounded-sm font-medium transition-colors',
                variantClasses[variant],
                sizeClasses[size],
                focusRing,
                disabledLook,
                className,
            )}
            {...props}
        />
    );
}
