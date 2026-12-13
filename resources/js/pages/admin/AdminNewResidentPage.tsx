import { Link, useRouter } from '@tanstack/react-router';
import { useState, type FormEvent } from 'react';
import { Button } from '../../components/ui/Button';
import { buttonClasses } from '../../components/ui/buttonClasses';
import { Field, Input } from '../../components/ui/Field';
import { Notice } from '../../components/ui/Notice';
import { ApiError, createResident, type AdminResident } from '../../lib/api';
import { nextMonday, todayInJapan } from '../../lib/dates';

const FAILED = '保存できませんでした。時間をおいてもう一度お試しください。';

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

/**
 * Adds a resident to the end of the rotation and emails the invitation.
 */
export function AdminNewResidentPage() {
    const [added, setAdded] = useState<AdminResident | null>(null);
    const router = useRouter();

    function handleAdded(resident: AdminResident) {
        setAdded(resident);
        // The list page keeps its loaded data; mark it stale so it shows the new resident.
        void router.invalidate();
    }

    if (added !== null) {
        return (
            <div className="flex max-w-md flex-col gap-5">
                <Notice tone="success">{added.name}さんを追加し、招待メールを送りました。</Notice>
                <p className="text-sm text-text-secondary">
                    メールのリンクからパスワードを設定してもらってください（有効期限は 7 日）。
                </p>
                <div className="flex flex-wrap gap-3">
                    <Link to="/admin/residents" className={buttonClasses('operator')}>
                        住人の一覧へ
                    </Link>
                    <Button variant="secondary" onClick={() => setAdded(null)}>
                        続けて追加する
                    </Button>
                </div>
            </div>
        );
    }

    return (
        <>
            <p className="text-sm text-text-secondary">
                追加すると、本人にパスワードを設定するための招待メールが届きます（有効期限は 7 日）。
            </p>
            <AddResidentForm onAdded={handleAdded} />
            <Link to="/admin/residents" className="self-start text-sm text-text-secondary underline">
                住人の一覧へ戻る
            </Link>
        </>
    );
}
