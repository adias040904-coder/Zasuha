import { describe, expect, it } from 'vite-plus/test';
import {
    DROUGHT_CLASSES,
    formatCoords,
    formatPeriod,
    isFinalStatus,
    seriesForChart,
    vhiClass,
    vhiVerdict,
} from '@/lib/vhi';

describe('классы засухи', () => {
    it('пять классов в цветах шкалы', () => {
        expect(DROUGHT_CLASSES.map((c) => c.color)).toEqual([
            '#8b0000',
            '#e31a1c',
            '#fd8d3c',
            '#fed976',
            '#41ab5d',
        ]);
    });

    it.each([
        [0, 'экстремальная засуха'],
        [9.9, 'экстремальная засуха'],
        [10, 'сильная засуха'],
        [19.99, 'сильная засуха'],
        [20, 'умеренная засуха'],
        [27.4, 'умеренная засуха'],
        [30, 'слабая засуха'],
        [39.9, 'слабая засуха'],
        [40, 'засухи нет'],
        [100, 'засухи нет'],
    ])('VHI %s → %s', (value, label) => {
        expect(vhiClass(value)?.label).toBe(label);
    });

    it('null → нет класса', () => {
        expect(vhiClass(null)).toBeNull();
    });
});

describe('словесная оценка', () => {
    it('значение и класс', () => {
        expect(vhiVerdict(27.4)).toBe('27.4 — умеренная засуха');
    });

    it('целое значение с десятичной частью', () => {
        expect(vhiVerdict(40)).toBe('40.0 — засухи нет');
    });

    it('нет данных', () => {
        expect(vhiVerdict(null)).toBe('нет данных');
    });
});

describe('форматирование', () => {
    it('период', () => {
        expect(formatPeriod(2025, 7)).toBe('июль 2025');
        expect(formatPeriod(2001, 5)).toBe('май 2001');
    });

    it('координаты', () => {
        expect(formatCoords(54.87, 69.15)).toBe('54.8700, 69.1500');
    });

    it('финальные статусы', () => {
        expect(isFinalStatus('done')).toBe(true);
        expect(isFinalStatus('failed')).toBe(true);
        expect(isFinalStatus('pending')).toBe(false);
        expect(isFinalStatus('running')).toBe(false);
    });
});

describe('ряд для графика', () => {
    it('сохраняет null как разрыв и сортирует по году', () => {
        expect(
            seriesForChart([
                { year: 2020, vhi: 33.1 },
                { year: 2019, vhi: null },
                { year: 2018, vhi: 63.9 },
            ]),
        ).toEqual([
            { year: 2018, vhi: 63.9 },
            { year: 2019, vhi: null },
            { year: 2020, vhi: 33.1 },
        ]);
    });

    it('пустой или отсутствующий ряд', () => {
        expect(seriesForChart(null)).toEqual([]);
        expect(seriesForChart([])).toEqual([]);
    });
});
