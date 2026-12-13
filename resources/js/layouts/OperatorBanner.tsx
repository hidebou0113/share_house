import { ShieldCheck } from 'lucide-react';

/**
 * The dark band at the top of every page for the master and administrator accounts, so nobody mistakes them for the
 * residents' pages. The label says it in words, not only by color.
 */
export function OperatorBanner() {
    return (
        <div className="flex min-h-9 items-center gap-2 bg-operator px-4 text-[13px] font-medium text-white">
            <ShieldCheck aria-hidden="true" className="size-4 shrink-0" />
            <span>管理者用</span>
        </div>
    );
}
