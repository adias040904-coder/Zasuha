import { describe, expect, it } from 'vite-plus/test';
import {
    INDICES,
    formatIndex,
    indexClass,
    indexInfo,
    indexSeries,
    seasonMonths,
} from '@/lib/indices';

describe('класс индекса', () => {
    it.each([
        [0.4, 5],
        [-0.49, 5],
        [-0.5, 4],
        [-0.99, 4],
        [-1, 3],
        [-1.2, 3],
        [-1.5, 2],
        [-1.99, 2],
        [-2, 1],
        [-3, 1],
    ])('SPI-3 %s → класс %i', (value, code) => {
        expect(indexClass('spi3', value)?.code).toBe(code);
    });

    it.each([
        [40, 5],
        [39.9, 4],
        [0, 1],
    ])('SMCI %s → класс %i (шкала VHI)', (value, code) => {
        expect(indexClass('smci', value)?.code).toBe(code);
    });

    it('без значения класса нет', () => {
        expect(indexClass('cdi', null)).toBeNull();
    });
});

describe('подписи', () => {
    it('стандартизованные — со знаком и двумя знаками, проценты — с одним', () => {
        expect(formatIndex('spi3', -1.2)).toBe('−1.20');
        expect(formatIndex('cdi', 0.5)).toBe('+0.50');
        expect(formatIndex('sei', 0)).toBe('0.00');
        expect(formatIndex('vci', 30.1)).toBe('30.1');
        expect(formatIndex('vci', null)).toBe('нет данных');
    });

    it('семь индексов, у каждого есть название и пояснение', () => {
        expect(INDICES.map((i) => i.key)).toEqual([
            'cdi',
            'vhi',
            'vci',
            'tci',
            'spi3',
            'sei',
            'smci',
        ]);
        expect(INDICES.every((i) => i.name && i.hint)).toBe(true);
    });

    it('порог засухи зависит от шкалы', () => {
        expect(indexInfo('spi3').scale.threshold).toBe(-0.5);
        expect(indexInfo('vhi').scale.threshold).toBe(40);
    });
});

describe('ряд для графика', () => {
    const vhi = [
        { year: 2025, vhi: 19.4 },
        { year: 2024, vhi: null },
    ];
    const rest = [
        { year: 2024, vci: 1, tci: 2, spi3: null, sei: 0, smci: 3, cdi: 1 },
        { year: 2025, vci: 1, tci: 2, spi3: -1.7, sei: 0, smci: 3, cdi: -1.5 },
    ];

    it('VHI берётся из своего ряда, по возрастанию лет', () => {
        expect(indexSeries('vhi', vhi, rest)).toEqual([
            { year: 2024, value: null },
            { year: 2025, value: 19.4 },
        ]);
    });

    it('остальные — из ряда индексов', () => {
        expect(indexSeries('spi3', vhi, rest)).toEqual([
            { year: 2024, value: null },
            { year: 2025, value: -1.7 },
        ]);
        expect(indexSeries('spi3', vhi, null)).toEqual([]);
        expect(indexSeries('vhi', null, null)).toEqual([]);
    });
});

describe('месяцы сезона', () => {
    const limits = {
        southLatitude: 46,
        seasonSouth: [3, 10] as [number, number],
        seasonNorth: [5, 9] as [number, number],
    };

    it.each([
        ['42', 3, 10],
        ['45,9', 3, 10],
        ['46', 5, 9],
        ['', 5, 9],
        ['abc', 5, 9],
    ])('широта «%s»: %i–%i', (lat, first, last) => {
        const months = seasonMonths(lat, limits);

        expect(months[0].value).toBe(first);
        expect(months.at(-1)?.value).toBe(last);
    });
});
