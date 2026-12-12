import { cn } from '../../lib/cn';

type SkeletonProps = {
    className?: string;
};

/**
 * A placeholder shown while loading. Screen readers skip it; announce loading with a status message instead.
 */
export function Skeleton({ className }: SkeletonProps) {
    return <div aria-hidden="true" className={cn('rounded-sm bg-border motion-safe:animate-pulse', className)} />;
}
