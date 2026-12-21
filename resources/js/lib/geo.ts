// Связь мини-карты с полями формы. Диапазоны проверяет сервер; здесь — только то, что можно нарисовать.
export type Point = { lat: number; lon: number };

const RADIUS_MIN_KM = 1;
const RADIUS_MAX_KM = 50;

function toNumber(text: string): number | null {
    const normalized = text.trim().replace(',', '.');

    if (normalized === '' || !/^-?\d+(\.\d+)?$/.test(normalized)) {
        return null;
    }

    return Number(normalized);
}

/** Координаты клика → значения полей (4 знака, долгота в −180…180). */
export function clickToFields(latlng: { lat: number; lng: number }): {
    lat: string;
    lon: string;
} {
    const lon = ((((latlng.lng + 180) % 360) + 360) % 360) - 180;

    return { lat: latlng.lat.toFixed(4), lon: lon.toFixed(4) };
}

/** Значения полей → точка для маркера, или null, если её нельзя нарисовать. */
export function parsePoint(latText: string, lonText: string): Point | null {
    const lat = toNumber(latText);
    const lon = toNumber(lonText);

    if (
        lat === null ||
        lon === null ||
        Math.abs(lat) > 90 ||
        Math.abs(lon) > 180
    ) {
        return null;
    }

    return { lat, lon };
}

/** Радиус из поля в км, или null вне 1–50 км. */
export function parseRadiusKm(text: string): number | null {
    const radius = toNumber(text);

    return radius !== null && radius >= RADIUS_MIN_KM && radius <= RADIUS_MAX_KM
        ? radius
        : null;
}

/** Масштаб, при котором круг радиуса r км целиком помещается в карту высотой ~300 px. */
export function zoomForRadius(radiusKm: number): number {
    return Math.max(5, Math.min(13, Math.floor(Math.log2(11600 / radiusKm))));
}
