import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { DeleteAnalysisButton } from '@/components/analyses/delete-analysis-button';
import { StatusBadge } from '@/components/analyses/status-badge';
import { VhiValue } from '@/components/analyses/vhi-value';
import { Button } from '@/components/ui/button';
import { formatCoords, formatPeriod } from '@/lib/vhi';
import { create, index, show } from '@/routes/analyses';
import type { AnalysisSummary, Paginated } from '@/types';

type Props = {
    analyses: Paginated<AnalysisSummary>;
};

const dateFormat = new Intl.DateTimeFormat('ru-RU', {
    day: '2-digit',
    month: '2-digit',
    year: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
});

export default function AnalysesIndex({ analyses }: Props) {
    return (
        <>
            <Head title="Анализы" />
            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="text-xl font-semibold">Анализы засухи</h1>
                    <Button asChild>
                        <Link href={create()}>
                            <Plus />
                            Новый анализ
                        </Link>
                    </Button>
                </div>

                {analyses.data.length === 0 ? (
                    <div className="rounded-xl border border-dashed p-10 text-center text-muted-foreground">
                        Анализов пока нет. Нажмите «Новый анализ», чтобы
                        посчитать индекс засухи для точки.
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-muted-foreground">
                                <tr>
                                    <th className="px-2 py-2 font-medium">
                                        Дата
                                    </th>
                                    <th className="px-2 py-2 font-medium">
                                        Название
                                    </th>
                                    <th className="px-2 py-2 font-medium">
                                        Координаты
                                    </th>
                                    <th className="px-2 py-2 text-right font-medium">
                                        Полуширина
                                    </th>
                                    <th className="px-2 py-2 font-medium">
                                        Период
                                    </th>
                                    <th className="px-2 py-2 font-medium">
                                        VHI
                                    </th>
                                    <th className="px-2 py-2 font-medium">
                                        Статус
                                    </th>
                                    <th className="px-2 py-2">
                                        <span className="sr-only">
                                            Действия
                                        </span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {analyses.data.map((a) => (
                                    <tr
                                        key={a.id}
                                        className="border-t hover:bg-muted/30"
                                    >
                                        <td className="px-2 py-2 whitespace-nowrap tabular-nums">
                                            <Link
                                                href={show(a.id)}
                                                className="hover:underline"
                                            >
                                                {a.created_at
                                                    ? dateFormat.format(
                                                          new Date(
                                                              a.created_at,
                                                          ),
                                                      )
                                                    : '—'}
                                            </Link>
                                        </td>
                                        <td className="max-w-40 truncate px-2 py-2 xl:max-w-72">
                                            <Link
                                                href={show(a.id)}
                                                className="hover:underline"
                                            >
                                                {a.title || (
                                                    <span className="text-muted-foreground">
                                                        Анализ №{a.id}
                                                    </span>
                                                )}
                                            </Link>
                                        </td>
                                        <td className="px-2 py-2 whitespace-nowrap tabular-nums">
                                            {formatCoords(a.lat, a.lon)}
                                        </td>
                                        <td className="px-2 py-2 text-right whitespace-nowrap tabular-nums">
                                            {a.radius_km} км
                                        </td>
                                        <td className="px-2 py-2 whitespace-nowrap">
                                            {formatPeriod(a.year, a.month)}
                                        </td>
                                        <td className="px-2 py-2">
                                            <VhiValue value={a.vhi_mean} />
                                        </td>
                                        <td className="px-2 py-2">
                                            <StatusBadge
                                                status={a.status}
                                                label={a.status_label}
                                            />
                                        </td>
                                        <td className="px-1 py-1 text-right">
                                            <DeleteAnalysisButton
                                                id={a.id}
                                                compact
                                            />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {analyses.last_page > 1 && (
                    <div className="flex items-center justify-between text-sm text-muted-foreground">
                        <span>
                            {analyses.from}–{analyses.to} из {analyses.total}
                        </span>
                        <div className="flex gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={!analyses.prev_page_url}
                                asChild={!!analyses.prev_page_url}
                            >
                                {analyses.prev_page_url ? (
                                    <Link
                                        href={analyses.prev_page_url}
                                        preserveScroll
                                    >
                                        Назад
                                    </Link>
                                ) : (
                                    <span>Назад</span>
                                )}
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={!analyses.next_page_url}
                                asChild={!!analyses.next_page_url}
                            >
                                {analyses.next_page_url ? (
                                    <Link
                                        href={analyses.next_page_url}
                                        preserveScroll
                                    >
                                        Вперёд
                                    </Link>
                                ) : (
                                    <span>Вперёд</span>
                                )}
                            </Button>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

AnalysesIndex.layout = {
    breadcrumbs: [{ title: 'Анализы', href: index() }],
};
