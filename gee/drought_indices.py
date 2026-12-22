"""
Индексы увлажнения (SPI-3, SEI, SMCI) и сводный индекс CDI по рядам средних по области.

Чистые функции без обращений к Google Earth Engine. Ряд — словарь {(год, месяц): значение или None}.
Норма для всех индексов — тот же календарный месяц за годы base_years.
"""

from __future__ import annotations

from collections.abc import Iterable

import numpy as np
import pyvinecopulib as pv
from pyvinecopulib.families import parametric
from scipy import stats

Series = dict[tuple[int, int], float | None]

Z_LIMIT = 3.0    # при 25 годах нормы значения за ±3 не имеют смысла
MIN_YEARS = 15   # меньше — норму не считаем

# VCI и TCI сюда не входят: они уже учтены в VHI
CDI_INPUTS = ("spi3", "sei", "smci", "vhi")
CDI_SEED = [20270101]
CDI_SAMPLE = 20_000          # выборка для совместной вероятности
CDI_KENDALL_SAMPLE = 4_000   # выборка для функции Кендалла


def _base_values(values: Series, month: int, base_years: Iterable[int]) -> np.ndarray | None:
    base = [values.get((y, month)) for y in base_years]
    base = np.array([v for v in base if v is not None], dtype=float)
    return base if len(base) >= MIN_YEARS else None


def _to_z(probability: float) -> float:
    return float(np.clip(stats.norm.ppf(probability), -Z_LIMIT, Z_LIMIT))


# ---------- SPI-3 ----------

def three_month_sums(precipitation: Series) -> Series:
    """Сумма за месяц и два предыдущих; None, если хотя бы одного нет."""
    result: Series = {}
    for year, month in precipitation:
        parts = [precipitation.get((year, month - k) if month > k else (year - 1, month - k + 12)) for k in range(3)]
        result[(year, month)] = None if any(p is None for p in parts) else float(sum(parts))
    return result


def spi3(precipitation: Series, year: int, month: int, base_years: Iterable[int]) -> float | None:
    """SPI за три месяца: гамма-распределение (оценка Тома), нулевые суммы учтены отдельной долей."""
    sums = three_month_sums(precipitation)
    value = sums.get((year, month))
    base = _base_values(sums, month, base_years)
    if value is None or base is None:
        return None

    wet = base[base > 0]
    if len(wet) < MIN_YEARS // 2:
        return None
    a = np.log(wet.mean()) - np.log(wet).mean()
    if a <= 1e-9:  # все суммы одинаковы
        return None
    shape = (1 + np.sqrt(1 + 4 * a / 3)) / (4 * a)
    zero_share = 1 - len(wet) / len(base)

    if value <= 0:
        return _to_z(max(zero_share / 2, 1e-6))
    return _to_z(zero_share + (1 - zero_share) * stats.gamma.cdf(value, shape, scale=wet.mean() / shape))


# ---------- SEI и SMCI ----------

def standardized(values: Series, year: int, month: int, base_years: Iterable[int]) -> float | None:
    """Стандартизованная аномалия: (значение − среднее нормы) / СКО нормы."""
    value = values.get((year, month))
    base = _base_values(values, month, base_years)
    if value is None or base is None or base.std(ddof=1) < 1e-12:
        return None
    return float(np.clip((value - base.mean()) / base.std(ddof=1), -Z_LIMIT, Z_LIMIT))


def min_max(values: Series, year: int, month: int, base_years: Iterable[int]) -> float | None:
    """0 — минимум нормы, 100 — максимум; за пределами нормы ограничивается."""
    value = values.get((year, month))
    base = _base_values(values, month, base_years)
    if value is None or base is None or base.max() - base.min() < 1e-12:
        return None
    return float(np.clip(100 * (value - base.min()) / (base.max() - base.min()), 0, 100))


# ---------- CDI ----------

def _empirical(value: float, base: np.ndarray) -> float:
    """Эмпирическая вероятность непревышения, строго внутри (0, 1)."""
    n = len(base)
    return float(((base < value).sum() + 0.5 * (base == value).sum() + 0.5) / (n + 1))


def _joint_probability(points: np.ndarray, sample: np.ndarray) -> np.ndarray:
    """Доля выборки, где все показатели не выше, чем в точке."""
    return np.array([(sample <= p).all(axis=1).mean() for p in points])


def cdi(inputs: dict[str, Series], targets: Iterable[tuple[int, int]],
        base_years: Iterable[int], season: Iterable[int]) -> dict[tuple[int, int], float | None]:
    """Сводный индекс для пар (год, месяц).

    1. Каждый показатель → вероятность по норме своего месяца.
    2. Vine-Copula подбирается по всем месяцам сезона за годы нормы.
    3. Совместная вероятность → функция Кендалла → стандартная нормальная шкала:
       сама совместная вероятность четырёх величин всегда мала и не сравнима со шкалой SPI.
    """
    base_years, targets = list(base_years), list(targets)
    empty = {t: None for t in targets}

    base = {(name, m): _base_values(inputs[name], m, base_years) for name in CDI_INPUTS for m in season}
    if any(v is None for v in base.values()):
        return empty

    def probabilities(year: int, month: int) -> list[float] | None:
        row = [inputs[name].get((year, month)) for name in CDI_INPUTS]
        if any(v is None for v in row):
            return None
        return [_empirical(v, base[(name, month)]) for name, v in zip(CDI_INPUTS, row)]

    training = [p for y in base_years for m in season if (p := probabilities(y, m)) is not None]
    controls = pv.FitControlsVinecop(family_set=parametric, num_threads=1)
    copula = pv.Vinecop.from_data(np.asfortranarray(np.array(training)), controls=controls)
    sample = copula.sample(CDI_SAMPLE, seeds=CDI_SEED)
    kendall = np.sort(_joint_probability(sample[:CDI_KENDALL_SAMPLE], sample))

    result = dict(empty)
    for target in targets:
        point = probabilities(*target)
        if point is None:
            continue
        joint = _joint_probability(np.array([point]), sample)[0]
        # среднее «меньше» и «не больше»: в хвосте у выборки бывают совпадения
        rank = (np.searchsorted(kendall, joint, "left") + np.searchsorted(kendall, joint, "right")) / 2
        result[target] = _to_z((rank + 0.5) / (len(kendall) + 1))
    return result
