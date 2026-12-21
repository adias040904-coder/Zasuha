import { Badge } from '@/components/ui/badge';
import { Spinner } from '@/components/ui/spinner';
import type { AnalysisStatus } from '@/lib/vhi';

const STYLES: Record<AnalysisStatus, string> = {
    pending: 'border-slate-300 text-slate-700 dark:text-slate-300',
    running:
        'border-sky-300 bg-sky-50 text-sky-800 dark:bg-sky-950 dark:text-sky-200',
    done: 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
    failed: 'border-red-300 bg-red-50 text-red-800 dark:bg-red-950 dark:text-red-200',
};

export function StatusBadge({
    status,
    label,
}: {
    status: AnalysisStatus;
    label: string;
}) {
    return (
        <Badge variant="outline" className={STYLES[status]}>
            {(status === 'pending' || status === 'running') && (
                <Spinner className="size-3" />
            )}
            {label}
        </Badge>
    );
}
