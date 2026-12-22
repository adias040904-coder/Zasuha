"""Тесты частей vhi_buffer.py, не требующих доступа к Google Earth Engine.

Запуск: gee\\.venv\\Scripts\\python -m pytest gee
"""

import datetime
import json
import math
import socket
import sys
from pathlib import Path

import ee
import pytest

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

import vhi_buffer as vb  # noqa: E402

CURRENT_YEAR = datetime.date.today().year

VALID = ["--lat", "54.87", "--lon", "69.15", "--radius", "10", "--year", "2025", "--month", "7",
         "--series-from", "2015", "--project", "test-project"]


FAKE_COMPUTED = {
    "map_png_url": "https://example.test/map.png",
    "layer_png_url": "https://example.test/layer.png",
    "vci_layer_png_url": "https://example.test/vci.png",
    "tci_layer_png_url": "https://example.test/tci.png",
    "map_bounds": {"south": 54.75, "west": 68.97, "north": 54.99, "east": 69.33},
    "indices": {"vci": 30.1, "tci": 24.7, "spi3": -1.2, "sei": -0.8, "smci": 12.0, "cdi": -1.4},
}


def args_with(**overrides):
    values = dict(zip(VALID[0::2], VALID[1::2]))
    for key, value in overrides.items():
        flag = "--" + key.replace("_", "-")
        if value is None:
            values.pop(flag, None)
        else:
            values[flag] = str(value)
    return [item for pair in values.items() for item in pair]


@pytest.fixture
def no_gee(monkeypatch):
    """Подменяет обращения к GEE: init и compute записывают вызовы."""
    calls = {"init": 0, "compute": 0}

    def fake_init(*_args, **_kwargs):
        calls["init"] += 1

    def fake_compute(_args):
        calls["compute"] += 1
        return FAKE_COMPUTED

    monkeypatch.setattr(vb, "init", fake_init)
    monkeypatch.setattr(vb, "compute", fake_compute)
    return calls


def run_main(capsys, argv):
    code = vb.main(argv)
    out, err = capsys.readouterr()
    return code, json.loads(out), err


# ---------- проверка аргументов ----------

def test_корректные_аргументы_проходят(no_gee, capsys):
    code, data, _ = run_main(capsys, VALID)

    assert code == 0
    assert data["baseline"] == "2001-2025"
    assert data["area"] == "rectangle"
    assert data["map_bounds"] == FAKE_COMPUTED["map_bounds"]
    assert data["layer_png_url"] == "https://example.test/layer.png"
    assert data["map_png_url"] == "https://example.test/map.png"
    assert data["point"] == {"lat": 54.87, "lon": 69.15, "radius_km": 10.0}
    assert no_gee["compute"] == 1


@pytest.mark.parametrize("overrides", [
    {"lat": 40.4}, {"lat": 55.6},
    {"lon": 46.4}, {"lon": 87.6},
    {"radius": 0.9}, {"radius": 50.1},
    {"year": 2000}, {"year": CURRENT_YEAR + 1},
    {"month": 4}, {"month": 10}, {"month": 1},
    {"series_from": 2000}, {"series_from": 2026, "year": 2025},
])
def test_некорректные_аргументы_дают_validation_без_обращения_к_gee(no_gee, capsys, overrides):
    code, data, _ = run_main(capsys, args_with(**overrides))

    assert code == 2
    assert data["error"]["type"] == "validation"
    assert data["error"]["message"]
    assert no_gee["init"] == 0


@pytest.mark.parametrize("overrides", [
    {"lat": 40.5, "lon": 46.5, "radius": 1, "year": 2001, "month": 5, "series_from": 2001},
    {"lat": 55.5, "lon": 87.5, "radius": 50, "month": 9, "series_from": None},
])
def test_граничные_значения_допустимы(no_gee, capsys, overrides):
    code, _, _ = run_main(capsys, args_with(**overrides))

    assert code == 0


def test_зимний_месяц_понятное_сообщение(no_gee, capsys):
    _, data, _ = run_main(capsys, args_with(month=1))

    assert data["error"]["message"] == "Для этой широты расчёт возможен только для мая–сентября"


def test_ошибка_разбора_аргументов_тоже_json(no_gee, capsys):
    code, data, _ = run_main(capsys, ["--lat", "abc", "--project", "x"])

    assert code == 2
    assert data["error"]["type"] == "validation"


def test_без_года_динамики_поля_series_нет(monkeypatch, capsys):
    monkeypatch.setattr(vb, "init", lambda *a, **k: None)
    captured = {}

    def fake_compute(args):
        captured["series_from"] = args.series_from
        return FAKE_COMPUTED

    monkeypatch.setattr(vb, "compute", fake_compute)

    code, data, _ = run_main(capsys, args_with(series_from=None))

    assert code == 0
    assert captured["series_from"] is None
    assert "series" not in data


# ---------- ошибки GEE и сети ----------

@pytest.mark.parametrize("exc, expected_type, expected_code", [
    (vb.ValidationError("Нет спутниковых данных за выбранный месяц"), "validation", 2),
    (ee.EEException("Earth Engine client library not initialized."), "gee", 3),
    (ee.EEException("Permission denied: project not registered"), "gee", 3),
    (ee.EEException("Too many concurrent aggregations."), "gee", 3),
    (ee.EEException("Computation timed out."), "gee", 3),
    (ee.EEException("Connection aborted."), "network", 4),
    (socket.timeout("timed out"), "network", 4),
    (ConnectionError("reset by peer"), "network", 4),
    (TimeoutError(), "network", 4),
    (RuntimeError("unexpected"), "gee", 3),
])
def test_исключения_переводятся_в_тип_и_код(monkeypatch, capsys, exc, expected_type, expected_code):
    monkeypatch.setattr(vb, "init", lambda *a, **k: None)

    def boom(_args):
        raise exc

    monkeypatch.setattr(vb, "compute", boom)

    code, data, err = run_main(capsys, VALID)

    assert code == expected_code
    assert data["error"]["type"] == expected_type
    assert data["error"]["message"]
    if expected_type != "validation":
        assert "Traceback" in err


def test_сообщение_пользователю_без_путей_и_трейса(monkeypatch, capsys):
    monkeypatch.setattr(vb, "init", lambda *a, **k: None)

    def boom(_args):
        raise ee.EEException(r"Error reading C:\secret\key.json")

    monkeypatch.setattr(vb, "compute", boom)

    _, data, err = run_main(capsys, VALID)

    assert "secret" not in data["error"]["message"]
    assert "Traceback" not in data["error"]["message"]
    assert "secret" in err


@pytest.mark.parametrize("text, fragment", [
    ("Too many concurrent aggregations.", "квота"),
    ("Quota exceeded for quota metric", "квота"),
    ("Too many input pixels per output pixel. Need 1087, but only 1024 allowed.", "ошибка google earth engine"),
    ("Computation timed out.", "меньший радиус"),
])
def test_сообщения_gee_по_причине(text, fragment):
    error_type, message, _ = vb.classify_error(ee.EEException(text))

    assert error_type == "gee"
    assert fragment in message.lower()


def test_ошибка_инициализации_это_ошибка_gee(monkeypatch, capsys):
    def bad_init(*_a, **_k):
        raise ee.EEException("Please authorize access to your Earth Engine account")

    monkeypatch.setattr(vb, "init", bad_init)

    code, data, _ = run_main(capsys, VALID)

    assert code == 3
    assert "доступ" in data["error"]["message"].lower()


# ---------- классы засухи ----------

def test_пять_классов_с_цветами_шкалы():
    assert [c[3] for c in vb.CLASSES] == ["#8b0000", "#e31a1c", "#fd8d3c", "#fed976", "#41ab5d"]
    assert vb.BASELINE == "2001-2025"


# ---------- прямоугольная область ----------

KM_PER_DEG_LAT = 110.574


def _width_km(b, lat):
    return (b["east"] - b["west"]) * 111.320 * math.cos(math.radians(lat))


@pytest.mark.parametrize("lat, lon, radius", [(50.0, 70.0, 30), (54.87, 69.15, 10), (40.5, 46.5, 1), (55.5, 87.5, 50)])
def test_границы_альбомного_прямоугольника(lat, lon, radius):
    b = vb.area_bounds(lat, lon, radius)

    assert b["south"] < b["north"] and b["west"] < b["east"]
    assert (b["south"] + b["north"]) / 2 == pytest.approx(lat)
    assert (b["west"] + b["east"]) / 2 == pytest.approx(lon)
    assert _width_km(b, lat) == pytest.approx(2 * radius, rel=1e-6)
    assert (b["north"] - b["south"]) * KM_PER_DEG_LAT == pytest.approx(2 * radius * 2 / 3, rel=1e-6)


def test_эталонная_точка_совпадает_с_фронтендом():
    # Те же числа проверяются в resources/js/lib/geo.test.ts
    b = vb.area_bounds(50.0, 70.0, 30)

    assert {k: round(v, 4) for k, v in b.items()} == {
        "south": 49.8191, "west": 69.5807, "north": 50.1809, "east": 70.4193,
    }


# ---------- сезон и индексы ----------

@pytest.mark.parametrize("lat, month, ok", [
    (42.0, 3, True), (42.0, 10, True), (42.0, 2, False), (42.0, 11, False),
    (45.9999, 4, True), (46.0, 4, False), (54.0, 4, False), (54.0, 9, True),
])
def test_сезон_зависит_от_широты(no_gee, capsys, lat, month, ok):
    code, data, _ = run_main(capsys, args_with(lat=lat, month=month))

    assert code == (0 if ok else 2)
    if not ok:
        assert ("марта–октября" if lat < 46 else "мая–сентября") in data["error"]["message"]


def test_индексы_и_слои_в_результате(no_gee, capsys):
    _, data, _ = run_main(capsys, VALID)

    assert data["indices"] == FAKE_COMPUTED["indices"]
    assert data["vci_layer_png_url"].endswith("vci.png")
    assert data["tci_layer_png_url"].endswith("tci.png")


def fake_series(season):
    vegetation = {m: {y: {"VHI": float((y * m) % 97), "VCI": 40.04, "TCI": 60.06} for y in range(2001, 2027)}
                  for m in season}
    months = [(y, m) for y in range(2001, 2027) for m in range(1, 13)]
    moisture = {name: {(y, m): 1.0 + (y * k + m * 7) % 23 for y, m in months}
                for name, k in (("precipitation", 5), ("evaporation", 11), ("soil", 17))}
    return vegetation, moisture


def test_индексы_собираются_по_годам():
    season = vb.season_months(54)
    result = vb.build_indices(*fake_series(season), month=7, years=[2025, 2026], season=season)

    assert list(result) == [2025, 2026]
    assert result[2026]["vci"] == 40.0 and result[2026]["tci"] == 60.1
    assert all(v is not None for v in result[2026].values())


def test_без_данных_увлажнения_остаются_vci_и_tci():
    season = vb.season_months(54)
    vegetation, _ = fake_series(season)

    assert vb.build_indices(vegetation, None, 7, [2026], season)[2026] == {
        "vci": 40.0, "tci": 60.1, "spi3": None, "sei": None, "smci": None, "cdi": None,
    }


def test_era5_за_месяц_не_опубликован():
    season = vb.season_months(54)
    vegetation, moisture = fake_series(season)
    moisture["soil"][(2026, 7)] = moisture["evaporation"][(2026, 7)] = None

    row = vb.build_indices(vegetation, moisture, 7, [2026], season)[2026]

    assert row["spi3"] is not None
    assert row["sei"] is row["smci"] is row["cdi"] is None


def test_сбой_увлажнения_не_отменяет_расчёт_но_сеть_ведёт_к_повтору(monkeypatch, capsys):
    def failing(exc):
        def f(*_a):
            raise exc
        return f

    monkeypatch.setattr(vb, "moisture_series", failing(ee.EEException("Computation timed out.")))
    assert vb._moisture_or_none(None, [], True) is None

    monkeypatch.setattr(vb, "moisture_series", failing(ConnectionError("reset")))
    with pytest.raises(ConnectionError):
        vb._moisture_or_none(None, [], True)


def test_источник_осадков_и_незаконченный_месяц():
    months = [(2026, 6), (2026, 7)]
    rain = [{"n": 6, "precipitation": 12.0}, {"n": 4, "precipitation": 3.0}]
    land = [{"ym": "2026-6", "soil": 0.2, "evaporation": 0.05, "land_precipitation": 20.0},
            {"ym": "2026-7", "soil": 0.1, "evaporation": 0.03, "land_precipitation": 8.0}]

    chirps = vb.merge_moisture(months, rain, land, use_chirps=True)
    era = vb.merge_moisture(months, [], land[:1], use_chirps=False)

    assert chirps["precipitation"] == {(2026, 6): 12.0, (2026, 7): None}
    assert era["precipitation"] == {(2026, 6): 20.0, (2026, 7): None}
    assert era["soil"] == {(2026, 6): 0.2, (2026, 7): None}
