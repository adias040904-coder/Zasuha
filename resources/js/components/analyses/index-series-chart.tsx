import {
    CartesianGrid,
    Line,
    LineChart,
    ReferenceLine,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { formatIndex, indexClass, indexInfo } from '@/lib/indices';
import type { IndexKey, IndexPoint } from '@/lib/indices';

function verdict(index: IndexKey, value: number | null): string {
    const cls = indexClass(index, value);

    return cls
        ? `${formatIndex(index, value)} — ${cls.label}`
        : formatIndex(index, value);
}

type DotProps = {
    // не index: это имя Recharts занимает номером точки
    indexKey: IndexKey;
    cx?: number;
    cy?: number;
    payload?: IndexPoint;
};

function ClassDot({ indexKey, cx, cy, payload }: DotProps) {
    const cls = indexClass(indexKey, payload?.value);

    if (cx === undefined || cy === undefined || !cls) {
        return null;
    }

    return (
        <circle
            cx={cx}
            cy={cy}
            r={4.5}
            fill={cls.color}
            stroke="var(--background)"
            strokeWidth={2}
        />
    );
}

function ChartTooltip({
    index,
    active,
    payload,
}: {
    index: IndexKey;
    active?: boolean;
    payload?: { payload: IndexPoint }[];
}) {
    const point = payload?.[0]?.payload;

    if (!active || !point) {
        return null;
    }

    return (
        <div className="rounded-md border bg-popover px-2.5 py-1.5 text-xs text-popover-foreground shadow-md">
            <div className="font-medium">{point.year}</div>
            <div>{verdict(index, point.value)}</div>
        </div>
    );
}

/** Индекс по годам за один и тот же месяц; null — разрыв линии; пунктир — граница засухи по шкале индекса. */
export function IndexSeriesChart({
    index,
    data,
}: {
    index: IndexKey;
    data: IndexPoint[];
}) {
    const { name, scale } = indexInfo(index);

    return (
        <figure className="grid gap-3">
            <div
                className="h-64 w-full"
                role="img"
                aria-label={`График ${name} по годам`}
            >
                <ResponsiveContainer width="100%" height="100%">
                    <LineChart
                        data={data}
                        margin={{ top: 8, right: 16, bottom: 0, left: -16 }}
                    >
                        <CartesianGrid
                            vertical={false}
                            stroke="var(--border)"
                        />
                        <XAxis
                            dataKey="year"
                            tickLine={false}
                            axisLine={{ stroke: 'var(--border)' }}
                            tick={{
                                fontSize: 12,
                                fill: 'var(--muted-foreground)',
                            }}
                            interval="preserveStartEnd"
                        />
                        <YAxis
                            domain={scale.domain}
                            ticks={scale.ticks}
                            tickLine={false}
                            axisLine={false}
                            tick={{
                                fontSize: 12,
                                fill: 'var(--muted-foreground)',
                            }}
                        />
                        <ReferenceLine
                            y={scale.threshold}
                            stroke="var(--muted-foreground)"
                            strokeDasharray="4 4"
                            label={{
                                value: scale.thresholdLabel,
                                position: 'insideTopLeft',
                                fontSize: 11,
                                fill: 'var(--muted-foreground)',
                            }}
                        />
                        <Tooltip
                            content={<ChartTooltip index={index} />}
                            cursor={{
                                stroke: 'var(--muted-foreground)',
                                strokeWidth: 1,
                            }}
                        />
                        <Line
                            type="linear"
                            dataKey="value"
                            stroke="var(--foreground)"
                            strokeWidth={2}
                            connectNulls={false}
                            dot={<ClassDot indexKey={index} />}
                            activeDot={{ r: 6 }}
                            isAnimationActive={false}
                        />
                    </LineChart>
                </ResponsiveContainer>
            </div>
            <details className="text-sm">
                <summary className="cursor-pointer text-muted-foreground">
                    Таблица значений
                </summary>
                <table className="mt-2 text-sm tabular-nums">
                    <tbody>
                        {data.map((p) => (
                            <tr key={p.year}>
                                <td className="pr-4 text-muted-foreground">
                                    {p.year}
                                </td>
                                <td>{verdict(index, p.value)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </details>
        </figure>
    );
}
