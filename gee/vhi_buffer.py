"""
Индекс засухи VHI (Vegetation Health Index) в области вокруг точки через Google Earth Engine.

VCI = (NDVI - NDVImin) / (NDVImax - NDVImin) * 100     — состояние растительности, ограничен 0–100
TCI = (LSTmax - LST)   / (LSTmax - LSTmin)   * 100     — температурный стресс, ограничен 0–100
VHI = 0.5 * VCI + 0.5 * TCI                             (Kogan)

min/max берутся по фиксированному многолетнему ряду (BASE_START..BASE_END) для того же месяца,
поэтому VHI показывает, насколько этот месяц хуже/лучше нормы.

Данные: MODIS MOD13Q1 (NDVI, 250 м, 16 дней), MOD11A2 (LST день, 1 км, 8 дней).
Маска растительности: ESA WorldCover v200 (вода, застройка, голый грунт, снег/лёд исключены).
Сезон расчёта: март–октябрь южнее 46° с. ш., иначе май–сентябрь.

Кроме VHI считаются VCI, TCI, SPI-3 (осадки CHIRPS, севернее 50° — ERA5-Land), SEI и SMCI (испарение и влажность почвы
ERA5-Land) и сводный индекс CDI — см. drought_indices.py.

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
from concurrent.futures import ThreadPoolExecutor

import ee

import drought_indices as di

NDVI_COL = "MODIS/061/MOD13Q1"
LST_COL = "MODIS/061/MOD11A2"
WORLDCOVER_COL = "ESA/WorldCover/v200"
PRECIPITATION_COL = "UCSB-CHG/CHIRPS/PENTAD"
LAND_COL = "ECMWF/ERA5_LAND/MONTHLY_AGGR"
CHIRPS_MAX_LAT = 50.0  # севернее CHIRPS данных не даёт — осадки берём из ERA5-Land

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

# Сезон расчёта: на юге вегетация начинается раньше и заканчивается позже.
# Те же границы — в StoreAnalysisRequest (Laravel).
SOUTH_LATITUDE = 46.0
SEASON_SOUTH = range(3, 11)
SEASON_NORTH = range(5, 10)


def season_months(lat: float) -> range:
    return SEASON_SOUTH if lat < SOUTH_LATITUDE else SEASON_NORTH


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

def vegetation_indices(year: int, month: int, base: dict, mask: ee.Image) -> ee.Image:
    """Слои VHI, VCI и TCI с одной и той же маской: пиксель есть либо во всех трёх, либо ни в одном."""
    ndvi = _ndvi_month(year, month)
    lst = _lst_month(year, month)
    vci = ndvi.subtract(base["nmin"]).divide(base["nmax"].subtract(base["nmin"])).multiply(100).clamp(0, 100)
    tci = base["lmax"].subtract(lst).divide(base["lmax"].subtract(base["lmin"])).multiply(100).clamp(0, 100)
    vhi = vci.multiply(0.5).add(tci.multiply(0.5)).updateMask(mask).rename("VHI")
    return vhi.addBands(vci.updateMask(vhi.mask()).rename("VCI")).addBands(tci.updateMask(vhi.mask()).rename("TCI"))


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

    if not LAT_RANGE[0] <= a.lat <= LAT_RANGE[1]:
        raise ValidationError(f"Широта должна быть от {LAT_RANGE[0]} до {LAT_RANGE[1]}")
    if not LON_RANGE[0] <= a.lon <= LON_RANGE[1]:
        raise ValidationError(f"Долгота должна быть от {LON_RANGE[0]} до {LON_RANGE[1]}")
    if a.month not in season_months(a.lat):
        period = "марта–октября" if a.lat < SOUTH_LATITUDE else "мая–сентября"
        raise ValidationError(f"Для этой широты расчёт возможен только для {period}")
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


def drought_map_urls(region: ee.Geometry, images: ee.Image) -> dict:
    """Картинки области в EPSG:3857, шириной MAP_WIDTH_PX:
    layer, vci_layer, tci_layer — классы засухи на прозрачном фоне (для наложения на карту),
    map — слой VHI на белом фоне с чёрной рамкой (для скачивания).
    """
    def colorize(band):
        return classify(images.select(band)).visualize(min=1, max=5, palette=PALETTE)

    colored = colorize("VHI")
    white = ee.Image.constant([255, 255, 255]).rename(["vis-red", "vis-green", "vis-blue"]).toByte()
    frame = (
        ee.Image().byte()
        .paint(ee.FeatureCollection([ee.Feature(region)]), 1, 4)  # 4 px по линии: внутрь области попадает 2 px
        .visualize(palette=["000000"])
    )
    params = {"region": region, "crs": "EPSG:3857", "dimensions": MAP_WIDTH_PX, "format": "png"}
    return {
        "layer_png_url": colored.getThumbURL(params),
        "vci_layer_png_url": colorize("VCI").getThumbURL(params),
        "tci_layer_png_url": colorize("TCI").getThumbURL(params),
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


# ---------- все индексы ----------

def _month_sequence(year: int, month: int) -> list[tuple[int, int]]:
    """Все месяцы с января BASE_START по более поздний из конца нормы и месяца запроса."""
    end = max((BASE_END, 12), (year, month))
    return [(y, m) for y in range(BASE_START, end[0] + 1) for m in range(1, 13) if (y, m) <= end]


def vegetation_month_series(region: ee.Geometry, month: int, years: list[int], mask: ee.Image) -> dict:
    """{год: {VHI, VCI, TCI}} — средние по области за один месяц разных лет (один запрос к GEE)."""
    base = baseline(month)
    rows = ee.List([
        vegetation_indices(y, month, base, mask).reduceRegion(ee.Reducer.mean(), region, scale=250, maxPixels=1e9)
        for y in years
    ]).getInfo()
    return dict(zip(years, rows))


def merge_moisture(months: list[tuple[int, int]], rain: list[dict], land: list[dict], use_chirps: bool) -> dict:
    """Ответы GEE → ряды {показатель: {(год, месяц): значение или None}}."""
    by_month = {tuple(int(x) for x in row["ym"].split("-")): row for row in land}
    if use_chirps:
        # Незаконченный месяц (не все шесть пентад) занизил бы сумму осадков
        precipitation = {m: row.get("precipitation") if row["n"] == 6 else None for m, row in zip(months, rain)}
    else:
        precipitation = {m: by_month.get(m, {}).get("land_precipitation") for m in months}
    return {
        "precipitation": precipitation,
        "evaporation": {m: by_month.get(m, {}).get("evaporation") for m in months},
        "soil": {m: by_month.get(m, {}).get("soil") for m in months},
    }


def moisture_series(region: ee.Geometry, months: list[tuple[int, int]], use_chirps: bool) -> dict:
    """Помесячные средние по области: осадки (мм), испарение (м), влажность почвы 0–28 см."""
    def precipitation(pair):
        pair = ee.List(pair)
        start = ee.Date.fromYMD(pair.get(0), pair.get(1), 1)
        pentads = ee.ImageCollection(PRECIPITATION_COL).filterDate(start, start.advance(1, "month"))
        mean = pentads.sum().reduceRegion(ee.Reducer.mean(), region, scale=1000)
        return ee.Dictionary({"n": pentads.size()}).combine(mean)

    def land(img):
        # Слои почвы 0–7 и 7–28 см: среднее, взвешенное по толщине
        soil = img.expression("(a * 7 + b * 21) / 28", {
            "a": img.select("volumetric_soil_water_layer_1"), "b": img.select("volumetric_soil_water_layer_2"),
        }).rename("soil")
        # В ERA5 испарение отрицательное (поток от поверхности)
        evaporation = img.select("total_evaporation_sum").multiply(-1).rename("evaporation")
        rain_mm = img.select("total_precipitation_sum").multiply(1000).rename("land_precipitation")
        mean = soil.addBands(evaporation).addBands(rain_mm).reduceRegion(ee.Reducer.mean(), region, scale=1000)
        return ee.Feature(None, mean).set("ym", img.date().format("YYYY-M"))

    first, last = months[0], months[-1]
    era = ee.ImageCollection(LAND_COL).filterDate(
        ee.Date.fromYMD(*first, 1), ee.Date.fromYMD(*last, 1).advance(1, "month"))
    rain, soil = ee.List([
        ee.List([list(m) for m in months]).map(precipitation) if use_chirps else ee.List([]),
        ee.FeatureCollection(era.map(land)).toList(len(months) + 1).map(lambda f: ee.Feature(f).toDictionary()),
    ]).getInfo()

    return merge_moisture(months, rain, soil, use_chirps)


def _rounded(value: float | None, digits: int) -> float | None:
    return None if value is None else round(value, digits)


def build_indices(vegetation: dict, moisture: dict | None, month: int, years: list[int], season: range) -> dict:
    """{год: {vci, tci, spi3, sei, smci, cdi}} по готовым рядам, без обращений к GEE.

    vegetation: {месяц: {год: {VHI, VCI, TCI}}}; moisture — результат moisture_series или None.
    """
    base_years = range(BASE_START, BASE_END + 1)
    wet = {"spi3": {}, "sei": {}, "smci": {}}
    cdi = {}

    if moisture is not None:
        targets = {(y, m) for y in base_years for m in season} | {(y, month) for y in years}
        for y, m in targets:
            wet["spi3"][(y, m)] = di.spi3(moisture["precipitation"], y, m, base_years)
            wet["sei"][(y, m)] = di.standardized(moisture["evaporation"], y, m, base_years)
            wet["smci"][(y, m)] = di.min_max(moisture["soil"], y, m, base_years)
        vhi = {(y, m): row.get("VHI") for m, rows in vegetation.items() for y, row in rows.items()}
        cdi = di.cdi({**wet, "vhi": vhi}, [(y, month) for y in years], base_years, season)

    result = {}
    for y in years:
        row = vegetation[month].get(y, {})
        result[y] = {
            "vci": _rounded(row.get("VCI"), 1),
            "tci": _rounded(row.get("TCI"), 1),
            "spi3": _rounded(wet["spi3"].get((y, month)), 2),
            "sei": _rounded(wet["sei"].get((y, month)), 2),
            "smci": _rounded(wet["smci"].get((y, month)), 1),
            "cdi": _rounded(cdi.get((y, month)), 2),
        }
    return result


def _moisture_or_none(region: ee.Geometry, months: list[tuple[int, int]], use_chirps: bool) -> dict | None:
    """Ошибка данных увлажнения не отменяет расчёт VHI; ошибка сети — ведёт к повтору задачи."""
    try:
        return moisture_series(region, months, use_chirps)
    except Exception as exc:  # noqa: BLE001
        if classify_error(exc)[0] == "network":
            raise
        traceback.print_exc(file=sys.stderr)
        return None


def compute(a: argparse.Namespace) -> dict:
    """Все обращения к GEE."""
    check_month_has_data(a.year, a.month)

    bounds = area_bounds(a.lat, a.lon, a.radius)
    region = area_region(bounds)
    mask = vegetation_mask()
    season = season_months(a.lat)
    images = vegetation_indices(a.year, a.month, baseline(a.month), mask)

    base_years = list(range(BASE_START, BASE_END + 1))
    request_years = list(range(BASE_START, max(BASE_END, a.year) + 1))

    # Месяцы — параллельно, но не больше пяти запросов сразу, чтобы не упереться в лимит GEE
    with ThreadPoolExecutor(max_workers=5) as pool:
        stats = pool.submit(vhi_stats, region, images.select("VHI"))
        moisture = pool.submit(_moisture_or_none, region, _month_sequence(a.year, a.month),
                               bounds["north"] <= CHIRPS_MAX_LAT)
        months = {
            m: pool.submit(vegetation_month_series, region, m, request_years if m == a.month else base_years, mask)
            for m in season
        }
        maps = pool.submit(drought_map_urls, region, images)
        result = {
            "stats": stats.result(),
            "map_bounds": {k: round(v, 6) for k, v in bounds.items()},
            **maps.result(),
        }
        vegetation = {m: f.result() for m, f in months.items()}
        moisture = moisture.result()

    years = list(range(a.series_from or a.year, a.year + 1))
    indices = build_indices(vegetation, moisture, a.month, years, season)
    result["indices"] = indices[a.year]
    if a.series_from:
        result["series"] = [{"year": y, "vhi": _rounded(vegetation[a.month][y].get("VHI"), 1)} for y in years]
        result["index_series"] = [{"year": y, **indices[y]} for y in years]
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
        "vci_layer_png_url": computed["vci_layer_png_url"],
        "tci_layer_png_url": computed["tci_layer_png_url"],
        "map_png_url": computed["map_png_url"],
        "stats": computed.get("stats"),
        "legend": [{"class": c, "vhi": r, "label": n, "color": col} for c, r, n, col in CLASSES],
    }
    result["indices"] = computed["indices"]
    for key in ("series", "index_series"):
        if key in computed:
            result[key] = computed[key]

    _emit(result)
    return 0


if __name__ == "__main__":
    sys.exit(main())
