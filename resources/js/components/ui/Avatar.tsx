import { cn } from '../../lib/cn';

type AvatarSize = 'sm' | 'md';

const sizeClasses: Record<AvatarSize, string> = {
    sm: 'size-7 text-xs',
    md: 'size-9 text-sm',
};

type AvatarProps = {
    name: string;
    size?: AvatarSize;
};

/**
 * A circle with the first character of a name.
 */
export function Avatar({ name, size = 'md' }: AvatarProps) {
    const initial = Array.from(name.trim())[0] ?? '?';

    return (
        <span
            role="img"
            aria-label={name}
            className={cn(
                'inline-flex shrink-0 items-center justify-center rounded-full bg-primary-light font-semibold text-primary-hover',
                sizeClasses[size],
            )}
        >
            {initial.toUpperCase()}
        </span>
    );
}
