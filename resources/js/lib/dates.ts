/**
 * Dates from the API are `YYYY-MM-DD` calendar dates in Japan. They are read as plain numbers, never through the
 * browser's timezone, so a browser outside Japan shows the same day.
 */
type CalendarDate = { year: number; month: number; day: number };

const WEEKDAYS = ['日', '月', '火', '水', '木', '金', '土'];

function parse(date: string): CalendarDate {
    const [year, month, day] = date.split('-').map(Number);

    return { year, month, day };
}

function dayNumber({ year, month, day }: CalendarDate): number {
    return Date.UTC(year, month - 1, day) / 86_400_000;
}

/** `1/13（火）` */
export function monthDayWithWeekday(date: string): string {
    const parsed = parse(date);
    const weekday = WEEKDAYS[new Date(Date.UTC(parsed.year, parsed.month - 1, parsed.day)).getUTCDay()];

    return `${parsed.month}/${parsed.day}（${weekday}）`;
}

/** `1月12日からの週` */
export function weekLabel(weekStart: string): string {
    const { month, day } = parse(weekStart);

    return `${month}月${day}日からの週`;
}

/** `今日`, `明日`, `明後日`, or null for a later day. */
export function relativeDay(date: string, today: string): string | null {
    const days = dayNumber(parse(date)) - dayNumber(parse(today));

    return ({ 0: '今日', 1: '明日', 2: '明後日' } as Record<number, string>)[days] ?? null;
}

/** Today's date in Japan, `YYYY-MM-DD`, whatever the browser's timezone. */
export function todayInJapan(now: Date = new Date()): string {
    return new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Tokyo' }).format(now);
}

/** The Monday of the week after the one `date` falls in, `YYYY-MM-DD`. */
export function nextMonday(date: string): string {
    const parsed = parse(date);
    const day = new Date(Date.UTC(parsed.year, parsed.month - 1, parsed.day));
    const daysSinceMonday = (day.getUTCDay() + 6) % 7;
    day.setUTCDate(day.getUTCDate() - daysSinceMonday + 7);

    return day.toISOString().slice(0, 10);
}

/** `2026年1月` from `YYYY-MM`. */
export function monthLabel(month: string): string {
    const [year, monthNumber] = month.split('-').map(Number);

    return `${year}年${monthNumber}月`;
}

/** The month before or after `YYYY-MM`. */
export function shiftMonth(month: string, by: number): string {
    const [year, monthNumber] = month.split('-').map(Number);
    const shifted = new Date(Date.UTC(year, monthNumber - 1 + by, 1));

    return shifted.toISOString().slice(0, 7);
}

/** The `count` dates from `start`, `YYYY-MM-DD`. */
/** The date `by` days after (or, when negative, before) a `YYYY-MM-DD` date. */
export function shiftDay(date: string, by: number): string {
    const { year, month, day } = parse(date);

    return new Date(Date.UTC(year, month - 1, day + by)).toISOString().slice(0, 10);
}

export function daysFrom(start: string, count: number): string[] {
    const { year, month, day } = parse(start);

    return Array.from({ length: count }, (_, offset) =>
        new Date(Date.UTC(year, month - 1, day + offset)).toISOString().slice(0, 10),
    );
}
