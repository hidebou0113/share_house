import { Button } from '../components/ui/Button';
import { Notice } from '../components/ui/Notice';
import { List, ListRow } from '../components/ui/List';
import { Section } from '../components/ui/Section';
import type { CurrentUser } from '../lib/api';

type SettingsPageProps = {
    user: CurrentUser;
    onLogOut: () => void;
    loggingOut: boolean;
    error: string | null;
};

export function SettingsPage({ user, onLogOut, loggingOut, error }: SettingsPageProps) {
    return (
        <Section title="アカウント">
            <List>
                <ListRow className="justify-between">
                    <span className="text-text-secondary">名前</span>
                    <span>{user.name}</span>
                </ListRow>
                <ListRow className="justify-between">
                    <span className="text-text-secondary">メールアドレス</span>
                    <span className="break-all">{user.email}</span>
                </ListRow>
            </List>
            {error !== null && <Notice tone="danger">{error}</Notice>}
            <div>
                <Button variant="secondary" onClick={onLogOut} disabled={loggingOut}>
                    ログアウト
                </Button>
            </div>
        </Section>
    );
}
