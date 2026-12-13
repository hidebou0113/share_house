import { describe, expect, it } from 'vitest';
import { shortLabels } from './calendarLabels';

describe('shortLabels', () => {
    const weekOf = (name: string, color: number) => ({
        week_start: '2026-01-05',
        assignee: { name, is_me: false, color },
        confirmed: true,
        collections: [],
    });

    it('頭文字が違う場合、頭文字1文字にすること', () => {
        expect([...shortLabels([weekOf('青木', 0), weekOf('井上', 1)]).values()]).toEqual(['青', '井']);
    });

    it('頭文字が同じ場合、違いが出るところまで文字を増やすこと', () => {
        expect([...shortLabels([weekOf('住人1', 0), weekOf('住人2', 1)]).values()]).toEqual(['住人1', '住人2']);
    });

    it('名前がまったく同じ場合、番号を付けて区別すること', () => {
        expect([...shortLabels([weekOf('花子', 0), weekOf('花子', 1)]).values()]).toEqual(['花子', '花子2']);
    });
});
