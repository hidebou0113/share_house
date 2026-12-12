import { render } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { Skeleton } from './Skeleton';

describe('Skeleton', () => {
    it('読み込み中の場合、読み上げ対象から外し動きを減らす設定では動かさないこと', () => {
        const { container } = render(<Skeleton className="h-4 w-32" />);

        const skeleton = container.firstElementChild;
        expect(skeleton).toHaveAttribute('aria-hidden', 'true');
        expect(skeleton).toHaveClass('motion-safe:animate-pulse', 'h-4', 'w-32');
    });
});
