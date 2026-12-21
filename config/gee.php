<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Google Earth Engine
    |--------------------------------------------------------------------------
    |
    | Параметры запуска Python-скрипта расчёта VHI. Все пути — только через .env,
    | чтобы код одинаково работал на Windows (разработка) и Linux (сервер).
    |
    | Если сервисный аккаунт и ключ не заданы, скрипт использует учётные данные
    | из `earthengine authenticate` (удобно для локальной отладки).
    |
    */

    'project' => env('GEE_PROJECT'),

    'service_account' => env('GEE_SERVICE_ACCOUNT'),

    // Абсолютный путь к JSON-ключу сервисного аккаунта: вне public/ и вне git.
    'key_file' => env('GEE_KEY_FILE'),

    // Путь к python внутри gee/.venv
    // (Windows: gee\.venv\Scripts\python.exe, Linux: gee/.venv/bin/python).
    'python' => env('GEE_PYTHON_BIN', 'python3'),

    'script' => env('GEE_SCRIPT_PATH', base_path('gee/vhi_buffer.py')),

    // Максимальное время работы скрипта, секунды.
    'timeout' => (int) env('GEE_SCRIPT_TIMEOUT', 300),

    // Период многолетней нормы, зашитый в скрипт. Участвует в поиске готового
    // результата: при смене нормы старые анализы не переиспользуются.
    'baseline' => env('GEE_BASELINE', '2001-2025'),

];
