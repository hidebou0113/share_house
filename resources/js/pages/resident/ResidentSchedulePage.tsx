import { Link } from '@tanstack/react-router';
import { Check, ChevronLeft, ChevronRight } from 'lucide-react';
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

/** Tailwind needs the class names written out, so each resident color is listed in full. */
const PERSON_CLASSES = [
    'bg-person-0 text-person-0-text border-person-0-text',
    'bg-person-1 text-person-1-text border-person-1-text',
    'bg-person-2 text-person-2-text border-person-2-text',
    'bg-person-3 text-person-3-text border-person-3-text',
    'bg-person-4 text-person-4-text border-person-4-text',
    'bg-person-5 text-person-5-text border-person-5-text',
];

/**
 * A collection day as an event: who puts the garbage out, and which garbage. Colored per resident, like the
 * events of a calendar; the name is always written, so the color is never the only cue.
 */
function DutyChip({ week, collection }: { week: DutyWeek; collection: CollectionDay }) {
    const assignee = week.assignee;
    const mine = assignee?.is_me === true;

    return (
        <span
            aria-hidden="true"
            title={assignee === null ? '当番は未定' : assignee.name}
            className={cn(
                'flex w-full min-w-0 flex-col rounded-sm border-l-[3px] px-1 py-0.5 text-left text-[11px] leading-4',
                assignee === null
                    ? 'border-border-strong bg-background text-text-secondary'
                    : PERSON_CLASSES[assignee.color % PERSON_CLASSES.length],
                !week.confirmed && assignee !== null && 'border border-dashed border-l-[3px]',
                collection.skipped && 'opacity-60',
            )}
        >
            <span className={cn('truncate', mine ? 'font-bold' : 'font-medium')}>
                {assignee === null ? '未定' : mine ? 'あなた' : assignee.name}
            </span>
            <span className={cn('flex items-center gap-0.5 truncate', collection.skipped && 'line-through')}>
                {SHORT_LABELS[collection.garbage_type]}
                {collection.reported && <Check className="size-3 shrink-0" />}
            </span>
        </span>
    );
}

function Day({
    date,
    week,
    collection,
    inMonth,
    today,
}: {
    date: string;
    week: DutyWeek;
    collection: CollectionDay | undefined;
    inMonth: boolean;
    today: string;
}) {
    const day = Number(date.slice(8));
    const assignee = week.assignee;
    const description = [
        `${Number(date.slice(5, 7))}月${day}日`,
        collection?.garbage_label,
        collection === undefined
            ? undefined
            : assignee === null
              ? '当番は未定'
              : `当番は${assignee.is_me ? 'あなた' : `${assignee.name}さん`}${week.confirmed ? '' : '（予定）'}`,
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
                'flex min-h-20 min-w-0 flex-col items-start gap-1 border-r border-b border-border p-1',
                !inMonth && 'bg-background',
            )}
        >
            <span
                aria-hidden="true"
                className={cn(
                    'inline-flex size-6 items-center justify-center rounded-full text-[12px]',
                    inMonth ? 'text-text-primary' : 'text-text-secondary',
                    date === today && 'bg-operator font-semibold text-white',
                )}
            >
                {day}
            </span>
            {collection !== undefined && <DutyChip week={week} collection={collection} />}
        </div>
    );
}

/**
 * The residents on duty this month, with their colors, so a color can be read back as a name.
 */
function PeopleLegend({ weeks }: { weeks: DutyWeek[] }) {
    // Each resident has their own color in a month, so the color identifies them even when two share a name.
    const people = new Map<number, NonNullable<DutyWeek['assignee']>>();

    for (const week of weeks) {
        if (week.assignee !== null && !people.has(week.assignee.color)) {
            people.set(week.assignee.color, week.assignee);
        }
    }

    if (people.size === 0) {
        return null;
    }

    return (
        <ul aria-label="この月の当番" className="flex flex-wrap gap-2">
            {[...people.values()].map((person) => (
                <li
                    key={person.color}
                    className={cn(
                        'rounded-sm border-l-[3px] px-2 py-0.5 text-[13px]',
                        PERSON_CLASSES[person.color % PERSON_CLASSES.length],
                        person.is_me ? 'font-bold' : 'font-medium',
                    )}
                >
                    {person.is_me ? `${person.name}（あなた）` : person.name}
                </li>
            ))}
        </ul>
    );
}

type ResidentSchedulePageProps = {
    calendar: ResidentCalendar;
};

/**
 * One month of the duty schedule, like a calendar's month view: each collection day shows who puts the garbage out.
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
            <PeopleLegend weeks={calendar.weeks} />
            <div
                role="grid"
                aria-label={`${monthLabel(month)}の当番の予定`}
                className="overflow-hidden rounded-md border-t border-l border-border bg-surface"
            >
                <div role="row" className="grid grid-cols-7">
                    {WEEKDAYS.map((weekday) => (
                        <span
                            key={weekday}
                            role="columnheader"
                            className="border-r border-b border-border py-1 text-center text-xs text-text-secondary"
                        >
                            {weekday}
                        </span>
                    ))}
                </div>
                {calendar.weeks.map((week) => {
                    const collections = new Map(week.collections.map((collection) => [collection.date, collection]));

                    return (
                        <div key={week.week_start} role="row" className="grid grid-cols-7">
                            {daysFrom(week.week_start, 7).map((date) => (
                                <Day
                                    key={date}
                                    date={date}
                                    week={week}
                                    collection={collections.get(date)}
                                    inMonth={date.startsWith(month)}
                                    today={calendar.today}
                                />
                            ))}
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
                <div className="flex gap-2">
                    <dt className="font-medium">点線の枠</dt>
                    <dd>まだ確定していない週の当番。今の順番から計算しています</dd>
                </div>
                <div className="flex items-center gap-2">
                    <dt className="font-medium">
                        <Check aria-label="チェック" className="size-4 text-primary" />
                    </dt>
                    <dd>当番が「出しました」を押した日</dd>
                </div>
            </dl>
        </>
    );
}
