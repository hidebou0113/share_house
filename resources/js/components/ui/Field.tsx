import { createContext, useContext, useId, type InputHTMLAttributes, type ReactNode, type SelectHTMLAttributes } from 'react';
import { cn } from '../../lib/cn';
import { disabledLook, focusRing } from './focusRing';

type FieldContextValue = {
    id: string;
    describedBy: string | undefined;
    invalid: boolean;
};

const FieldContext = createContext<FieldContextValue | null>(null);

type FieldProps = {
    label: string;
    hint?: string;
    error?: string;
    children: ReactNode;
};

/**
 * Groups a label, a hint and an error with one Input or Select, and connects them for screen readers.
 */
export function Field({ label, hint, error, children }: FieldProps) {
    const id = useId();
    const hintId = hint === undefined ? undefined : `${id}-hint`;
    const errorId = error === undefined ? undefined : `${id}-error`;
    const describedBy = [hintId, errorId].filter(Boolean).join(' ') || undefined;

    return (
        <FieldContext value={{ id, describedBy, invalid: error !== undefined }}>
            <div className="flex flex-col gap-1.5">
                <label htmlFor={id} className="text-[13px] font-medium text-text-primary">
                    {label}
                </label>
                {children}
                {hint !== undefined && (
                    <p id={hintId} className="text-xs text-text-secondary">
                        {hint}
                    </p>
                )}
                {error !== undefined && (
                    <p id={errorId} className="text-xs text-danger">
                        {error}
                    </p>
                )}
            </div>
        </FieldContext>
    );
}

function useFieldControl() {
    const field = useContext(FieldContext);

    if (field === null) {
        throw new Error('Input と Select は Field の中で使ってください。');
    }

    return field;
}

const controlClasses = cn(
    'min-h-11 w-full rounded-sm border bg-surface px-3 text-text-primary transition-colors',
    'hover:border-text-secondary',
    focusRing,
    disabledLook,
);

export function Input({ className, ...props }: InputHTMLAttributes<HTMLInputElement>) {
    const { id, describedBy, invalid } = useFieldControl();

    return (
        <input
            id={id}
            aria-describedby={describedBy}
            aria-invalid={invalid || undefined}
            className={cn(controlClasses, invalid ? 'border-danger' : 'border-border-strong', className)}
            {...props}
        />
    );
}

export function Select({ className, ...props }: SelectHTMLAttributes<HTMLSelectElement>) {
    const { id, describedBy, invalid } = useFieldControl();

    return (
        <select
            id={id}
            aria-describedby={describedBy}
            aria-invalid={invalid || undefined}
            className={cn(controlClasses, invalid ? 'border-danger' : 'border-border-strong', className)}
            {...props}
        />
    );
}
