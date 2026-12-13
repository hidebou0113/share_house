import { Link } from '@tanstack/react-router';
import { BellOff } from 'lucide-react';
import { Avatar } from '../../components/ui/Avatar';
import { Badge } from '../../components/ui/Badge';
import { focusRing } from '../../components/ui/focusRing';
import { List, ListRow } from '../../components/ui/List';
import { Notice } from '../../components/ui/Notice';
import { Section } from '../../components/ui/Section';
import type { CollectionDay, DutyWeek, ResidentDashboard } from '../../lib/api';
import { cn } from '../../lib/cn';
import { monthDayWithWeekday, relativeDay, weekLabel } from '../../lib/dates';

/** Decided on 2026-12-13 (#98); kept as fixed text until it needs to be a setting. */
const PUT_OUT_BY = '朝8時30分までに出してください。';

type ResidentHomePageProps = {
    lineLinked: boolean;
    dashboard: ResidentDashboard;
};

function ThisWeek({ dashboard }: { dashboard: ResidentDashboard }) {
    const { current_week: week, my_next_duty: nextDuty } = dashboard;

    if (week.assignee?.is_me) {
        return (
            <section aria-label="今週の当番" className="flex flex-col gap-1 rounded-md bg-primary-light px-5 py-5">
                <p className="text-2xl font-semibold text-primary-hover">今週はあなたが当番です</p>
                <p className="text-sm text-primary-hover">{weekLabel(week.week_start)}</p>
            </section>
        );
    }

    return (
        <section aria-label="今週の当番" className="flex flex-col gap-3">
            {week.assignee === null ? (
                <p className="text-xl font-semibold text-text-primary">今週の当番はまだ決まっていません</p>
            ) : (
                <div className="flex items-center gap-3">
                    <Avatar name={week.assignee.name} />
                    <p className="text-xl font-semibold text-text-primary">今週の当番は {week.assignee.name}さん</p>
                </div>
            )}
            {nextDuty !== null && (
                <p className="text-sm text-text-secondary">
                    あなたの次の当番：{weekLabel(nextDuty.week_start)}（{nextDuty.weeks_until}週間後）
                    {!nextDuty.confirmed && '・予定'}
                </p>
            )}
        </section>
    );
}

function NextCollection({ collection, today }: { collection: CollectionDay | null; today: string }) {
    if (collection === null) {
        return null;
    }

    const relative = relativeDay(collection.date, today);

    return (
        <Section title="次の収集">
            <div className="flex flex-col gap-1">
                <p className="text-lg font-semibold text-text-primary">
                    {relative !== null && <span className="mr-2">{relative}</span>}
                    {monthDayWithWeekday(collection.date)} {collection.garbage_label}
                </p>
                <p className="text-sm text-text-secondary">{PUT_OUT_BY}</p>
            </div>
            {collection.skipped && (
                <Notice tone="warning">
                    この日は通知しません{collection.skip_reason !== null && `：${collection.skip_reason}`}
                </Notice>
            )}
        </Section>
    );
}

function WeekRow({ week }: { week: DutyWeek }) {
    const mine = week.assignee?.is_me === true;

    return (
        <ListRow
            className={cn(
                'flex-col items-start gap-1 sm:grid sm:grid-cols-[9rem_15rem_1fr] sm:items-center sm:gap-4',
                mine && 'border-l-4 border-l-primary pl-3',
            )}
        >
            <span className={cn('text-sm text-text-secondary', mine && 'font-semibold text-text-primary')}>
                {weekLabel(week.week_start)}
            </span>
            <span className={cn('flex items-center gap-2 text-sm text-text-primary', mine && 'font-semibold')}>
                <span>
                    {week.assignee === null ? '未定' : mine ? `${week.assignee.name}（あなた）` : week.assignee.name}
                </span>
                {!week.confirmed && week.assignee !== null && (
                    <span className="shrink-0 whitespace-nowrap">
                        <Badge>予定</Badge>
                    </span>
                )}
            </span>
            <span className="flex flex-wrap gap-x-3 gap-y-1 text-[13px] text-text-secondary">
                {week.collections.map((collection) => (
                    <span key={collection.date} className="inline-flex items-center gap-1 whitespace-nowrap">
                        {monthDayWithWeekday(collection.date)} {collection.garbage_label}
                        {collection.skipped && (
                            <Badge tone="warning" icon={<BellOff />}>
                                通知なし
                            </Badge>
                        )}
                    </span>
                ))}
            </span>
        </ListRow>
    );
}

export function ResidentHomePage({ lineLinked, dashboard }: ResidentHomePageProps) {
    return (
        <>
            {!lineLinked && (
                <Notice
                    tone="info"
                    action={
                        <Link
                            to="/resident/settings"
                            className={cn(
                                'inline-flex min-h-11 items-center rounded-sm px-2 font-medium underline',
                                focusRing,
                            )}
                        >
                            連携する
                        </Link>
                    }
                >
                    LINE連携をすると当番の通知が届きます
                </Notice>
            )}
            <ThisWeek dashboard={dashboard} />
            <NextCollection collection={dashboard.next_collection} today={dashboard.today} />
            <Section title="今後の予定" description="来週以降の担当は、今の順番から計算した予定です。">
                <List label="今後の予定">
                    {dashboard.upcoming_weeks.map((week) => (
                        <WeekRow key={week.week_start} week={week} />
                    ))}
                </List>
            </Section>
        </>
    );
}
