<?php

it('по умолчанию ограничивает скрипт 300 секундами', function () {
    expect(config('gee.timeout'))->toBe(300);
});

it('знает период многолетней нормы', function () {
    expect(config('gee.baseline'))->toBe('2001-2025');
});

it('указывает путь к скрипту внутри проекта по умолчанию', function () {
    expect(config('gee.script'))->toBe(base_path('gee/vhi_buffer.py'));
});

it('не выдаёт задачу повторно, пока идёт расчёт', function () {
    // retry_after очереди database должен превышать таймаут скрипта с запасом
    // на скачивание PNG, иначе второй воркер возьмёт ту же задачу.
    expect(config('queue.connections.database.retry_after'))
        ->toBeGreaterThan(config('gee.timeout') + 60);
});

it('работает в часовом поясе Казахстана', function () {
    expect(config('app.timezone'))->toBe('Asia/Almaty');
});
