import { describe, expect, it } from 'vitest';
import {
    daysFrom,
    monthDayWithWeekday,
    monthLabel,
    nextMonday,
    relativeDay,
    shiftDay,
    shiftMonth,
    todayInJapan,
    weekLabel,
} from './dates';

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

describe('shiftMonth', () => {
    it('1月の前の月の場合、前の年の12月を返すこと', () => {
        expect(shiftMonth('2026-01', -1)).toBe('2025-12');
    });
});

describe('monthLabel', () => {
    it('月の場合、何年何月と返すこと', () => {
        expect(monthLabel('2026-01')).toBe('2026年1月');
    });
});

describe('shiftDay', () => {
    it('負の日数の場合、月をまたいで前の日を返すこと', () => {
        expect(shiftDay('2026-03-02', -2)).toBe('2026-02-28');
    });
});

describe('daysFrom', () => {
    it('月末をまたぐ場合、翌月の日付に続けて返すこと', () => {
        expect(daysFrom('2026-01-30', 3)).toEqual(['2026-01-30', '2026-01-31', '2026-02-01']);
    });
});
