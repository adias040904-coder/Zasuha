import type { Bounds } from '@/lib/geo';
import type { IndexRow, IndexValues } from '@/lib/indices';
import type { AnalysisStatus, SeriesPoint } from '@/lib/vhi';

export type AnalysisSummary = {
    id: number;
    title: string | null;
    lat: number;
    lon: number;
    radius_km: number;
    year: number;
    month: number;
    series_from: number | null;
    status: AnalysisStatus;
    status_label: string;
    vhi_mean: number | null;
    created_at: string | null;
};

export type LegendItem = {
    class: number;
    vhi: string;
    label: string;
    color: string;
};

export type AnalysisDetails = AnalysisSummary & {
    class_share: Record<string, number> | null;
    series: SeriesPoint[] | null;
    legend: LegendItem[] | null;
    baseline: string;
    error_message: string | null;
    started_at: string | null;
    finished_at: string | null;
    /** Границы прямоугольной области; null у старых анализов, посчитанных по кругу. */
    bounds: Bounds | null;
    image_url: string | null;
    layer_url: string | null;
    vci_layer_url: string | null;
    tci_layer_url: string | null;
    /** null у анализов, посчитанных до появления индексов. */
    indices: IndexValues | null;
    index_series: IndexRow[] | null;
    download_url: string | null;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
