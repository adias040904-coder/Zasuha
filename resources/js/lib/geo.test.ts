import { describe, expect, it } from 'vite-plus/test';
import {
    areaBounds,
    areaSizeLabel,
    clickToFields,
    parsePoint,
    parseRadiusKm,
    zoomForRadius,
} from '@/lib/geo';

describe('клик по карте → поля формы', () => {
    it('округляет до 4 знаков', () => {
        expect(clickToFields({ lat: 54.870049, lng: 69.150051 })).toEqual({
            lat: '54.8700',
            lon: '69.1501',
        });
    });

    it('приводит долготу к −180…180 после прокрутки карты по кругу', () => {
        expect(clickToFields({ lat: 50, lng: 69.25 + 360 })).toEqual({
            lat: '50.0000',
            lon: '69.2500',
        });
        expect(clickToFields({ lat: 50, lng: 69.25 - 720 })).toEqual({
            lat: '50.0000',
            lon: '69.2500',
        });
    });
});

describe('поля формы → точка на карте', () => {
    it('корректные числа', () => {
        expect(parsePoint('54.87', '69.15')).toEqual({
            lat: 54.87,
            lon: 69.15,
        });
    });

    it('запятая вместо точки', () => {
        expect(parsePoint('54,87', '69,15')).toEqual({
            lat: 54.87,
            lon: 69.15,
        });
    });

    it.each([
        ['', '69.15'],
        ['54.87', ''],
        ['abc', '69.15'],
        ['54.87', '69.15x'],
        ['95', '69.15'],
        ['54.87', '200'],
    ])('нет точки для «%s», «%s»', (lat, lon) => {
        expect(parsePoint(lat, lon)).toBeNull();
    });
});

describe('радиус для круга', () => {
    it('в пределах 1–50 км', () => {
        expect(parseRadiusKm('10')).toBe(10);
        expect(parseRadiusKm('2,5')).toBe(2.5);
    });

    it.each(['', '0', '-3', '51', 'abc'])('нет круга для «%s»', (value) => {
        expect(parseRadiusKm(value)).toBeNull();
    });
});

describe('масштаб под радиус', () => {
    it('меньше радиус — крупнее масштаб', () => {
        expect(zoomForRadius(1)).toBeGreaterThan(zoomForRadius(10));
        expect(zoomForRadius(10)).toBeGreaterThan(zoomForRadius(50));
    });

    it('в разумных пределах', () => {
        expect(zoomForRadius(50)).toBeGreaterThanOrEqual(7);
        expect(zoomForRadius(1)).toBeLessThanOrEqual(13);
    });
});

describe('прямоугольная область', () => {
    it('совпадает с расчётом скрипта на эталонной точке', () => {
        // те же числа — в gee/tests/test_vhi_buffer.py
        const b = areaBounds(50.0, 70.0, 30);
        const round = (v: number) => Math.round(v * 1e4) / 1e4;

        expect({
            south: round(b.south),
            west: round(b.west),
            north: round(b.north),
            east: round(b.east),
        }).toEqual({ south: 49.8191, west: 69.5807, north: 50.1809, east: 70.4193 });
    });

    it('альбомная 3:2 с центром в точке', () => {
        const b = areaBounds(54.87, 69.15, 10);

        expect((b.south + b.north) / 2).toBeCloseTo(54.87, 10);
        expect((b.west + b.east) / 2).toBeCloseTo(69.15, 10);
        expect(b.east - b.west).toBeGreaterThan(b.north - b.south);
    });

    it('подписывает размер области', () => {
        expect(areaSizeLabel(10)).toBe('20 × 13,3 км');
        expect(areaSizeLabel(30)).toBe('60 × 40 км');
        expect(areaSizeLabel(2.5)).toBe('5 × 3,3 км');
    });
});
