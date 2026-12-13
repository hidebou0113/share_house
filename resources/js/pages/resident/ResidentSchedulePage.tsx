import { Link } from '@tanstack/react-router';
import { Check, ChevronLeft, ChevronRight } from 'lucide-react';
import { Badge } from '../../components/ui/Badge';
import { focusRing } from '../../components/ui/focusRing';
import type { CollectionDay, DutyWeek, ResidentCalendar } from '../../lib/api';
import { cn } from '../../lib/cn';
import { daysFrom, monthLabel, shiftMonth } from '../../lib/dates';

const WEEKDAYS = ['月', '火', '水', '木', '金', '土', '日'];

/** Short names that fit in a day of the calendar; the legend below spells them out. */
const SHORT_LABELS: Record<CollectionDay['garbage_type'], string> = {
    burnable: '燃える',
    plastic: 'プラ等',
};

function MonthLink({ calendar, by, label }: { calendar: ResidentCalendar; by: -1 | 1; label: string }) {
    const target = shiftMonth(calendar.month, by);
    const inRange = by < 0 ? target >= calendar.min_month : target <= calendar.max_month;
    const Icon = by < 0 ? ChevronLeft : ChevronRight;

    if (!inRange) {
        return (
            <span aria-hidden="true" className="inline-flex size-11 items-center justify-center text-border-strong">
                <Icon className="size-5" />
            </span>
        );
    }

    return (
        <Link
            to="/resident/schedule"
            search={{ month: target }}
            aria-label={label}
            className={cn(
                'inline-flex size-11 items-center justify-center rounded-sm text-text-primary hover:bg-primary-light',
                focusRing,
            )}
        >
            <Icon aria-hidden="true" className="size-5" />
        </Link>
    );
}

function Assignee({ week }: { week: DutyWeek }) {
    const mine = week.assignee?.is_me === true;

    return (
        <div
            className={cn(
                'flex items-center gap-2 px-2 py-1 text-[13px]',
                mine ? 'rounded-sm bg-primary-light font-semibold text-primary-hover' : 'text-text-secondary',
            )}
        >
            <span>
                {week.assignee === null ? '当番：未定' : `当番：${week.assignee.name}${mine ? '（あなた）' : ''}`}
            </span>
            {!week.confirmed && week.assignee !== null && <Badge>予定</Badge>}
        </div>
    );
}

function Day({
    date,
    collection,
    inMonth,
    today,
}: {
    date: string;
    collection: CollectionDay | undefined;
    inMonth: boolean;
    today: string;
}) {
    const day = Number(date.slice(8));
    const description = [
        `${Number(date.slice(5, 7))}月${day}日`,
        collection?.garbage_label,
        collection?.skipped ? '通知なし' : undefined,
        collection?.reported ? '出しました' : undefined,
    ]
        .filter((part) => part !== undefined)
        .join('、');

    return (
        <div
            role="gridcell"
            aria-label={description}
            className={cn(
                'flex min-h-16 flex-col items-center gap-1 border-t border-border py-1 text-center',
                !inMonth && 'opacity-40',
            )}
        >
            <span
                aria-hidden="true"
                className={cn(
                    'inline-flex size-7 items-center justify-center rounded-full text-[13px] text-text-primary',
                    date === today && 'bg-operator font-semibold text-white',
                )}
            >
                {day}
            </span>
            {collection !== undefined && (
                <span
                    aria-hidden="true"
                    className={cn(
                        'rounded-sm px-1 text-[11px] leading-5',
                        collection.skipped
                            ? 'bg-warning-light text-warning line-through'
                            : 'bg-primary-light text-primary-hover',
                    )}
                >
                    {SHORT_LABELS[collection.garbage_type]}
                </span>
            )}
            {collection?.reported && <Check aria-hidden="true" className="size-4 text-primary" />}
        </div>
    );
}

type ResidentSchedulePageProps = {
    calendar: ResidentCalendar;
};

/**
 * One month of the duty schedule: who is on duty each week, and the collection days.
 */
export function ResidentSchedulePage({ calendar }: ResidentSchedulePageProps) {
    const month = calendar.month;

    return (
        <>
            <div className="flex items-center justify-between gap-2">
                <MonthLink calendar={calendar} by={-1} label="前の月" />
                <h2 className="text-xl font-semibold text-text-primary">{monthLabel(month)}</h2>
                <MonthLink calendar={calendar} by={1} label="次の月" />
            </div>
            <div role="grid" aria-label={`${monthLabel(month)}の当番の予定`} className="flex flex-col">
                <div role="row" className="grid grid-cols-7 pb-1 text-center text-xs text-text-secondary">
                    {WEEKDAYS.map((weekday) => (
                        <span key={weekday} role="columnheader">
                            {weekday}
                        </span>
                    ))}
                </div>
                {calendar.weeks.map((week) => {
                    const collections = new Map(week.collections.map((collection) => [collection.date, collection]));

                    return (
                        <div key={week.week_start} className="flex flex-col pb-2">
                            <Assignee week={week} />
                            <div role="row" className="grid grid-cols-7">
                                {daysFrom(week.week_start, 7).map((date) => (
                                    <Day
                                        key={date}
                                        date={date}
                                        collection={collections.get(date)}
                                        inMonth={date.startsWith(month)}
                                        today={calendar.today}
                                    />
                                ))}
                            </div>
                        </div>
                    );
                })}
            </div>
            <dl className="flex flex-col gap-1 text-[13px] text-text-secondary">
                <div className="flex gap-2">
                    <dt className="font-medium">燃える</dt>
                    <dd>燃えるゴミ（火・金）</dd>
                </div>
                <div className="flex gap-2">
                    <dt className="font-medium">プラ等</dt>
                    <dd>プラ・ペット・缶・瓶・ダンボール（水）</dd>
                </div>
                <div className="flex gap-2">
                    <dt className="font-medium">取り消し線</dt>
                    <dd>通知を止めた日</dd>
                </div>
                <div className="flex items-center gap-2">
                    <dt className="font-medium">
                        <Check aria-label="チェック" className="size-4 text-primary" />
                    </dt>
                    <dd>当番が「出しました」を押した日</dd>
                </div>
                <div className="flex gap-2">
                    <dt className="font-medium">予定</dt>
                    <dd>まだ確定していない週。今の順番から計算しています</dd>
                </div>
            </dl>
        </>
    );
}
