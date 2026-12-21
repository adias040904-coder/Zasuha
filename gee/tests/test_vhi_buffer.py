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
    "map_bounds": {"south": 54.75, "west": 68.97, "north": 54.99, "east": 69.33},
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

    assert data["error"]["message"] == "VHI считается только для мая–сентября"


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
