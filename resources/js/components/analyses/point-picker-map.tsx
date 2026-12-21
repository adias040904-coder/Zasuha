import 'leaflet/dist/leaflet.css';
import { useEffect, useRef } from 'react';
import {
    CircleMarker,
    MapContainer,
    Rectangle,
    TileLayer,
    useMap,
    useMapEvents,
} from 'react-leaflet';
import type { Point } from '@/lib/geo';
import { areaBounds, clickToFields, zoomForRadius } from '@/lib/geo';

type Bounds = {
    latMin: number;
    latMax: number;
    lonMin: number;
    lonMax: number;
};

type Props = {
    point: Point | null;
    radiusKm: number | null;
    bounds: Bounds;
    onPick: (fields: { lat: string; lon: string }) => void;
};

const AREA_COLOR = '#2563eb';

/** Клик по карте → поля формы. Помечает, что изменение пришло с карты, чтобы не дёргать вид. */
function ClickToPick({
    onPick,
    fromClick,
}: {
    onPick: Props['onPick'];
    fromClick: React.RefObject<boolean>;
}) {
    useMapEvents({
        click(event) {
            fromClick.current = true;
            onPick(clickToFields(event.latlng));
        },
    });

    return null;
}

/** Поля формы → вид карты: при ручном вводе центрирует на точке и подбирает масштаб под размер области. */
function FollowFields({
    point,
    radiusKm,
    fromClick,
}: {
    point: Point | null;
    radiusKm: number | null;
    fromClick: React.RefObject<boolean>;
}) {
    const map = useMap();
    const lat = point?.lat;
    const lon = point?.lon;

    useEffect(() => {
        if (fromClick.current) {
            fromClick.current = false;
            return;
        }

        if (lat !== undefined && lon !== undefined) {
            map.setView([lat, lon], zoomForRadius(radiusKm ?? 10), {
                animate: false,
            });
        }
    }, [map, lat, lon, radiusKm, fromClick]);

    return null;
}

/** Leaflet меряет контейнер один раз; при смене раскладки страницы пересчитываем размер. */
function KeepSizeInSync({
    fitWhileEmpty,
}: {
    fitWhileEmpty: [[number, number], [number, number]] | null;
}) {
    const map = useMap();
    const fit = useRef(fitWhileEmpty);

    useEffect(() => {
        fit.current = fitWhileEmpty;
    });

    useEffect(() => {
        const observer = new ResizeObserver(() => {
            map.invalidateSize();

            // Пока точка не выбрана — держим в кадре допустимую область.
            if (fit.current) {
                map.fitBounds(fit.current, { animate: false });
            }
        });
        observer.observe(map.getContainer());

        return () => observer.disconnect();
    }, [map]);

    return null;
}

function toLatLngBounds(b: {
    south: number;
    west: number;
    north: number;
    east: number;
}): [[number, number], [number, number]] {
    return [
        [b.south, b.west],
        [b.north, b.east],
    ];
}

export function PointPickerMap({ point, radiusKm, bounds, onPick }: Props) {
    const fromClick = useRef(false);
    const allowed: [[number, number], [number, number]] = [
        [bounds.latMin, bounds.lonMin],
        [bounds.latMax, bounds.lonMax],
    ];

    return (
        <div className="grid gap-1.5">
            <div className="h-80 overflow-hidden rounded-xl border xl:h-[28rem]">
                <MapContainer
                    {...(point
                        ? {
                              center: [point.lat, point.lon] as [
                                  number,
                                  number,
                              ],
                              zoom: zoomForRadius(radiusKm ?? 10),
                          }
                        : { bounds: allowed })}
                    className="size-full cursor-crosshair"
                    scrollWheelZoom
                    worldCopyJump
                >
                    <TileLayer
                        attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                        url="https://tile.openstreetmap.org/{z}/{x}/{y}.png"
                        maxZoom={18}
                    />
                    <Rectangle
                        bounds={allowed}
                        pathOptions={{
                            color: '#64748b',
                            weight: 1,
                            dashArray: '4 4',
                            fill: false,
                            interactive: false,
                        }}
                    />
                    {point && radiusKm !== null && (
                        <Rectangle
                            bounds={toLatLngBounds(
                                areaBounds(point.lat, point.lon, radiusKm),
                            )}
                            pathOptions={{
                                color: AREA_COLOR,
                                weight: 2,
                                fillOpacity: 0.12,
                                interactive: false,
                            }}
                        />
                    )}
                    {point && (
                        <CircleMarker
                            center={[point.lat, point.lon]}
                            radius={5}
                            pathOptions={{
                                color: '#ffffff',
                                weight: 2,
                                fillColor: AREA_COLOR,
                                fillOpacity: 1,
                                interactive: false,
                            }}
                        />
                    )}
                    <ClickToPick onPick={onPick} fromClick={fromClick} />
                    <KeepSizeInSync fitWhileEmpty={point ? null : allowed} />
                    <FollowFields
                        point={point}
                        radiusKm={radiusKm}
                        fromClick={fromClick}
                    />
                </MapContainer>
            </div>
            <p className="text-xs text-muted-foreground">
                Кликните по карте, чтобы выбрать точку. Синий прямоугольник —
                область расчёта, пунктир — допустимая зона.
            </p>
        </div>
    );
}
