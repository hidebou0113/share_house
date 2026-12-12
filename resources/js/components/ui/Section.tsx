import { useId, type ReactNode } from 'react';

type SectionProps = {
    title: string;
    description?: string;
    children: ReactNode;
};

/**
 * A heading and spacing, without a surrounding box.
 */
export function Section({ title, description, children }: SectionProps) {
    const titleId = useId();

    return (
        <section aria-labelledby={titleId} className="flex flex-col gap-4">
            <header className="flex flex-col gap-1">
                <h2 id={titleId} className="text-xl font-semibold text-text-primary">
                    {title}
                </h2>
                {description !== undefined && <p className="text-[13px] text-text-secondary">{description}</p>}
            </header>
            {children}
        </section>
    );
}
