import type { IndexKey } from '@/lib/indices';
import { indexInfo } from '@/lib/indices';
import { cn } from '@/lib/utils';

/** Переключатель индекса: одна кнопка на индекс, выбранная выделена. */
export function IndexSwitch({
    label,
    options,
    value,
    onChange,
}: {
    label: string;
    options: IndexKey[];
    value: IndexKey;
    onChange: (key: IndexKey) => void;
}) {
    return (
        <div role="group" aria-label={label} className="flex flex-wrap gap-1">
            {options.map((key) => (
                <button
                    key={key}
                    type="button"
                    aria-pressed={key === value}
                    title={indexInfo(key).hint}
                    onClick={() => onChange(key)}
                    className={cn(
                        'rounded-md border px-2.5 py-1 text-sm transition-colors',
                        key === value
                            ? 'border-foreground bg-foreground text-background'
                            : 'hover:bg-muted',
                    )}
                >
                    {indexInfo(key).name}
                </button>
            ))}
        </div>
    );
}
