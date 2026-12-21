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
import type { SeriesPoint } from '@/lib/vhi';
import {
    NO_DROUGHT_THRESHOLD,
    seriesForChart,
    vhiClass,
    vhiVerdict,
} from '@/lib/vhi';

type DotProps = { cx?: number; cy?: number; payload?: SeriesPoint };

function ClassDot({ cx, cy, payload }: DotProps) {
    const cls = vhiClass(payload?.vhi);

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
    active,
    payload,
}: {
    active?: boolean;
    payload?: { payload: SeriesPoint }[];
}) {
    const point = payload?.[0]?.payload;

    if (!active || !point) {
        return null;
    }

    return (
        <div className="rounded-md border bg-popover px-2.5 py-1.5 text-xs text-popover-foreground shadow-md">
            <div className="font-medium">{point.year}</div>
            <div>{vhiVerdict(point.vhi)}</div>
        </div>
    );
}

/** Средний VHI по годам за один и тот же месяц; null — разрыв линии; пунктир на 40 — граница «засухи нет». */
export function VhiSeriesChart({ series }: { series: SeriesPoint[] }) {
    const data = seriesForChart(series);

    return (
        <figure className="grid gap-3">
            <div
                className="h-64 w-full"
                role="img"
                aria-label="График среднего VHI по годам"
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
                            domain={[0, 100]}
                            ticks={[0, 20, 40, 60, 80, 100]}
                            tickLine={false}
                            axisLine={false}
                            tick={{
                                fontSize: 12,
                                fill: 'var(--muted-foreground)',
                            }}
                        />
                        <ReferenceLine
                            y={NO_DROUGHT_THRESHOLD}
                            stroke="var(--muted-foreground)"
                            strokeDasharray="4 4"
                            label={{
                                value: '40 — засухи нет',
                                position: 'insideTopLeft',
                                fontSize: 11,
                                fill: 'var(--muted-foreground)',
                            }}
                        />
                        <Tooltip
                            content={<ChartTooltip />}
                            cursor={{
                                stroke: 'var(--muted-foreground)',
                                strokeWidth: 1,
                            }}
                        />
                        <Line
                            type="linear"
                            dataKey="vhi"
                            stroke="var(--foreground)"
                            strokeWidth={2}
                            connectNulls={false}
                            dot={<ClassDot />}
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
                                <td>{vhiVerdict(p.vhi)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </details>
        </figure>
    );
}
