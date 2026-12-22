import 'leaflet/dist/leaflet.css';
import { useEffect, useState } from 'react';
import {
    CircleMarker,
    ImageOverlay,
    LayersControl,
    MapContainer,
    Rectangle,
    TileLayer,
    useMap,
    useMapEvents,
} from 'react-leaflet';
import type { Bounds } from '@/lib/geo';

type Props = {
    bounds: Bounds;
    center: { lat: number; lon: number };
    layerUrl: string;
    alt: string;
};

type LatLngBounds = [[number, number], [number, number]];

// Подложки. Тайлы грузит браузер пользователя напрямую у провайдеров.
const BASE_LAYERS = [
    {
        name: 'Рельеф',
        url: 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',
        maxZoom: 17,
        attribution:
            'Данные: &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>, SRTM | Стиль: &copy; <a href="https://opentopomap.org">OpenTopoMap</a> (CC-BY-SA)',
    },
    {
        name: 'Спутник',
        url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
        maxZoom: 18,
        attribution:
            'Снимки &copy; Esri, Maxar, Earthstar Geographics, GIS User Community',
    },
    {
        name: 'Схема',
        url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
        maxZoom: 19,
        attribution:
            '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    },
] as const;

const DROUGHT_LAYER = 'Засуха';
const AREA_COLOR = '#111827';

/** Leaflet меряет контейнер один раз; при смене раскладки пересчитываем размер и держим область в кадре. */
function FitArea({ area }: { area: LatLngBounds }) {
    const map = useMap();

    useEffect(() => {
        let fitted = false;
        const observer = new ResizeObserver(() => {
            map.invalidateSize();

            if (!fitted) {
                map.fitBounds(area, { padding: [16, 16], animate: false });
                fitted = true;
            }
        });
        observer.observe(map.getContainer());

        return () => observer.disconnect();
    }, [map, area]);

    return null;
}

/** Следит, включён ли слой засухи в переключателе слоёв. */
function TrackOverlay({ onChange }: { onChange: (on: boolean) => void }) {
    useMapEvents({
        overlayadd: (e) => e.name === DROUGHT_LAYER && onChange(true),
        overlayremove: (e) => e.name === DROUGHT_LAYER && onChange(false),
    });

    return null;
}

export function DroughtResultMap({ bounds, center, layerUrl, alt }: Props) {
    const [opacity, setOpacity] = useState(75);
    const [layerOn, setLayerOn] = useState(true);
    const [area] = useState<LatLngBounds>(() => [
        [bounds.south, bounds.west],
        [bounds.north, bounds.east],
    ]);

    return (
        <div className="grid gap-2">
            <div
                className="aspect-[3/2] w-full overflow-hidden rounded-md border"
                role="img"
                aria-label={alt}
            >
                <MapContainer
                    bounds={area}
                    className="size-full"
                    scrollWheelZoom
                >
                    {/* На узком экране переключатель свёрнут в значок, чтобы не закрывать карту. */}
                    <LayersControl
                        position="topright"
                        collapsed={window.innerWidth < 640}
                    >
                        {BASE_LAYERS.map((layer, i) => (
                            <LayersControl.BaseLayer
                                key={layer.name}
                                name={layer.name}
                                checked={i === 0}
                            >
                                <TileLayer
                                    url={layer.url}
                                    maxZoom={layer.maxZoom}
                                    attribution={layer.attribution}
                                />
                            </LayersControl.BaseLayer>
                        ))}
                        <LayersControl.Overlay name={DROUGHT_LAYER} checked>
                            <ImageOverlay
                                url={layerUrl}
                                bounds={area}
                                opacity={opacity / 100}
                                className="drought-layer"
                            />
                        </LayersControl.Overlay>
                    </LayersControl>
                    <Rectangle
                        bounds={area}
                        pathOptions={{
                            color: AREA_COLOR,
                            weight: 2,
                            fill: false,
                            interactive: false,
                        }}
                    />
                    <CircleMarker
                        center={[center.lat, center.lon]}
                        radius={5}
                        pathOptions={{
                            color: '#ffffff',
                            weight: 2,
                            fillColor: AREA_COLOR,
                            fillOpacity: 1,
                            interactive: false,
                        }}
                    />
                    <FitArea area={area} />
                    <TrackOverlay onChange={setLayerOn} />
                </MapContainer>
            </div>
            <label className="flex items-center gap-3 text-sm">
                <span className="shrink-0 text-muted-foreground">
                    Прозрачность слоя засухи
                </span>
                <input
                    type="range"
                    min={0}
                    max={100}
                    step={5}
                    value={100 - opacity}
                    disabled={!layerOn}
                    onChange={(e) => setOpacity(100 - Number(e.target.value))}
                    className="w-full max-w-60 accent-foreground disabled:opacity-50"
                />
                <span className="w-10 text-right tabular-nums">
                    {100 - opacity}%
                </span>
            </label>
        </div>
    );
}
