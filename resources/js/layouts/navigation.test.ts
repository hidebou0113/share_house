import { CalendarDays, House } from 'lucide-react';
import { describe, expect, it } from 'vitest';
import { currentNavigationItem, type NavigationItem } from './navigation';

const items: NavigationItem[] = [
    { to: '/resident', label: 'ホーム', icon: House },
    { to: '/resident/schedule', label: '予定', icon: CalendarDays },
];

describe('currentNavigationItem', () => {
    it('ホームを開いている場合、ホームを返すこと', () => {
        expect(currentNavigationItem(items, '/resident')?.label).toBe('ホーム');
    });

    it('下の階層を開いている場合、より長く一致する項目を返すこと', () => {
        expect(currentNavigationItem(items, '/resident/schedule')?.label).toBe('予定');
    });

    it('末尾にスラッシュがある場合、無いときと同じ項目を返すこと', () => {
        expect(currentNavigationItem(items, '/resident/schedule/')?.label).toBe('予定');
    });

    it('名前が前方一致するだけの場合、一致とみなさないこと', () => {
        expect(currentNavigationItem(items, '/resident/schedules')?.label).toBe('ホーム');
    });
});
