import { CalendarDays } from 'lucide-react';
import { EmptyState } from '../../components/ui/EmptyState';

export function ResidentSchedulePage() {
    return <EmptyState icon={CalendarDays} title="予定は準備中です" description="今後の当番の予定が、ここに表示されるようになります。" />;
}
