import { useLoaderData, useRouter } from '@tanstack/react-router';
import { useState, type FormEvent } from 'react';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { Field, Input } from '../../components/ui/Field';
import { List, ListRow } from '../../components/ui/List';
import { Notice } from '../../components/ui/Notice';
import { Section } from '../../components/ui/Section';
import { ApiError, createResident, resendInvitation, type AdminResident } from '../../lib/api';
import { monthDayWithWeekday, nextMonday, todayInJapan, weekLabel } from '../../lib/dates';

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

function AddResidentForm({ onAdded }: { onAdded: (resident: AdminResident) => void }) {
    const today = todayInJapan();
    const [name, setName] = useState('');
    const [email, setEmail] = useState('');
    const [moveInDate, setMoveInDate] = useState(today);
    const [rotationStartsOn, setRotationStartsOn] = useState(nextMonday(today));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [failure, setFailure] = useState<string | null>(null);
    const [submitting, setSubmitting] = useState(false);

    function changeMoveInDate(value: string) {
        setMoveInDate(value);

        // Suggest the first open week: next week, or the week after the move-in when that is later.
        if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
            const fromToday = nextMonday(today);
            const fromMoveIn = nextMonday(value);
            setRotationStartsOn(value <= today ? fromToday : fromMoveIn > fromToday ? fromMoveIn : fromToday);
        }
    }

    async function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setSubmitting(true);
        setErrors({});
        setFailure(null);

        try {
            const resident = await createResident({ name, email, moveInDate, rotationStartsOn });
            setName('');
            setEmail('');
            onAdded(resident);
        } catch (caught) {
            if (caught instanceof ApiError && caught.status === 422) {
                setErrors({ ...caught.messages });
            } else {
                setFailure(FAILED);
            }
        } finally {
            setSubmitting(false);
        }
    }

    return (
        <form className="flex max-w-md flex-col gap-5" onSubmit={(event) => void handleSubmit(event)} noValidate>
            {failure !== null && <Notice tone="danger">{failure}</Notice>}
            <Field label="名前" error={errors.name}>
                <Input name="name" required value={name} onChange={(event) => setName(event.target.value)} />
            </Field>
            <Field label="メールアドレス" hint="招待メールを送ります。ログインに使います。" error={errors.email}>
                <Input
                    type="email"
                    name="email"
                    autoComplete="off"
                    required
                    value={email}
                    onChange={(event) => setEmail(event.target.value)}
                />
            </Field>
            <Field label="入居日" error={errors.move_in_date}>
                <Input
                    type="date"
                    name="move_in_date"
                    required
                    value={moveInDate}
                    onChange={(event) => changeMoveInDate(event.target.value)}
                />
            </Field>
            <Field
                label="当番に入る最初の週"
                hint="その週の月曜日を選んでください。担当がまだ決まっていない週（ふつうは来週以降）から選べます。順番は最後になります。"
                error={errors.rotation_starts_on}
            >
                <Input
                    type="date"
                    name="rotation_starts_on"
                    required
                    value={rotationStartsOn}
                    onChange={(event) => setRotationStartsOn(event.target.value)}
                />
            </Field>
            <Button type="submit" variant="operator" disabled={submitting}>
                {submitting ? '追加しています…' : '追加して招待メールを送る'}
            </Button>
        </form>
    );
}

type AdminResidentsPageProps = {
    residents: AdminResident[];
    /** Load the list again after a change. */
    onChanged: () => void;
};

/**
 * The residents, and the form that adds one and emails the invitation.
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
            <Section
                title="住人を追加する"
                description="追加すると、本人にパスワードを設定するための招待メールが届きます（有効期限は 7 日）。"
            >
                <AddResidentForm
                    onAdded={(resident) => announce(`${resident.name}さんを追加し、招待メールを送りました。`)}
                />
            </Section>
        </>
    );
}

export function AdminResidentsRoutePage() {
    const residents = useLoaderData({ from: '/admin/residents' });
    const router = useRouter();

    return <AdminResidentsPage residents={residents} onChanged={() => void router.invalidate()} />;
}
