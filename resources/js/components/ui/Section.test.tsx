import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { Section } from './Section';

describe('Section', () => {
    it('見出しを指定した場合、見出しの名前でセクションを参照できること', () => {
        render(
            <Section title="次の収集" description="明日の予定">
                <p>燃えるゴミ</p>
            </Section>,
        );

        expect(screen.getByRole('region', { name: '次の収集' })).toHaveTextContent('燃えるゴミ');
        expect(screen.getByRole('heading', { level: 2, name: '次の収集' })).toBeInTheDocument();
        expect(screen.getByText('明日の予定')).toBeInTheDocument();
    });
});
