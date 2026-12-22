import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, Download, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import { DroughtResultMap } from '@/components/analyses/drought-result-map';
import { DeleteAnalysisButton } from '@/components/analyses/delete-analysis-button';
import { StatusBadge } from '@/components/analyses/status-badge';
import { IndexList } from '@/components/analyses/index-list';
import { IndexSeriesChart } from '@/components/analyses/index-series-chart';
import { IndexSwitch } from '@/components/analyses/index-switch';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { usePolling } from '@/hooks/use-polling';
import { areaSizeLabel } from '@/lib/geo';
import { INDICES, indexInfo, indexSeries } from '@/lib/indices';
import type { IndexKey } from '@/lib/indices';
import {
    DROUGHT_CLASSES,
    formatCoords,
    formatPeriod,
    isFinalStatus,
    vhiClass,
    vhiVerdict,
} from '@/lib/vhi';
import { create, index, show } from '@/routes/analyses';
import type { AnalysisDetails } from '@/types';

type Props = { analysis: AnalysisDetails };

function Param({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="tabular-nums">{children}</dd>
        </div>
    );
}

function Section({
    title,
    children,
}: {
    title: string;
    children: React.ReactNode;
}) {
    return (
        <section className="grid content-start gap-3 rounded-xl border p-4">
            <h2 className="font-medium">{title}</h2>
            {children}
        </section>
    );
}

export default function AnalysesShow({ analysis: a }: Props) {
    const waiting = !isFinalStatus(a.status);
    const [mapIndex, setMapIndex] = useState<IndexKey>('vhi');
    const [chartIndex, setChartIndex] = useState<IndexKey>('vhi');

    const layerUrls: Partial<Record<IndexKey, string | null>> = {
        vhi: a.layer_url,
        vci: a.vci_layer_url,
        tci: a.tci_layer_url,
    };
    const mapLayers = (['vhi', 'vci', 'tci'] as IndexKey[]).filter(
        (key) => layerUrls[key],
    );

    usePolling(waiting, () => router.reload({ only: ['analysis'] }), 5000);

    const meanClass = vhiClass(a.vhi_mean);
    const title = a.title || `Анализ №${a.id}`;

    return (
        <>
            <Head title={title} />
            <div className="grid gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="grid gap-1">
                        <div className="flex items-center gap-2">
                            <h1 className="text-xl font-semibold">{title}</h1>
                            <StatusBadge
                                status={a.status}
                                label={a.status_label}
                            />
                        </div>
                        <dl className="flex flex-wrap gap-x-6 gap-y-1 text-sm">
                            <Param label="Точка">
                                {formatCoords(a.lat, a.lon)}
                            </Param>
                            {a.bounds ? (
                                <Param label="Область">
                                    {areaSizeLabel(a.radius_km)}
                                </Param>
                            ) : (
                                <Param label="Радиус">{a.radius_km} км</Param>
                            )}
                            <Param label="Период">
                                {formatPeriod(a.year, a.month)}
                            </Param>
                            <Param label="Динамика">
                                {a.series_from ? `с ${a.series_from}` : 'нет'}
                            </Param>
                            <Param label="Норма">{a.baseline}</Param>
                        </dl>
                    </div>
                    <div className="flex gap-2">
                        {a.status !== 'failed' && (
                            <Button variant="outline" asChild>
                                <Link href={create({ query: { from: a.id } })}>
                                    <RotateCcw />
                                    Изменить и посчитать
                                </Link>
                            </Button>
                        )}
                        <DeleteAnalysisButton id={a.id} />
                    </div>
                </div>

                {waiting && (
                    <div className="flex items-center gap-3 rounded-xl border bg-muted/40 p-6">
                        <Spinner className="size-5" />
                        <div>
                            <p className="font-medium">
                                {a.status === 'pending'
                                    ? 'Анализ в очереди'
                                    : 'Идёт расчёт в Google Earth Engine'}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                Обычно 10–60 секунд. Страница обновится сама.
                            </p>
                        </div>
                    </div>
                )}

                {a.status === 'failed' && (
                    <div className="flex items-start gap-3 rounded-xl border border-red-300 bg-red-50 p-4 text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-100">
                        <AlertTriangle className="mt-0.5 size-5 shrink-0" />
                        <div className="grid gap-2">
                            <p className="font-medium">Расчёт не удался</p>
                            <p className="text-sm">
                                {a.error_message ||
                                    'Неизвестная ошибка. Попробуйте ещё раз.'}
                            </p>
                            <div>
                                <Button size="sm" asChild>
                                    <Link
                                        href={create({ query: { from: a.id } })}
                                    >
                                        <RotateCcw />
                                        Повторить
                                    </Link>
                                </Button>
                            </div>
                        </div>
                    </div>
                )}

                {a.status === 'done' && (
                    <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
                        <Section title="Карта засухи">
                            {mapLayers.length > 1 && (
                                <IndexSwitch
                                    label="Слой карты"
                                    options={mapLayers}
                                    value={mapIndex}
                                    onChange={setMapIndex}
                                />
                            )}
                            {a.bounds && a.layer_url ? (
                                <DroughtResultMap
                                    bounds={a.bounds}
                                    center={{ lat: a.lat, lon: a.lon }}
                                    layerUrl={
                                        layerUrls[mapIndex] ?? a.layer_url
                                    }
                                    alt={`Карта классов засухи по ${indexInfo(mapIndex).name}: ${formatCoords(a.lat, a.lon)}, область ${areaSizeLabel(a.radius_km)}, ${formatPeriod(a.year, a.month)}`}
                                />
                            ) : a.image_url ? (
                                <img
                                    src={a.image_url}
                                    alt={`Карта классов засухи: ${formatCoords(a.lat, a.lon)}, радиус ${a.radius_km} км, ${formatPeriod(a.year, a.month)}`}
                                    className="mx-auto w-full max-w-[768px] rounded-md bg-white"
                                />
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Картинка недоступна.
                                </p>
                            )}
                            <ul className="flex flex-wrap gap-x-4 gap-y-1 text-xs">
                                {DROUGHT_CLASSES.map((c) => (
                                    <li
                                        key={c.code}
                                        className="inline-flex items-center gap-1.5"
                                    >
                                        <span
                                            className="size-3 rounded-sm"
                                            style={{ backgroundColor: c.color }}
                                        />
                                        {c.label}{' '}
                                        <span className="text-muted-foreground">
                                            ({c.range})
                                        </span>
                                    </li>
                                ))}
                                <li className="inline-flex items-center gap-1.5">
                                    <span className="size-3 rounded-sm border bg-white" />
                                    {a.bounds
                                        ? 'без цвета — вода, застройка, нет данных'
                                        : 'вода, застройка, нет данных'}
                                </li>
                            </ul>
                            {a.download_url && (
                                <div>
                                    <Button variant="outline" size="sm" asChild>
                                        <a href={a.download_url}>
                                            <Download />
                                            Скачать PNG{' '}
                                            {mapLayers.length > 1 && '(VHI)'}
                                        </a>
                                    </Button>
                                </div>
                            )}
                        </Section>

                        <div className="grid content-start gap-4">
                            <Section title="Средний VHI">
                                <p className="flex items-center gap-2 text-2xl font-semibold tabular-nums">
                                    {meanClass && (
                                        <span
                                            className="size-4 rounded-full"
                                            style={{
                                                backgroundColor:
                                                    meanClass.color,
                                            }}
                                        />
                                    )}
                                    {vhiVerdict(a.vhi_mean)}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    0 — худшее состояние за {a.baseline}, 100 —
                                    лучшее. Ниже 40 — засуха.
                                </p>
                            </Section>

                            {a.indices && (
                                <Section title="Индексы">
                                    <IndexList
                                        vhi={a.vhi_mean}
                                        indices={a.indices}
                                    />
                                </Section>
                            )}

                            <Section title="Доля площади по классам VHI">
                                <ul className="grid gap-2 text-sm">
                                    {DROUGHT_CLASSES.map((c) => {
                                        const share =
                                            a.class_share?.[c.label] ?? 0;
                                        return (
                                            <li
                                                key={c.code}
                                                className="grid gap-1"
                                            >
                                                <div className="flex justify-between">
                                                    <span>{c.label}</span>
                                                    <span className="tabular-nums">
                                                        {share.toFixed(1)}%
                                                    </span>
                                                </div>
                                                <div className="h-2 rounded-full bg-muted">
                                                    <div
                                                        className="h-2 rounded-full"
                                                        style={{
                                                            width: `${Math.min(share, 100)}%`,
                                                            backgroundColor:
                                                                c.color,
                                                        }}
                                                    />
                                                </div>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </Section>
                        </div>

                        {a.series && a.series.length > 0 && (
                            <div className="lg:col-span-2">
                                <Section
                                    title={`Динамика ${indexInfo(chartIndex).name}: ${formatPeriod(a.year, a.month).split(' ')[0]}, ${a.series_from}–${a.year}`}
                                >
                                    {a.index_series && (
                                        <IndexSwitch
                                            label="Индекс на графике"
                                            options={INDICES.map((i) => i.key)}
                                            value={chartIndex}
                                            onChange={setChartIndex}
                                        />
                                    )}
                                    <IndexSeriesChart
                                        index={chartIndex}
                                        data={indexSeries(
                                            chartIndex,
                                            a.series,
                                            a.index_series,
                                        )}
                                    />
                                </Section>
                            </div>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

AnalysesShow.layout = (props: Props) => ({
    breadcrumbs: [
        { title: 'Анализы', href: index() },
        {
            title: props.analysis.title || `Анализ №${props.analysis.id}`,
            href: show(props.analysis.id),
        },
    ],
});
