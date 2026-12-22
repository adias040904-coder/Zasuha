# Drought Monitor — индекс засухи VHI по координатам

Внутренний веб-сервис: пользователь входит по логину/паролю, вводит точку, полуширину области R и период;
сервис через Google Earth Engine считает индекс засухи VHI в альбомном прямоугольнике 2R × 1.33R вокруг точки и показывает
слой классов засухи поверх интерактивной карты (Leaflet; старые круглые анализы — картинкой), средний VHI, доли площади по классам,
индексы VCI, TCI, SPI-3, SEI, SMCI и сводный CDI (Vine-Copula) и динамику по годам. Слои на карте — VHI, VCI, TCI.
Полное ТЗ: `docs/BRIEF_drought_VHI.md` (актуальная версия с согласованными решениями).
Запуск, переменные окружения и деплой: `README.md`.

## Стек

- Laravel 13 + стартовый шаблон React: Inertia 3, React 19, TypeScript, Tailwind, Fortify (вход)
- PostgreSQL (основная БД `drought_monitor`, тестовая `drought_monitor_test`)
- Очередь Laravel, драйвер `database`
- Python 3.10+ и `earthengine-api`: скрипт `gee/vhi_buffer.py` (индексы увлажнения и CDI — `gee/drought_indices.py`), окружение `gee/.venv`
- Laravel вызывает скрипт через `Illuminate\Support\Facades\Process` (аргументы массивом), скрипт печатает JSON в stdout
- Тесты: Pest (PHP), Vitest (фронтенд)
- Спецификации: OpenSpec (`openspec/`, скилы `/openspec-propose`, `/openspec-apply-change`, `/openspec-archive-change`)
- Разработка на Windows, сервер в будущем — Rocky/AlmaLinux + Apache: никаких Windows-путей в коде, всё через `.env`

## Команды

```powershell
composer dev                      # сервер, очередь, логи и Vite одной командой
php artisan serve                 # только веб-сервер
php artisan queue:work --timeout=330   # воркер очереди
php artisan test                  # тесты (Pest)
npm run test                      # тесты фронтенда (Vitest)
npx vp lint                       # линтер фронтенда
vendor\bin\phpstan analyse --memory-limit=1G   # статический анализ PHP
gee\.venv\Scripts\python -m pytest gee   # тесты Python-скрипта (без GEE)
vendor\bin\pint                   # стиль PHP
npm run types:check               # проверка типов TS
php artisan migrate:fresh --seed  # пересоздать БД с тестовым пользователем
# Файла .env.testing нет: `--env=testing` у artisan берёт ОСНОВНУЮ базу из .env. Тестовую базу указывать явно:
# $env:DB_DATABASE="drought_monitor_test"; php artisan migrate:fresh --force
php artisan user:create <email> --name="Имя"   # создать пользователя (регистрации нет)
gee\.venv\Scripts\python gee\vhi_buffer.py --lat 54.87 --lon 69.15 --radius 10 --year 2025 --month 7 --series-from 2015 --project <GEE_PROJECT>
```

## Правила

- Работаем по этапам из ТЗ (раздел 11); после каждого этапа — отчёт и ожидание подтверждения.
- Новые функции — через OpenSpec (propose → подтверждение → apply → archive) и TDD (тест до кода).
- Тесты не ходят в GEE: `Process::fake()` и `Http::fake()`.
- **Формулы VHI и классы засухи не менять без согласования.** Если формулу нужно поправить — объяснить почему.
- Сезон зависит от широты: южнее 46° — март–октябрь, иначе май–сентябрь; границы заданы в `vhi_buffer.py` и `StoreAnalysisRequest`, менять вместе.
- Laravel опирается только на JSON-контракт скрипта, зафиксированный в спецификации OpenSpec.
- Ошибки скрипта: JSON `{"error": {"type": "validation|gee|network", "message": "..."}}`, коды выхода 2/3/4; повтор задачи только при `network`.
- Ключ сервисного аккаунта GEE — вне `public/` и вне git (`storage/app/private/gee/`), путь только через `.env`.
- В `Process` — только провалидированные числа, массив аргументов, без строки для shell.
- PNG карт — на закрытом диске, отдаются только авторизованным пользователям через `AnalysisController::image` и `::layer`; `serve` у диска `local` выключен.
- Тексты интерфейса и сообщения сервера — на русском (`lang/ru`).
- Пользователю в ошибках — без путей, ключей и трейсов; полный stderr — в лог.
- Пароли и ключи не генерировать за пользователя (кроме тестового пользователя для локальной разработки).
