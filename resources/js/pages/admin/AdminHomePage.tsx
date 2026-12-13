import { LayoutDashboard } from 'lucide-react';
import { EmptyState } from '../../components/ui/EmptyState';

export function AdminHomePage() {
    return (
        <EmptyState
            icon={LayoutDashboard}
            title="管理者の画面は準備中です"
            description="住人、ローテーション、通知の休止は、当面は Artisan コマンドで管理します。"
        />
    );
}
