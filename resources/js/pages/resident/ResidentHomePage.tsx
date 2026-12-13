import { House } from 'lucide-react';
import { EmptyState } from '../../components/ui/EmptyState';

export function ResidentHomePage() {
    return (
        <EmptyState icon={House} title="ホーム画面は準備中です" description="今週の当番と次の収集日が、ここに表示されるようになります。" />
    );
}
