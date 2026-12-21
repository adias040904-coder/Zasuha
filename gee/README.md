# gee/ — расчёт индекса засухи VHI через Google Earth Engine

`vhi_buffer.py` считает VHI (по Когану) в прямоугольной области вокруг точки и печатает один JSON-объект в stdout (UTF-8).
Laravel вызывает его из задачи `RunVhiAnalysis` через `App\Services\Vhi\VhiScriptRunner` и опирается только на контракт ниже.

## Установка

Нужен Python 3.10+.

```powershell
py -3.13 -m venv gee\.venv
gee\.venv\Scripts\python -m pip install -r gee\requirements.txt
```

На Linux: `python3 -m venv gee/.venv && gee/.venv/bin/pip install -r gee/requirements.txt`.

Путь к интерпретатору указывается в `.env` (`GEE_PYTHON_BIN`).

## Доступ к Earth Engine

- **Локально:** `gee\.venv\Scripts\earthengine authenticate` (токен сохраняется в профиле пользователя), в `.env` заполнить только `GEE_PROJECT`.
- **Сервер:** сервисный аккаунт с ролью Earth Engine, JSON-ключ вне `public/` и вне git; в `.env` — `GEE_SERVICE_ACCOUNT` и `GEE_KEY_FILE` (абсолютный путь).

## Запуск вручную

```powershell
gee\.venv\Scripts\python gee\vhi_buffer.py --lat 54.87 --lon 69.15 --radius 10 --year 2025 --month 7 --series-from 2015 --project <GEE_PROJECT>
```

Тесты (без обращения к GEE):

```powershell
gee\.venv\Scripts\python -m pytest gee
```

## Метод

- NDVI — MODIS MOD13Q1 (250 м), только пиксели с `SummaryQA ≤ 1`; LST — дневная MODIS MOD11A2 (1 км). Месячные средние.
- VCI = (NDVI − NDVImin)/(NDVImax − NDVImin)·100, TCI = (LSTmax − LST)/(LSTmax − LSTmin)·100; каждый ограничен 0–100.
- VHI = 0.5·VCI + 0.5·TCI. Норма (min/max) — по тому же месяцу 2001–2025 (фиксирована).
- Маска растительности ESA WorldCover v200: исключены застройка (50), голый грунт (60), снег/лёд (70), вода (80).
- Область — альбомный прямоугольник 3:2 с центром в точке: ширина 2R, высота 2R·2/3 (R — `--radius`, полуширина).
  Границы в градусах: полуширина по долготе `R / (111.320·cos φ)`, полувысота `(2R/3) / 110.574`; та же формула — `areaBounds` в `resources/js/lib/geo.ts`.
- Статистика — в масштабе 250 м. Картинки — PNG шириной 1200 px в проекции EPSG:3857: слой засухи на прозрачном фоне (для наложения на карту по `map_bounds`) и тот же слой на белом фоне с рамкой (для скачивания).

Классы: 1 `< 10` экстремальная `#8b0000`; 2 `10–20` сильная `#e31a1c`; 3 `20–30` умеренная `#fd8d3c`; 4 `30–40` слабая `#fed976`; 5 `≥ 40` засухи нет `#41ab5d`.

## Параметры

| Аргумент | Допустимо |
|---|---|
| `--lat` | 40.5 … 55.5 |
| `--lon` | 46.5 … 87.5 |
| `--radius` | полуширина области, 1 … 50 км (по умолчанию 10) |
| `--year` | 2001 … текущий |
| `--month` | 5 … 9 |
| `--series-from` | необязательно; 2001 … `--year` |
| `--project` | Google Cloud проект с Earth Engine |
| `--service-account`, `--key-file` | необязательно, только вместе |

## Контракт вывода

Успех — код выхода `0`:

```json
{
  "point": {"lat": 54.87, "lon": 69.15, "radius_km": 10.0},
  "period": {"year": 2025, "month": 7},
  "baseline": "2001-2025",
  "area": "rectangle",
  "map_bounds": {"south": 54.809709, "west": 68.99389, "north": 54.930291, "east": 69.30611},
  "layer_png_url": "https://earthengine.googleapis.com/v1/projects/.../thumbnails/...:getPixels",
  "map_png_url": "https://earthengine.googleapis.com/v1/projects/.../thumbnails/...:getPixels",
  "stats": {
    "vhi_mean": 82.8,
    "class_share_pct": {
      "экстремальная засуха": 0.0, "сильная засуха": 0.0, "умеренная засуха": 0.0,
      "слабая засуха": 0.2, "засухи нет": 99.8
    }
  },
  "legend": [{"class": 1, "vhi": "< 10", "label": "экстремальная засуха", "color": "#8b0000"}],
  "series": [{"year": 2015, "vhi": 84.2}, {"year": 2016, "vhi": null}]
}
```

- `legend` — всегда 5 элементов (в примере сокращено).
- `series` — только если передан `--series-from`; год без данных — `"vhi": null`.
- `vhi_mean` — `null`, если среднее посчитать не удалось.
- `layer_png_url` и `map_png_url` — временные ссылки GEE: обе картинки нужно скачать сразу.
- `map_bounds` — углы области в градусах; слой накладывается на веб-карту ровно по ним.

Ошибка — JSON в stdout, трейс — в stderr:

```json
{"error": {"type": "validation", "message": "Нет спутниковых данных за выбранный месяц"}}
```

| Тип | Код | Когда | Повтор |
|---|---|---|---|
| `validation` | 2 | неверные параметры; нет снимков за месяц; в области нет растительности | нет |
| `gee` | 3 | нет доступа, квота, тайм-аут или иная ошибка Earth Engine | нет |
| `network` | 4 | сеть, DNS, обрыв соединения | один раз (решает Laravel) |

Сообщение `message` — на русском, без путей, ключей и трейсов; его можно показывать пользователю.

## Замеры (декабрь 2026, локальный вход)

| Запрос | Время |
|---|---|
| R = 20 км, динамика 2020–2023 | ~11 с |
| R = 50 км, динамика 2001–2025 | ~16 с |

Время — до получения JSON; картинки GEE формирует при скачивании по ссылке, 4–9 с каждая.
