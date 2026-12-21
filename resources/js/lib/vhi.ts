// Классы засухи по VHI (шкала Когана) — те же, что в gee/vhi_buffer.py.
export type DroughtClass = {
    code: number;
    range: string;
    label: string;
    color: string;
    min: number;
};

export const DROUGHT_CLASSES: DroughtClass[] = [
    {
        code: 1,
        range: '< 10',
        label: 'экстремальная засуха',
        color: '#8b0000',
        min: -Infinity,
    },
    {
        code: 2,
        range: '10–20',
        label: 'сильная засуха',
        color: '#e31a1c',
        min: 10,
    },
    {
        code: 3,
        range: '20–30',
        label: 'умеренная засуха',
        color: '#fd8d3c',
        min: 20,
    },
    {
        code: 4,
        range: '30–40',
        label: 'слабая засуха',
        color: '#fed976',
        min: 30,
    },
    { code: 5, range: '≥ 40', label: 'засухи нет', color: '#41ab5d', min: 40 },
];

export const NO_DROUGHT_THRESHOLD = 40;

export type AnalysisStatus = 'pending' | 'running' | 'done' | 'failed';

export type SeriesPoint = { year: number; vhi: number | null };

const MONTHS = [
    'январь',
    'февраль',
    'март',
    'апрель',
    'май',
    'июнь',
    'июль',
    'август',
    'сентябрь',
    'октябрь',
    'ноябрь',
    'декабрь',
];

export const GROWING_MONTHS = [5, 6, 7, 8, 9].map((value) => ({
    value,
    label: MONTHS[value - 1],
}));

export function vhiClass(
    value: number | null | undefined,
): DroughtClass | null {
    if (value === null || value === undefined || Number.isNaN(value)) {
        return null;
    }

    return [...DROUGHT_CLASSES].reverse().find((c) => value >= c.min) ?? null;
}

export function vhiVerdict(value: number | null | undefined): string {
    const cls = vhiClass(value);

    return cls
        ? `${(value as number).toFixed(1)} — ${cls.label}`
        : 'нет данных';
}

export function formatPeriod(year: number, month: number): string {
    return `${MONTHS[month - 1]} ${year}`;
}

export function formatCoords(lat: number, lon: number): string {
    return `${lat.toFixed(4)}, ${lon.toFixed(4)}`;
}

export function isFinalStatus(status: AnalysisStatus): boolean {
    return status === 'done' || status === 'failed';
}

export function seriesForChart(
    series: SeriesPoint[] | null | undefined,
): SeriesPoint[] {
    return [...(series ?? [])].sort((a, b) => a.year - b.year);
}
