import { describe, expect, it } from 'vite-plus/test';
import {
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
