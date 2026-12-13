import { describe, expect, it } from 'vitest';
import { monthDayWithWeekday, nextMonday, relativeDay, todayInJapan, weekLabel } from './dates';

describe('monthDayWithWeekday', () => {
    it('日付の場合、月/日と曜日を返すこと', () => {
        expect(monthDayWithWeekday('2026-01-13')).toBe('1/13（火）');
    });
});

describe('weekLabel', () => {
    it('週の月曜日の場合、何月何日からの週と返すこと', () => {
        expect(weekLabel('2026-01-12')).toBe('1月12日からの週');
    });
});

describe('relativeDay', () => {
    it('翌日の場合、明日を返すこと', () => {
        expect(relativeDay('2026-01-01', '2025-12-31')).toBe('明日');
    });

    it('3日以上先の場合、nullを返すこと', () => {
        expect(relativeDay('2026-01-14', '2026-01-11')).toBeNull();
    });
});

describe('nextMonday', () => {
    it('日曜日の場合、翌日の月曜日を返すこと', () => {
        expect(nextMonday('2026-01-11')).toBe('2026-01-12');
    });

    it('月曜日の場合、翌週の月曜日を返すこと', () => {
        expect(nextMonday('2026-01-12')).toBe('2026-01-19');
    });
});

describe('todayInJapan', () => {
    it('UTCでは前日の時刻の場合、日本の日付を返すこと', () => {
        expect(todayInJapan(new Date('2026-01-10T16:00:00Z'))).toBe('2026-01-11');
    });
});
