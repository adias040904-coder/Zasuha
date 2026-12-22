<?php

use App\Models\Analysis;
use App\Services\Vhi\VhiErrorType;
use App\Services\Vhi\VhiResult;
use App\Services\Vhi\VhiScriptException;
use App\Services\Vhi\VhiScriptRunner;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimedOut;
use Symfony\Component\Process\Process as SymfonyProcess;

function successJson(array $overrides = []): string
{
    return json_encode(array_replace([
        'point' => ['lat' => 54.87, 'lon' => 69.15, 'radius_km' => 10],
        'period' => ['year' => 2025, 'month' => 7],
        'baseline' => '2001-2025',
        'area' => 'rectangle',
        'map_bounds' => ['south' => 54.809709, 'west' => 68.99389, 'north' => 54.930291, 'east' => 69.30611],
        'layer_png_url' => 'https://earthengine.googleapis.com/v1/thumbnails/layer:getPixels',
        'map_png_url' => 'https://earthengine.googleapis.com/v1/thumbnails/abc:getPixels',
        'vci_layer_png_url' => 'https://earthengine.googleapis.com/v1/thumbnails/vci:getPixels',
        'tci_layer_png_url' => 'https://earthengine.googleapis.com/v1/thumbnails/tci:getPixels',
        'indices' => ['vci' => 30.1, 'tci' => 24.7, 'spi3' => -1.2, 'sei' => -0.85, 'smci' => 12.0, 'cdi' => -1.4],
        'index_series' => [
            ['year' => 2024, 'vci' => 50.0, 'tci' => 32.0, 'spi3' => 0.1, 'sei' => null, 'smci' => 40.0, 'cdi' => null],
            ['year' => 2025, ...['vci' => 30.1, 'tci' => 24.7, 'spi3' => -1.2, 'sei' => -0.85, 'smci' => 12.0, 'cdi' => -1.4]],
        ],
        'stats' => [
            'vhi_mean' => 27.4,
            'class_share_pct' => [
                'экстремальная засуха' => 5.0, 'сильная засуха' => 15.0, 'умеренная засуха' => 40.0,
                'слабая засуха' => 25.0, 'засухи нет' => 15.0,
            ],
        ],
        'legend' => [
            ['class' => 1, 'vhi' => '< 10', 'label' => 'экстремальная засуха', 'color' => '#8b0000'],
        ],
        'series' => [['year' => 2024, 'vhi' => 41.0], ['year' => 2025, 'vhi' => 27.4]],
    ], $overrides), JSON_UNESCAPED_UNICODE);
}

function errorJson(string $type, string $message): string
{
    return json_encode(['error' => ['type' => $type, 'message' => $message]], JSON_UNESCAPED_UNICODE);
}

beforeEach(function () {
    config([
        'gee.python' => '/opt/venv/bin/python',
        'gee.script' => '/app/gee/vhi_buffer.py',
        'gee.project' => 'my-project',
        'gee.service_account' => null,
        'gee.key_file' => null,
        'gee.timeout' => 300,
    ]);

    $this->analysis = Analysis::factory()->make([
        'lat' => 54.87, 'lon' => 69.15, 'radius_km' => 10, 'year' => 2025, 'month' => 7, 'series_from' => 2015,
    ]);
});

it('вызывает скрипт массивом аргументов с параметрами анализа', function () {
    Process::fake(['*' => Process::result(output: successJson())]);

    app(VhiScriptRunner::class)->run($this->analysis);

    Process::assertRan(function (PendingProcess $process) {
        return $process->command === [
            '/opt/venv/bin/python', '/app/gee/vhi_buffer.py',
            '--lat', '54.87', '--lon', '69.15', '--radius', '10',
            '--year', '2025', '--month', '7',
            '--project', 'my-project',
            '--series-from', '2015',
        ] && $process->timeout === 300;
    });
});

it('не передаёт год динамики, если он не задан', function () {
    Process::fake(['*' => Process::result(output: successJson(['series' => null]))]);
    $this->analysis->series_from = null;

    app(VhiScriptRunner::class)->run($this->analysis);

    Process::assertRan(fn (PendingProcess $p) => ! in_array('--series-from', $p->command, true));
});

it('передаёт сервисный аккаунт и ключ, если они настроены', function () {
    config(['gee.service_account' => 'sa@my-project.iam.gserviceaccount.com', 'gee.key_file' => '/secure/key.json']);
    Process::fake(['*' => Process::result(output: successJson())]);

    app(VhiScriptRunner::class)->run($this->analysis);

    Process::assertRan(fn (PendingProcess $p) => array_slice($p->command, 12, 6) === [
        '--project', 'my-project',
        '--service-account', 'sa@my-project.iam.gserviceaccount.com', '--key-file', '/secure/key.json',
    ]);
});

it('разбирает успешный результат', function () {
    Process::fake(['*' => Process::result(output: successJson())]);

    $result = app(VhiScriptRunner::class)->run($this->analysis);

    expect($result)->toBeInstanceOf(VhiResult::class)
        ->and($result->mapPngUrl)->toStartWith('https://')
        ->and($result->layerPngUrl)->toBe('https://earthengine.googleapis.com/v1/thumbnails/layer:getPixels')
        ->and($result->bounds)->toBe(['south' => 54.809709, 'west' => 68.99389, 'north' => 54.930291, 'east' => 69.30611])
        ->and($result->vciLayerPngUrl)->toEndWith('vci:getPixels')
        ->and($result->tciLayerPngUrl)->toEndWith('tci:getPixels')
        ->and($result->indices)->toBe(['vci' => 30.1, 'tci' => 24.7, 'spi3' => -1.2, 'sei' => -0.85, 'smci' => 12.0, 'cdi' => -1.4])
        ->and($result->indexSeries)->toHaveCount(2)
        ->and($result->indexSeries[0]['sei'])->toBeNull()
        ->and($result->vhiMean)->toBe(27.4)
        ->and($result->classShare)->toHaveCount(5)
        ->and($result->series)->toHaveCount(2)
        ->and($result->legend)->toHaveCount(1)
        ->and($result->baseline)->toBe('2001-2025');
});

it('переводит ошибку скрипта в типизированное исключение', function (string $type, int $exitCode, VhiErrorType $expected) {
    Process::fake(['*' => Process::result(
        output: errorJson($type, 'Сообщение скрипта'),
        errorOutput: "Traceback ...\n  File \"C:\\secret\\path.py\"",
        exitCode: $exitCode,
    )]);

    try {
        app(VhiScriptRunner::class)->run($this->analysis);
        $this->fail('Ожидалось исключение');
    } catch (VhiScriptException $e) {
        expect($e->type)->toBe($expected)
            ->and($e->userMessage)->toBe('Сообщение скрипта')
            ->and($e->userMessage)->not->toContain('secret')
            ->and($e->details)->toContain('Traceback');
    }
})->with([
    'validation' => ['validation', 2, VhiErrorType::Validation],
    'gee' => ['gee', 3, VhiErrorType::Gee],
    'network' => ['network', 4, VhiErrorType::Network],
]);

it('считает только сетевые ошибки пригодными для повтора', function () {
    expect(VhiErrorType::Network->isRetryable())->toBeTrue()
        ->and(VhiErrorType::Validation->isRetryable())->toBeFalse()
        ->and(VhiErrorType::Gee->isRetryable())->toBeFalse()
        ->and(VhiErrorType::Timeout->isRetryable())->toBeFalse()
        ->and(VhiErrorType::InvalidOutput->isRetryable())->toBeFalse();
});

it('сообщает о превышении времени', function () {
    Process::fake(function () {
        $symfony = new SymfonyProcess(['python']);

        throw new ProcessTimedOutException(
            new SymfonyTimedOut($symfony, SymfonyTimedOut::TYPE_GENERAL),
            new FakeProcessResult(command: 'python'),
        );
    });

    expect(fn () => app(VhiScriptRunner::class)->run($this->analysis))
        ->toThrow(function (VhiScriptException $e) {
            expect($e->type)->toBe(VhiErrorType::Timeout)
                ->and($e->userMessage)->toContain('слишком много времени');
        });
});

it('не принимает вывод, который не является JSON', function () {
    Process::fake(['*' => Process::result(output: 'Segmentation fault', exitCode: 139)]);

    expect(fn () => app(VhiScriptRunner::class)->run($this->analysis))
        ->toThrow(function (VhiScriptException $e) {
            expect($e->type)->toBe(VhiErrorType::InvalidOutput)
                ->and($e->userMessage)->not->toContain('Segmentation')
                ->and($e->details)->toContain('Segmentation');
        });
});

it('не принимает JSON без обязательных полей', function () {
    Process::fake(['*' => Process::result(output: json_encode(['stats' => []]))]);

    expect(fn () => app(VhiScriptRunner::class)->run($this->analysis))
        ->toThrow(fn (VhiScriptException $e) => expect($e->type)->toBe(VhiErrorType::InvalidOutput));
});

it('не принимает ссылку на карту не по HTTPS', function () {
    Process::fake(['*' => Process::result(output: successJson(['map_png_url' => 'file:///etc/passwd']))]);

    expect(fn () => app(VhiScriptRunner::class)->run($this->analysis))
        ->toThrow(fn (VhiScriptException $e) => expect($e->type)->toBe(VhiErrorType::InvalidOutput));
});

it('не запускает скрипт без настроенного проекта GEE', function () {
    config(['gee.project' => null]);
    Process::fake();

    expect(fn () => app(VhiScriptRunner::class)->run($this->analysis))
        ->toThrow(fn (VhiScriptException $e) => expect($e->type)->toBe(VhiErrorType::Gee));

    Process::assertNothingRan();
});

it('не принимает результат без границ области или с перепутанными границами', function (array $overrides) {
    Process::fake(['*' => Process::result(output: successJson($overrides))]);

    expect(fn () => app(VhiScriptRunner::class)->run($this->analysis))
        ->toThrow(function (VhiScriptException $e) {
            expect($e->type)->toBe(VhiErrorType::InvalidOutput);
        });
})->with([
    'нет границ' => [['map_bounds' => null]],
    'не число' => [['map_bounds' => ['south' => 'x', 'west' => 68.9, 'north' => 54.9, 'east' => 69.3]]],
    'юг севернее севера' => [['map_bounds' => ['south' => 55.0, 'west' => 68.9, 'north' => 54.9, 'east' => 69.3]]],
    'запад восточнее востока' => [['map_bounds' => ['south' => 54.8, 'west' => 69.4, 'north' => 54.9, 'east' => 69.3]]],
    'нет слоя' => [['layer_png_url' => null]],
    'нет слоя VCI' => [['vci_layer_png_url' => null]],
    'слой TCI не по HTTPS' => [['tci_layer_png_url' => 'file:///x.png']],
    'нет индексов' => [['indices' => null]],
    'индекс не число' => [['indices' => ['vci' => 'x', 'tci' => 1, 'spi3' => 1, 'sei' => 1, 'smci' => 1, 'cdi' => 1]]],
    'не все индексы' => [['indices' => ['vci' => 1]]],
    'в ряду индексов нет года' => [['index_series' => [['vci' => 30.1, 'tci' => 24.7, 'spi3' => -1.2, 'sei' => -0.85, 'smci' => 12.0, 'cdi' => -1.4]]]],
    'слой не по HTTPS' => [['layer_png_url' => 'http://example.com/layer.png']],
]);
