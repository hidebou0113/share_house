import type { ReactNode } from 'react';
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
    /** Shown above the account section, such as the LINE link state. */
    lineLink?: ReactNode;
};

export function SettingsPage({ user, onLogOut, loggingOut, error, lineLink }: SettingsPageProps) {
    return (
        <>
            {lineLink}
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
        </>
    );
}
