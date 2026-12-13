import { Link, useLoaderData, useRouter } from '@tanstack/react-router';
import { UserPlus } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { buttonClasses } from '../../components/ui/buttonClasses';
import { List, ListRow } from '../../components/ui/List';
import { Notice } from '../../components/ui/Notice';
import { Section } from '../../components/ui/Section';
import { ApiError, resendInvitation, type AdminResident } from '../../lib/api';
import { monthDayWithWeekday, weekLabel } from '../../lib/dates';

const FAILED = '保存できませんでした。時間をおいてもう一度お試しください。';

function ResidentRow({ resident, onResent }: { resident: AdminResident; onResent: (message: string) => void }) {
    const [sending, setSending] = useState(false);
    const [error, setError] = useState<string | null>(null);

    async function handleResend() {
        setSending(true);
        setError(null);

        try {
            await resendInvitation(resident.id);
            onResent(`${resident.name}さんに招待メールを送り直しました。`);
        } catch (caught) {
            setError(caught instanceof ApiError ? (caught.messages.invitation ?? FAILED) : FAILED);
        } finally {
            setSending(false);
        }
    }

    return (
        <ListRow className="flex-col items-start gap-2">
            <div className="flex flex-wrap items-center gap-2">
                <span className="font-semibold text-text-primary">{resident.name}</span>
                <span className="text-sm text-text-secondary">{resident.email}</span>
                {resident.line_linked ? <Badge tone="primary">LINE 連携済み</Badge> : <Badge>LINE 未連携</Badge>}
                {resident.invitation === 'pending' && <Badge tone="info">招待中</Badge>}
                {resident.invitation === 'expired' && <Badge tone="warning">招待の期限切れ</Badge>}
            </div>
            <div className="flex flex-wrap gap-x-4 gap-y-1 text-[13px] text-text-secondary">
                {resident.move_in_date !== null && <span>入居日 {monthDayWithWeekday(resident.move_in_date)}</span>}
                {resident.move_out_date !== null && <span>退去日 {monthDayWithWeekday(resident.move_out_date)}</span>}
                <span>
                    {resident.rotation === null
                        ? '当番に入っていません'
                        : `当番 ${resident.rotation.position}番目・${weekLabel(resident.rotation.starts_on)}から` +
                          (resident.rotation.ends_on === null
                              ? ''
                              : `（${weekLabel(resident.rotation.ends_on)}で外れる）`)}
                </span>
            </div>
            {resident.invitation !== null && (
                <Button size="sm" variant="secondary" disabled={sending} onClick={() => void handleResend()}>
                    {sending ? '送っています…' : '招待メールを送り直す'}
                </Button>
            )}
            {error !== null && <Notice tone="danger">{error}</Notice>}
        </ListRow>
    );
}

type AdminResidentsPageProps = {
    residents: AdminResident[];
    /** Load the list again after a change. */
    onChanged: () => void;
};

/**
 * The residents in rotation order. Adding one is on its own page.
 */
export function AdminResidentsPage({ residents, onChanged }: AdminResidentsPageProps) {
    const [message, setMessage] = useState<string | null>(null);

    function announce(text: string) {
        setMessage(text);
        onChanged();
    }

    return (
        <>
            {message !== null && <Notice tone="success">{message}</Notice>}
            <div>
                <Link to="/admin/residents/new" className={buttonClasses('operator')}>
                    <UserPlus aria-hidden="true" className="size-4" />
                    住人を追加する
                </Link>
            </div>
            <Section title="住人の一覧" description="当番の順番に並んでいます。">
                {residents.length === 0 ? (
                    <p className="text-sm text-text-secondary">まだ住人がいません。</p>
                ) : (
                    <List label="住人">
                        {residents.map((resident) => (
                            <ResidentRow key={resident.id} resident={resident} onResent={announce} />
                        ))}
                    </List>
                )}
            </Section>
        </>
    );
}

export function AdminResidentsRoutePage() {
    const residents = useLoaderData({ from: '/admin/residents/' });
    const router = useRouter();

    return <AdminResidentsPage residents={residents} onChanged={() => void router.invalidate()} />;
}
