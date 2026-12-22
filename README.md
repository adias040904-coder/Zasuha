# Drought Monitor

Внутренний сервис: индекс засухи VHI в прямоугольной области вокруг точки по данным MODIS через Google Earth Engine.
Пользователь входит по email и паролю, выбирает точку (полями или кликом по карте), полуширину области (область 3:2, ширина 2R) и месяц —
сервис в очереди запускает `gee/vhi_buffer.py` и показывает слой классов засухи на интерактивной карте (рельеф, спутник, схема), средний VHI,
индексы VCI, TCI, SPI-3, SEI, SMCI и сводный CDI, доли площади по классам и динамику по годам.

- ТЗ с согласованными решениями: [docs/BRIEF_drought_VHI.md](docs/BRIEF_drought_VHI.md)
- Метод расчёта и JSON-контракт скрипта: [gee/README.md](gee/README.md)
- Спецификации системы: [openspec/specs/](openspec/specs/); история изменения — `openspec/changes/archive/2026-12-21-add-vhi-analysis/`

## Требования

- PHP 8.3+ с расширениями `pdo_pgsql`, `curl`, `openssl`, `mbstring`; Composer
- Node.js 22+
- PostgreSQL 15+
- Python 3.10+ (скрипт GEE в отдельном окружении `gee/.venv`)
- Google Cloud проект с включённым Earth Engine

## Локальный запуск (Windows)

```powershell
composer install
npm install
copy .env.example .env
php artisan key:generate
```

1. В PostgreSQL создать пользователя `drought_monitor` и базы `drought_monitor` и `drought_monitor_test`; пароль — в `.env` (`DB_PASSWORD`).
2. Окружение Python и вход в Earth Engine:
   ```powershell
   py -3.13 -m venv gee\.venv
   gee\.venv\Scripts\python -m pip install -r gee\requirements.txt
   gee\.venv\Scripts\earthengine authenticate
   ```
   В `.env`: `GEE_PROJECT=<id проекта>`, `GEE_PYTHON_BIN=<полный путь к gee\.venv\Scripts\python.exe>`.
3. Если PHP не может скачать карту (`cURL error 60` в `storage/logs/laravel.log`) — у PHP нет корневых сертификатов:
   скачать `https://curl.se/ca/cacert.pem` и прописать путь к нему в `php.ini` в `curl.cainfo` и `openssl.cafile`.
4. База и пользователь:
   ```powershell
   php artisan migrate
   php artisan user:create you@example.com --name="Имя"
   ```
   Пароль вводится скрыто (не короче 8 символов); `--generate` — сгенерировать и показать один раз.
   Для разработки есть сидер с тестовым пользователем `test@example.com` (пароль печатается при `php artisan db:seed`).
5. Запуск: `composer dev` — веб-сервер, воркер очереди, логи и Vite одной командой. Без воркера очереди анализы остаются «в очереди».

Регистрации нет: пользователей создаёт администратор командой `user:create`.

## Переменные окружения

| Переменная | Назначение |
|---|---|
| `APP_LOCALE=ru`, `APP_TIMEZONE=Asia/Almaty` | язык сообщений и часовой пояс |
| `DB_*` | PostgreSQL |
| `QUEUE_CONNECTION=database`, `DB_QUEUE_RETRY_AFTER=400` | очередь; `retry_after` больше тайм-аута задачи (330 с) |
| `GEE_PROJECT` | Google Cloud проект с Earth Engine (обязательно) |
| `GEE_SERVICE_ACCOUNT`, `GEE_KEY_FILE` | сервисный аккаунт и абсолютный путь к JSON-ключу (на сервере); пусто — личный вход `earthengine authenticate` |
| `GEE_PYTHON_BIN` | интерпретатор из `gee/.venv` |
| `GEE_SCRIPT_TIMEOUT=300` | предел времени скрипта, с |

## Проверки

```powershell
php artisan test                         # Pest, на базе drought_monitor_test
npm run test                             # Vitest
gee\.venv\Scripts\python -m pytest gee   # скрипт GEE без обращения к GEE
vendor\bin\pint --test
vendor\bin\phpstan analyse --memory-limit=1G
npm run types:check
npx vp lint
npm run build
```

Тесты не ходят в GEE и в сеть: скрипт и HTTP подменяются (`Process::fake`, `Http::fake`).

## Сервер (Rocky/AlmaLinux + Apache)

- Корень сайта — `public/`. `.env`, `storage/`, `.git` из веба недоступны.
- `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`, `SESSION_SECURE_COOKIE=true`, `LOG_STACK=daily`.
- `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`, `php artisan migrate --force`, `php artisan config:cache route:cache view:cache`.
- Python: `python3 -m venv gee/.venv && gee/.venv/bin/pip install -r gee/requirements.txt`; `GEE_PYTHON_BIN=/путь/к/проекту/gee/.venv/bin/python`.
- Ключ сервисного аккаунта — в `storage/app/private/gee/` (вне `public/`, вне git), права `600`, владелец — пользователь веб-сервера.
- Воркер очереди — постоянный процесс (systemd или supervisor) с перезапуском:
  `php artisan queue:work --timeout=330 --tries=2`; после деплоя — `php artisan queue:restart`.
- SELinux: веб-серверу и воркеру нужен исходящий доступ к Google (`setsebool -P httpd_can_network_connect 1`),
  а `storage/` и `bootstrap/cache` — контекст `httpd_sys_rw_content_t`.
- HTTPS, заголовки `Strict-Transport-Security`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`; PostgreSQL слушает только localhost.
- Карты засухи хранятся на закрытом диске (`storage/app/private/analyses`) и отдаются только после входа.
