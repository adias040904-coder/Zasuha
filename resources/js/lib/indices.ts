// Индексы анализа: названия, пояснения и шкалы. Расчёт — в gee/vhi_buffer.py и gee/drought_indices.py.
import { DROUGHT_CLASSES, monthLabel, vhiClass } from '@/lib/vhi';
import type { DroughtClass, SeriesPoint } from '@/lib/vhi';

export type ComputedIndexKey = 'vci' | 'tci' | 'spi3' | 'sei' | 'smci' | 'cdi';
export type IndexKey = 'vhi' | ComputedIndexKey;
export type IndexValues = Record<ComputedIndexKey, number | null>;
export type IndexRow = { year: number } & IndexValues;
export type IndexPoint = { year: number; value: number | null };

type Scale = {
    domain: [number, number];
    ticks: number[];
    threshold: number;
    thresholdLabel: string;
    digits: number;
    signed: boolean;
};

// 0–100: чем больше, тем лучше; классы как у VHI
const PERCENT: Scale = {
    domain: [0, 100],
    ticks: [0, 20, 40, 60, 80, 100],
    threshold: 40,
    thresholdLabel: '40 — засухи нет',
    digits: 1,
    signed: false,
};

// Отклонение от нормы: 0 — норма, минус — суше
const STANDARD: Scale = {
    domain: [-3, 3],
    ticks: [-3, -2, -1, 0, 1, 2, 3],
    threshold: -0.5,
    thresholdLabel: '−0.5 — граница засухи',
    digits: 2,
    signed: true,
};

export type IndexInfo = {
    key: IndexKey;
    name: string;
    hint: string;
    scale: Scale;
};

export const INDICES: IndexInfo[] = [
    {
        key: 'cdi',
        name: 'CDI',
        hint: 'сводный: осадки, испарение, влажность почвы и VHI',
        scale: STANDARD,
    },
    {
        key: 'vhi',
        name: 'VHI',
        hint: 'общее состояние растений: VCI и TCI поровну',
        scale: PERCENT,
    },
    {
        key: 'vci',
        name: 'VCI',
        hint: 'зелень по сравнению с нормой месяца',
        scale: PERCENT,
    },
    {
        key: 'tci',
        name: 'TCI',
        hint: 'температура: чем ниже, тем сильнее перегрев',
        scale: PERCENT,
    },
    {
        key: 'spi3',
        name: 'SPI-3',
        hint: 'осадки за три месяца',
        scale: STANDARD,
    },
    {
        key: 'sei',
        name: 'SEI',
        hint: 'фактическое испарение: мало — не хватает влаги',
        scale: STANDARD,
    },
    {
        key: 'smci',
        name: 'SMCI',
        hint: 'влажность верхних 28 см почвы',
        scale: PERCENT,
    },
];

export function indexInfo(key: IndexKey): IndexInfo {
    return INDICES.find((i) => i.key === key) as IndexInfo;
}

// Верхняя граница класса включается: ровно −1 — уже умеренная засуха
const STANDARD_LIMITS: [number, number][] = [
    [-2, 1],
    [-1.5, 2],
    [-1, 3],
    [-0.5, 4],
];

export function indexClass(
    key: IndexKey,
    value: number | null | undefined,
): DroughtClass | null {
    if (value === null || value === undefined || Number.isNaN(value)) {
        return null;
    }

    if (indexInfo(key).scale === PERCENT) {
        return vhiClass(value);
    }

    const code = STANDARD_LIMITS.find(([limit]) => value <= limit)?.[1] ?? 5;

    return DROUGHT_CLASSES.find((c) => c.code === code) ?? null;
}

export function formatIndex(
    key: IndexKey,
    value: number | null | undefined,
): string {
    if (value === null || value === undefined) {
        return 'нет данных';
    }

    const { digits, signed } = indexInfo(key).scale;
    const text = Math.abs(value).toFixed(digits);
    const sign = value < 0 ? '−' : signed && value > 0 ? '+' : '';

    return sign + text;
}

/** Ряд выбранного индекса по возрастанию лет. */
export function indexSeries(
    key: IndexKey,
    vhi: SeriesPoint[] | null,
    rest: IndexRow[] | null,
): IndexPoint[] {
    const points =
        key === 'vhi'
            ? (vhi ?? []).map((p) => ({ year: p.year, value: p.vhi }))
            : (rest ?? []).map((p) => ({ year: p.year, value: p[key] }));

    return points.sort((a, b) => a.year - b.year);
}

export type SeasonLimits = {
    southLatitude: number;
    seasonSouth: [number, number];
    seasonNorth: [number, number];
};

/** Месяцы, доступные для широты; пока широта не введена — сезон севера, он подходит везде. */
export function seasonMonths(
    latText: string,
    limits: SeasonLimits,
): { value: number; label: string }[] {
    const lat = Number.parseFloat(latText.replace(',', '.'));
    const [first, last] =
        lat < limits.southLatitude ? limits.seasonSouth : limits.seasonNorth;

    return Array.from({ length: last - first + 1 }, (_, i) => ({
        value: first + i,
        label: monthLabel(first + i),
    }));
}
