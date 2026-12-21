"""
Индекс засухи VHI (Vegetation Health Index) в области вокруг точки через Google Earth Engine.

VCI = (NDVI - NDVImin) / (NDVImax - NDVImin) * 100     — состояние растительности, ограничен 0–100
TCI = (LSTmax - LST)   / (LSTmax - LSTmin)   * 100     — температурный стресс, ограничен 0–100
VHI = 0.5 * VCI + 0.5 * TCI                             (Kogan)

min/max берутся по фиксированному многолетнему ряду (BASE_START..BASE_END) для того же месяца,
поэтому VHI показывает, насколько этот месяц хуже/лучше нормы.

Данные: MODIS MOD13Q1 (NDVI, 250 м, 16 дней), MOD11A2 (LST день, 1 км, 8 дней).
Маска растительности: ESA WorldCover v200 (вода, застройка, голый грунт, снег/лёд исключены).
Считать имеет смысл только в вегетационный период (для севера РК примерно май–сентябрь).

Запуск (вывод — один JSON-объект в stdout, UTF-8; контракт — gee/README.md):
    python vhi_buffer.py --lat 54.87 --lon 69.15 --radius 10 --year 2025 --month 7 \
        --series-from 2015 --project my-gee-project

Коды выхода: 0 — успех, 2 — ошибка validation, 3 — ошибка gee, 4 — ошибка network.
"""

from __future__ import annotations

import argparse
import datetime
import json
import math
import socket
import sys
import traceback

import ee

NDVI_COL = "MODIS/061/MOD13Q1"
LST_COL = "MODIS/061/MOD11A2"
WORLDCOVER_COL = "ESA/WorldCover/v200"

BASE_START, BASE_END = 2001, 2025  # годы для многолетней нормы (фиксированы)
BASELINE = f"{BASE_START}-{BASE_END}"

# Классы ESA WorldCover, где VHI имеет смысл: лес, кустарник, луга, пашня,
# водно-болотные угодья, мангры, мхи и лишайники.
# Исключены: 50 — застройка, 60 — голый грунт, 70 — снег/лёд, 80 — вода.
VEGETATION_CLASSES = [10, 20, 30, 40, 90, 95, 100]

# Классы засухи по VHI (шкала Когана): 1 — самая сильная засуха, 5 — засухи нет
CLASSES = [
    (1, "< 10", "экстремальная засуха", "#8b0000"),
    (2, "10–20", "сильная засуха", "#e31a1c"),
    (3, "20–30", "умеренная засуха", "#fd8d3c"),
    (4, "30–40", "слабая засуха", "#fed976"),
    (5, "≥ 40", "засухи нет", "#41ab5d"),
]
PALETTE = [c[3].lstrip("#") for c in CLASSES]

GROWING_MONTHS = range(5, 10)

# Допустимые параметры запроса (совпадают с формой в Laravel)
LAT_RANGE = (40.5, 55.5)
LON_RANGE = (46.5, 87.5)
RADIUS_RANGE = (1.0, 50.0)
MIN_YEAR = 2001

EXIT_VALIDATION, EXIT_GEE, EXIT_NETWORK = 2, 3, 4


class ValidationError(Exception):
    """Ошибка входных данных или отсутствие данных — повтор не поможет."""


def init(project: str, service_account: str | None = None, key_file: str | None = None) -> None:
    """Инициализация GEE: на сервере — через сервисный аккаунт, локально — через обычный вход."""
    if service_account and key_file:
        creds = ee.ServiceAccountCredentials(service_account, key_file)
        ee.Initialize(creds, project=project)
    else:
        ee.Initialize(project=project)


# ---------- месячные композиты ----------

def _month_filter(col: ee.ImageCollection, year, month) -> ee.ImageCollection:
    return (
        col.filter(ee.Filter.calendarRange(year, year, "year"))
        .filter(ee.Filter.calendarRange(month, month, "month"))
    )


def _ndvi_month(year, month) -> ee.Image:
    col = (
        _month_filter(ee.ImageCollection(NDVI_COL), year, month)
        # SummaryQA: 0 — хорошее, 1 — пригодное; снег/облака отбрасываем
        .map(lambda img: img.select("NDVI").updateMask(img.select("SummaryQA").lte(1)))
    )
    return col.mean().multiply(0.0001).rename("ndvi")


def _lst_month(year, month) -> ee.Image:
    col = _month_filter(ee.ImageCollection(LST_COL), year, month).select("LST_Day_1km")
    return col.mean().multiply(0.02).rename("lst")  # Кельвины


def _stack(fn, month) -> ee.ImageCollection:
    years = ee.List.sequence(BASE_START, BASE_END)
    return ee.ImageCollection.fromImages(years.map(lambda y: fn(ee.Number(y), month)))


def baseline(month: int) -> dict:
    """Многолетние min/max NDVI и LST для месяца. Считается один раз и переиспользуется."""
    nd = _stack(_ndvi_month, month)
    ls = _stack(_lst_month, month)
    return {"nmin": nd.min(), "nmax": nd.max(), "lmin": ls.min(), "lmax": ls.max()}


def vegetation_mask() -> ee.Image:
    """1 там, где по WorldCover растительность.

    При масштабе запроса 250 м GEE берёт класс WorldCover из своих уменьшенных копий
    (пирамид), то есть по сути преобладающий класс в пикселе. Проверено на озере Тенгиз:
    результат совпадает с явным расчётом доли растительности ≥ 50% в пределах 0.1%,
    а явный расчёт (reduceResolution) не помещается в лимиты GEE для карты радиусом 50 км.
    """
    worldcover = ee.ImageCollection(WORLDCOVER_COL).first().select("Map")
    return worldcover.remap(VEGETATION_CLASSES, [1] * len(VEGETATION_CLASSES), 0).eq(1)


# ---------- VHI ----------

def vhi_image(year: int, month: int, base: dict | None = None, mask: ee.Image | None = None) -> ee.Image:
    base = base or baseline(month)
    mask = mask if mask is not None else vegetation_mask()
    ndvi = _ndvi_month(year, month)
    lst = _lst_month(year, month)
    vci = ndvi.subtract(base["nmin"]).divide(base["nmax"].subtract(base["nmin"])).multiply(100).clamp(0, 100)
    tci = base["lmax"].subtract(lst).divide(base["lmax"].subtract(base["lmin"])).multiply(100).clamp(0, 100)
    return vci.multiply(0.5).add(tci.multiply(0.5)).updateMask(mask).rename("VHI")


def classify(vhi: ee.Image) -> ee.Image:
    cls = (
        ee.Image(5)
        .where(vhi.lt(40), 4)
        .where(vhi.lt(30), 3)
        .where(vhi.lt(20), 2)
        .where(vhi.lt(10), 1)
    )
    return cls.updateMask(vhi.mask()).rename("class")


# Область анализа — альбомный прямоугольник 3:2: ширина 2R, высота 2R·2/3 (R — полуширина, км).
# Формула совпадает с areaBounds в resources/js/lib/geo.ts.
KM_PER_DEG_LON_AT_EQUATOR = 111.320
KM_PER_DEG_LAT = 110.574
AREA_ASPECT = 2 / 3  # высота / ширина


def area_bounds(lat: float, lon: float, radius_km: float) -> dict:
    """Границы прямоугольника области в градусах: {south, west, north, east}."""
    half_lon = radius_km / (KM_PER_DEG_LON_AT_EQUATOR * math.cos(math.radians(lat)))
    half_lat = radius_km * AREA_ASPECT / KM_PER_DEG_LAT
    return {"south": lat - half_lat, "west": lon - half_lon, "north": lat + half_lat, "east": lon + half_lon}


def area_region(bounds: dict) -> ee.Geometry:
    # geodesic=False: прямоугольник в градусах остаётся прямоугольником на веб-карте (EPSG:3857)
    return ee.Geometry.Rectangle(
        [bounds["west"], bounds["south"], bounds["east"], bounds["north"]], proj="EPSG:4326", geodesic=False
    )


# ---------- проверки ----------

def validate(a: argparse.Namespace, today: datetime.date | None = None) -> None:
    current_year = (today or datetime.date.today()).year

    if a.month not in GROWING_MONTHS:
        raise ValidationError("VHI считается только для мая–сентября")
    if not LAT_RANGE[0] <= a.lat <= LAT_RANGE[1]:
        raise ValidationError(f"Широта должна быть от {LAT_RANGE[0]} до {LAT_RANGE[1]}")
    if not LON_RANGE[0] <= a.lon <= LON_RANGE[1]:
        raise ValidationError(f"Долгота должна быть от {LON_RANGE[0]} до {LON_RANGE[1]}")
    if not RADIUS_RANGE[0] <= a.radius <= RADIUS_RANGE[1]:
        raise ValidationError(f"Радиус должен быть от {RADIUS_RANGE[0]:g} до {RADIUS_RANGE[1]:g} км")
    if not MIN_YEAR <= a.year <= current_year:
        raise ValidationError(f"Год должен быть от {MIN_YEAR} до {current_year}")
    if a.series_from is not None and not MIN_YEAR <= a.series_from <= a.year:
        raise ValidationError(f"Год начала динамики должен быть от {MIN_YEAR} до года анализа")


def check_month_has_data(year: int, month: int) -> None:
    ndvi_count = _month_filter(ee.ImageCollection(NDVI_COL), year, month).size()
    lst_count = _month_filter(ee.ImageCollection(LST_COL), year, month).size()
    counts = ee.List([ndvi_count, lst_count]).getInfo()
    if min(counts) == 0:
        raise ValidationError("Нет спутниковых данных за выбранный месяц")


# ---------- результаты для интерфейса ----------

MAP_WIDTH_PX = 1200


def drought_map_urls(region: ee.Geometry, vhi: ee.Image) -> dict:
    """Две картинки области в EPSG:3857, шириной MAP_WIDTH_PX:
    layer — только классы засухи на прозрачном фоне (для наложения на карту),
    map — тот же слой на белом фоне с чёрной рамкой (для скачивания).
    """
    colored = classify(vhi).visualize(min=1, max=5, palette=PALETTE)
    white = ee.Image.constant([255, 255, 255]).rename(["vis-red", "vis-green", "vis-blue"]).toByte()
    frame = (
        ee.Image().byte()
        .paint(ee.FeatureCollection([ee.Feature(region)]), 1, 4)  # 4 px по линии: внутрь области попадает 2 px
        .visualize(palette=["000000"])
    )
    params = {"region": region, "crs": "EPSG:3857", "dimensions": MAP_WIDTH_PX, "format": "png"}
    return {
        "layer_png_url": colored.getThumbURL(params),
        "map_png_url": white.blend(colored).blend(frame).getThumbURL(params),
    }


def vhi_stats(region: ee.Geometry, vhi: ee.Image) -> dict:
    """Средний VHI по области и доли площади по классам засухи (в %)."""
    reducer = ee.Reducer.mean().combine(ee.Reducer.count(), sharedInputs=True)
    stats = vhi.reduceRegion(reducer, region, scale=250, maxPixels=1e9)
    hist = classify(vhi).reduceRegion(
        ee.Reducer.frequencyHistogram(), region, scale=250, maxPixels=1e9
    ).get("class")
    mean, count, hist = ee.List([stats.get("VHI_mean"), stats.get("VHI_count"), hist]).getInfo()

    if not count:
        raise ValidationError("В выбранной области нет растительности для расчёта")

    hist = hist or {}
    total = sum(hist.values()) or 1
    shares = {
        name: round(100 * hist.get(str(code), 0) / total, 1)
        for code, _, name, _ in CLASSES
    }
    return {"vhi_mean": round(mean, 1) if mean is not None else None, "class_share_pct": shares}


def vhi_series(region: ee.Geometry, month: int, start_year: int, end_year: int,
               base: dict, mask: ee.Image) -> list[dict]:
    """Динамика: средний VHI по области за один и тот же месяц разных лет (один запрос к GEE)."""
    years = list(range(start_year, end_year + 1))
    values = ee.List([
        vhi_image(y, month, base, mask)
        .reduceRegion(ee.Reducer.mean(), region, scale=250, maxPixels=1e9)
        .get("VHI")
        for y in years
    ]).getInfo()
    return [{"year": y, "vhi": round(v, 1) if v is not None else None} for y, v in zip(years, values)]


def compute(a: argparse.Namespace) -> dict:
    """Все обращения к GEE. Норма и маска строятся один раз и переиспользуются."""
    check_month_has_data(a.year, a.month)

    bounds = area_bounds(a.lat, a.lon, a.radius)
    region = area_region(bounds)
    base = baseline(a.month)
    mask = vegetation_mask()
    vhi = vhi_image(a.year, a.month, base, mask)

    result = {
        "stats": vhi_stats(region, vhi),
        "map_bounds": {k: round(v, 6) for k, v in bounds.items()},
        **drought_map_urls(region, vhi),
    }
    if a.series_from:
        result["series"] = vhi_series(region, a.month, a.series_from, a.year, base, mask)
    return result


# ---------- ошибки и запуск ----------

class _Parser(argparse.ArgumentParser):
    def error(self, message):  # вместо печати usage и выхода с кодом 2 — ошибка в JSON
        raise ValidationError("Некорректные параметры запуска")


_NETWORK_HINTS = (
    "connection aborted", "connection reset", "connection refused", "failed to establish",
    "name resolution", "temporary failure", "max retries exceeded", "remote end closed",
    "service unavailable", "getaddrinfo",
)


def _network_exception_types() -> tuple:
    types: list[type] = [ConnectionError, TimeoutError, socket.timeout, socket.gaierror]
    try:
        import requests
        types += [requests.exceptions.ConnectionError, requests.exceptions.Timeout]
    except ImportError:
        pass
    try:
        import google.auth.exceptions
        types.append(google.auth.exceptions.TransportError)
    except ImportError:
        pass
    try:
        import urllib3.exceptions
        types += [urllib3.exceptions.ProtocolError, urllib3.exceptions.NewConnectionError,
                  urllib3.exceptions.TimeoutError]
    except ImportError:
        pass
    try:
        import httplib2
        types.append(httplib2.HttpLib2Error)
    except ImportError:
        pass
    return tuple(types)


def classify_error(exc: BaseException) -> tuple[str, str, int]:
    """(тип, сообщение для пользователя, код выхода). Сообщение — без путей, ключей и трейсов."""
    if isinstance(exc, ValidationError):
        return "validation", str(exc), EXIT_VALIDATION

    if isinstance(exc, _network_exception_types()):
        return "network", "Сервис Google Earth Engine недоступен (ошибка сети). Повторите позже.", EXIT_NETWORK

    text = str(exc).lower()

    if isinstance(exc, ee.EEException) and any(hint in text for hint in _NETWORK_HINTS):
        return "network", "Сервис Google Earth Engine недоступен (ошибка сети). Повторите позже.", EXIT_NETWORK

    if any(hint in text for hint in ("not initialized", "authorize", "credential", "permission",
                                     "not registered", "denied", "unauthenticated", "forbidden")):
        message = "Нет доступа к Google Earth Engine: проверьте проект и учётные данные."
    elif any(hint in text for hint in ("too many concurrent", "too many requests", "quota",
                                       "rate limit", "resource exhausted")):
        message = "Превышена квота Google Earth Engine. Повторите позже."
    elif any(hint in text for hint in ("computation timed out", "memory limit", "user memory")):
        message = "Google Earth Engine не успел выполнить расчёт. Попробуйте меньший радиус."
    else:
        message = "Ошибка Google Earth Engine при расчёте. Повторите позже."

    return "gee", message, EXIT_GEE


def _emit(payload: dict) -> None:
    print(json.dumps(payload, ensure_ascii=False, indent=2))


def main(argv: list[str] | None = None) -> int:
    # Всегда UTF-8, независимо от кодировки консоли Windows (cp1251/cp866)
    for stream in (sys.stdout, sys.stderr):
        if hasattr(stream, "reconfigure"):
            stream.reconfigure(encoding="utf-8")

    p = _Parser(description="VHI в области вокруг точки (GEE)")
    p.add_argument("--lat", type=float, required=True)
    p.add_argument("--lon", type=float, required=True)
    p.add_argument("--radius", type=float, default=10, help="полуширина области, км (ширина 2R, высота 2R·2/3)")
    p.add_argument("--year", type=int, required=True)
    p.add_argument("--month", type=int, required=True)
    p.add_argument("--series-from", type=int, help="начальный год для динамики")
    p.add_argument("--project", required=True, help="Google Cloud проект с Earth Engine")
    p.add_argument("--service-account")
    p.add_argument("--key-file")

    try:
        a = p.parse_args(argv)
        validate(a)
        init(a.project, a.service_account, a.key_file)
        computed = compute(a)
    except Exception as exc:  # noqa: BLE001 — любая ошибка превращается в JSON по контракту
        error_type, message, code = classify_error(exc)
        if error_type != "validation":
            traceback.print_exc(file=sys.stderr)
        _emit({"error": {"type": error_type, "message": message}})
        return code

    result = {
        "point": {"lat": a.lat, "lon": a.lon, "radius_km": a.radius},
        "period": {"year": a.year, "month": a.month},
        "baseline": BASELINE,
        "area": "rectangle",
        "map_bounds": computed["map_bounds"],
        "layer_png_url": computed["layer_png_url"],
        "map_png_url": computed["map_png_url"],
        "stats": computed.get("stats"),
        "legend": [{"class": c, "vhi": r, "label": n, "color": col} for c, r, n, col in CLASSES],
    }
    if "series" in computed:
        result["series"] = computed["series"]

    _emit(result)
    return 0


if __name__ == "__main__":
    sys.exit(main())
