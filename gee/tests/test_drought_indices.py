"""Тесты индексов увлажнения и сводного индекса CDI (без Google Earth Engine)."""

import sys
from pathlib import Path

import numpy as np
import pytest

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

import drought_indices as di  # noqa: E402

BASE = range(2001, 2026)
SEASON = range(5, 10)


# ---------- SPI-3 ----------

def precipitation(seed=1):
    rng = np.random.default_rng(seed)
    return {(y, m): float(rng.gamma(2.0, 15.0)) for y in range(2001, 2027) for m in range(1, 13)}


def test_spi_сухой_период_отрицательный_влажный_положительный():
    p = precipitation()
    for m in (5, 6, 7):
        p[(2020, m)] = 1.0
        p[(2021, m)] = 120.0

    assert di.spi3(p, 2020, 7, BASE) < -1.5
    assert di.spi3(p, 2021, 7, BASE) > 1.5


def test_spi_по_норме_около_нуля_со_стандартным_разбросом():
    p = precipitation(2)
    values = [di.spi3(p, y, 7, BASE) for y in BASE]

    assert np.mean(values) == pytest.approx(0, abs=0.15)
    assert np.std(values) == pytest.approx(1, abs=0.2)


def test_spi_за_март_берёт_январь_и_февраль():
    p = precipitation(3)
    before = di.spi3(p, 2010, 3, BASE)
    p[(2010, 1)] += 200

    assert di.spi3(p, 2010, 3, BASE) > before


def test_spi_без_одного_из_месяцев_нет_значения():
    p = precipitation()
    p[(2026, 6)] = None

    assert di.spi3(p, 2026, 7, BASE) is None


def test_spi_с_нулевыми_осадками_конечный():
    p = {(y, m): (0.0 if y % 3 == 0 else 5.0 + y % 7) for y in range(2001, 2027) for m in range(1, 13)}

    assert -di.Z_LIMIT <= di.spi3(p, 2001, 8, BASE) < 0


# ---------- SEI и SMCI ----------

def test_sei_стандартизованная_аномалия():
    values = {(y, 7): float(y % 5) for y in BASE}  # 0..4 поровну: среднее 2
    values[(2026, 7)] = 2.0

    assert di.standardized(values, 2026, 7, BASE) == pytest.approx(0)
    assert di.standardized(values, 2005, 7, BASE) < -1


def test_sei_без_данных_или_без_разброса_нет_значения():
    constant = {(y, 7): 3.0 for y in BASE}

    assert di.standardized(constant, 2010, 7, BASE) is None
    assert di.standardized({}, 2010, 7, BASE) is None


@pytest.mark.parametrize("value, expected", [(0.10, 0), (0.05, 0), (0.34, 100), (0.50, 100), (0.22, 50)])
def test_smci_ограничен_0_100(value, expected):
    values = {(y, 7): 0.10 + 0.01 * (y - 2001) for y in BASE}
    values[(2026, 7)] = value

    assert di.min_max(values, 2026, 7, BASE) == pytest.approx(expected)


# ---------- CDI ----------

@pytest.fixture(scope="module")
def inputs():
    """Четыре связанных показателя: общий сигнал увлажнения плюс шум."""
    rng = np.random.default_rng(7)
    data = {name: {} for name in di.CDI_INPUTS}
    for y in range(2001, 2027):
        for m in SEASON:
            common = rng.normal()
            for name in di.CDI_INPUTS:
                data[name][(y, m)] = float(0.7 * common + 0.7 * rng.normal())
    for name in di.CDI_INPUTS:
        data[name][(2012, 7)] = -9.0
        data[name][(2016, 7)] = 9.0
        base = [data[name][(y, 7)] for y in BASE]
        data[name][(2026, 7)] = float(np.median(base))
    return data


@pytest.fixture(scope="module")
def cdi(inputs):
    return di.cdi(inputs, [(y, 7) for y in range(2001, 2027)], BASE, SEASON)


def test_cdi_сухо_ниже_нормы_влажно_выше(cdi):
    assert cdi[(2012, 7)] < -1.5
    assert cdi[(2012, 7)] < cdi[(2026, 7)] < cdi[(2016, 7)]


def test_cdi_на_шкале_стандартного_нормального(cdi):
    base = [cdi[(y, 7)] for y in BASE]

    assert np.mean(base) == pytest.approx(0, abs=0.35)
    assert np.std(base) == pytest.approx(1, abs=0.35)


def test_cdi_воспроизводим(inputs, cdi):
    assert di.cdi(inputs, [(2012, 7), (2020, 7)], BASE, SEASON) == {k: cdi[k] for k in [(2012, 7), (2020, 7)]}


def test_cdi_без_одного_показателя_нет_значения(inputs):
    broken = {k: dict(v) for k, v in inputs.items()}
    broken["sei"][(2026, 7)] = None

    result = di.cdi(broken, [(2026, 7), (2012, 7)], BASE, SEASON)

    assert result[(2026, 7)] is None
    assert result[(2012, 7)] is not None


def test_cdi_при_слишком_коротком_ряде_нет_значений():
    empty = {name: {(2001, 7): 1.0} for name in di.CDI_INPUTS}

    assert di.cdi(empty, [(2001, 7)], BASE, SEASON) == {(2001, 7): None}
