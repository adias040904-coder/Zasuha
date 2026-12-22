import type { IndexKey, IndexValues } from '@/lib/indices';
import { INDICES, formatIndex, indexClass } from '@/lib/indices';

/** Все индексы за месяц анализа: значение, класс и что он означает. */
export function IndexList({
    vhi,
    indices,
}: {
    vhi: number | null;
    indices: IndexValues;
}) {
    const valueOf = (key: IndexKey) => (key === 'vhi' ? vhi : indices[key]);

    return (
        <div className="grid gap-3">
            <ul className="grid gap-2.5 text-sm">
                {INDICES.map(({ key, name, hint }) => {
                    const value = valueOf(key);
                    const cls = indexClass(key, value);

                    return (
                        <li key={key} className="grid gap-0.5">
                            <div className="flex items-baseline justify-between gap-3">
                                <span className="font-medium">{name}</span>
                                <span className="inline-flex items-center gap-1.5 text-right tabular-nums">
                                    {cls && (
                                        <span
                                            className="size-2.5 shrink-0 rounded-full"
                                            style={{
                                                backgroundColor: cls.color,
                                            }}
                                        />
                                    )}
                                    {formatIndex(key, value)}
                                    {cls && (
                                        <span className="text-muted-foreground">
                                            {cls.label}
                                        </span>
                                    )}
                                </span>
                            </div>
                            <span className="text-xs text-muted-foreground">
                                {hint}
                            </span>
                        </li>
                    );
                })}
            </ul>
            <p className="border-t pt-3 text-xs text-muted-foreground">
                CDI, SPI-3 и SEI: 0 — норма, ниже −0.5 — засуха. Остальные: от 0
                до 100, ниже 40 — засуха. SPI-3, SEI и SMCI — средние по
                области, их данные имеют сетку 5–11 км. CDI экспериментальный:
                по метеостанциям не проверен.
            </p>
        </div>
    );
}
