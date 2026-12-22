<?php

use App\Enums\AnalysisStatus;
use App\Jobs\RunVhiAnalysis;
use App\Models\Analysis;
use App\Services\Vhi\VhiScriptRunner;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

const PNG_URL = 'https://earthengine.googleapis.com/v1/thumbnails/abc:getPixels';
const LAYER_URL = 'https://earthengine.googleapis.com/v1/thumbnails/layer:getPixels';
const LAYER_BYTES = "\x89PNG\r\n\x1a\nfake-layer-data";
const VCI_URL = 'https://earthengine.googleapis.com/v1/thumbnails/vci:getPixels';
const TCI_URL = 'https://earthengine.googleapis.com/v1/thumbnails/tci:getPixels';
const PNG_BYTES = "\x89PNG\r\n\x1a\nfake-image-data";

function scriptSuccess(): string
{
    return json_encode([
        'point' => ['lat' => 54.87, 'lon' => 69.15, 'radius_km' => 10],
        'period' => ['year' => 2025, 'month' => 7],
        'baseline' => '2001-2025',
        'area' => 'rectangle',
        'map_bounds' => ['south' => 54.809709, 'west' => 68.99389, 'north' => 54.930291, 'east' => 69.30611],
        'layer_png_url' => LAYER_URL,
        'map_png_url' => PNG_URL,
        'vci_layer_png_url' => VCI_URL,
        'tci_layer_png_url' => TCI_URL,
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
        'legend' => [['class' => 1, 'vhi' => '< 10', 'label' => 'экстремальная засуха', 'color' => '#8b0000']],
        'series' => [['year' => 2024, 'vhi' => 41.0], ['year' => 2025, 'vhi' => 27.4]],
    ], JSON_UNESCAPED_UNICODE);
}

function scriptError(string $type, string $message, int $code): array
{
    return [
        'output' => json_encode(['error' => ['type' => $type, 'message' => $message]], JSON_UNESCAPED_UNICODE),
        'errorOutput' => "Traceback (most recent call last):\n  File \"D:\\keys\\gee.json\"",
        'exitCode' => $code,
    ];
}

function runJob(Analysis $analysis, int $attempt = 1): RunVhiAnalysis
{
    $job = (new RunVhiAnalysis($analysis))->withFakeQueueInteractions();
    $job->job->attempts = $attempt;
    $job->handle(app(VhiScriptRunner::class));

    return $job;
}

beforeEach(function () {
    Storage::fake('local');
    config(['gee.project' => 'my-project', 'gee.python' => 'python', 'gee.script' => 'vhi_buffer.py']);
    $this->analysis = Analysis::factory()->create(['series_from' => 2024]);
});

it('имеет таймаут больше времени скрипта и меньше retry_after очереди', function () {
    $job = new RunVhiAnalysis($this->analysis);

    expect($job->timeout)->toBeGreaterThan(config('gee.timeout'))
        ->and(config('queue.connections.database.retry_after'))->toBeGreaterThan($job->timeout)
        ->and($job->tries)->toBe(2);
});

it('сохраняет успешный результат и PNG', function () {
    Process::fake(['*' => Process::result(output: scriptSuccess())]);
    Http::fake([LAYER_URL => Http::response(LAYER_BYTES), VCI_URL => Http::response(LAYER_BYTES), TCI_URL => Http::response(LAYER_BYTES), PNG_URL => Http::response(PNG_BYTES, 200, ['Content-Type' => 'image/png'])]);

    $job = runJob($this->analysis);

    $analysis = $this->analysis->fresh();
    expect($analysis->status)->toBe(AnalysisStatus::Done)
        ->and($analysis->vhi_mean)->toBe(27.4)
        ->and($analysis->class_share)->toHaveCount(5)
        ->and($analysis->series)->toHaveCount(2)
        ->and($analysis->legend)->toHaveCount(1)
        ->and($analysis->baseline)->toBe('2001-2025')
        ->and($analysis->image_path)->toBe("analyses/{$analysis->id}.png")
        ->and($analysis->layer_path)->toBe("analyses/{$analysis->id}-layer.png")
        ->and($analysis->vci_layer_path)->toBe("analyses/{$analysis->id}-vci.png")
        ->and($analysis->tci_layer_path)->toBe("analyses/{$analysis->id}-tci.png")
        ->and($analysis->indices)->toEqual(['vci' => 30.1, 'tci' => 24.7, 'spi3' => -1.2, 'sei' => -0.85, 'smci' => 12.0, 'cdi' => -1.4])
        ->and($analysis->index_series)->toHaveCount(2)
        ->and($analysis->bounds)->toEqual(['south' => 54.809709, 'west' => 68.99389, 'north' => 54.930291, 'east' => 69.30611])
        ->and($analysis->started_at)->not->toBeNull()
        ->and($analysis->finished_at)->not->toBeNull()
        ->and($analysis->error_message)->toBeNull();

    Storage::disk('local')->assertExists($analysis->image_path);
    expect(Storage::disk('local')->get($analysis->image_path))->toBe(PNG_BYTES)
        ->and(Storage::disk('local')->get($analysis->layer_path))->toBe(LAYER_BYTES);
    $job->assertNotFailed();
    $job->assertNotReleased();
});

it('при ошибке валидации сразу завершает анализ без повтора', function () {
    Process::fake(['*' => Process::result(...scriptError('validation', 'Нет спутниковых данных за выбранный месяц', 2))]);
    Http::fake();

    $job = runJob($this->analysis);

    $analysis = $this->analysis->fresh();
    expect($analysis->status)->toBe(AnalysisStatus::Failed)
        ->and($analysis->error_message)->toBe('Нет спутниковых данных за выбранный месяц')
        ->and($analysis->finished_at)->not->toBeNull();
    $job->assertNotReleased();
    Http::assertNothingSent();
});

it('при ошибке GEE не повторяет расчёт', function () {
    Process::fake(['*' => Process::result(...scriptError('gee', 'Нет доступа к Google Earth Engine', 3))]);

    $job = runJob($this->analysis);

    expect($this->analysis->fresh()->status)->toBe(AnalysisStatus::Failed);
    $job->assertNotReleased();
});

it('при сетевой ошибке на первой попытке откладывает задачу для повтора', function () {
    Process::fake(['*' => Process::result(...scriptError('network', 'Сервис GEE недоступен', 4))]);

    $job = runJob($this->analysis, attempt: 1);

    $job->assertReleased(delay: 30);
    expect($this->analysis->fresh()->status)->toBe(AnalysisStatus::Pending)
        ->and($this->analysis->fresh()->error_message)->toBeNull();
});

it('при сетевой ошибке на второй попытке завершает анализ с ошибкой', function () {
    Process::fake(['*' => Process::result(...scriptError('network', 'Сервис GEE недоступен', 4))]);

    $job = runJob($this->analysis, attempt: 2);

    $job->assertNotReleased();
    expect($this->analysis->fresh()->status)->toBe(AnalysisStatus::Failed)
        ->and($this->analysis->fresh()->error_message)->toBe('Сервис GEE недоступен');
});

it('после сетевого сбоя успешная вторая попытка даёт готовый результат', function () {
    Process::fake(['*' => Process::sequence()
        ->push(Process::result(...scriptError('network', 'Сервис GEE недоступен', 4)))
        ->push(Process::result(output: scriptSuccess())),
    ]);
    Http::fake([LAYER_URL => Http::response(LAYER_BYTES), VCI_URL => Http::response(LAYER_BYTES), TCI_URL => Http::response(LAYER_BYTES), PNG_URL => Http::response(PNG_BYTES)]);

    runJob($this->analysis, attempt: 1)->assertReleased();
    runJob($this->analysis->fresh(), attempt: 2)->assertNotReleased();

    expect($this->analysis->fresh()->status)->toBe(AnalysisStatus::Done);
});

it('считает несостоявшуюся загрузку PNG сетевой ошибкой', function () {
    Process::fake(['*' => Process::result(output: scriptSuccess())]);
    Http::fake([LAYER_URL => Http::response(LAYER_BYTES), VCI_URL => Http::response(LAYER_BYTES), TCI_URL => Http::response(LAYER_BYTES), PNG_URL => fn () => throw new ConnectionException('timeout')]);

    runJob($this->analysis, attempt: 1)->assertReleased();
    expect($this->analysis->fresh()->status)->toBe(AnalysisStatus::Pending);
});

it('считает ответ сервера с ошибкой при загрузке PNG сетевой ошибкой', function () {
    Process::fake(['*' => Process::result(output: scriptSuccess())]);
    Http::fake([LAYER_URL => Http::response(LAYER_BYTES), VCI_URL => Http::response(LAYER_BYTES), TCI_URL => Http::response(LAYER_BYTES), PNG_URL => Http::response('Service Unavailable', 503)]);

    runJob($this->analysis, attempt: 2);

    expect($this->analysis->fresh()->status)->toBe(AnalysisStatus::Failed);
    Storage::disk('local')->assertMissing("analyses/{$this->analysis->id}.png");
});

it('отклоняет загруженный файл, который не является PNG', function () {
    Process::fake(['*' => Process::result(output: scriptSuccess())]);
    Http::fake([LAYER_URL => Http::response(LAYER_BYTES), VCI_URL => Http::response(LAYER_BYTES), TCI_URL => Http::response(LAYER_BYTES), PNG_URL => Http::response('<html>error</html>', 200)]);

    $job = runJob($this->analysis);

    $job->assertNotReleased();
    expect($this->analysis->fresh()->status)->toBe(AnalysisStatus::Failed);
});

it('показывает пользователю понятное сообщение, а подробности пишет в журнал', function () {
    Log::spy();
    Process::fake(['*' => Process::result(output: 'garbage', errorOutput: 'Traceback in D:\\secret\\key.json', exitCode: 1)]);

    runJob($this->analysis);

    $message = $this->analysis->fresh()->error_message;
    expect($message)->not->toContain('secret')
        ->and($message)->not->toContain('Traceback')
        ->and($message)->not->toBeEmpty();

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $msg, array $context) => str_contains($context['details'] ?? '', 'Traceback')
            && ($context['analysis_id'] ?? null) === $this->analysis->id)
        ->once();
});

it('не пересчитывает уже завершённый анализ', function () {
    Process::fake();
    $done = Analysis::factory()->done()->create();

    runJob($done);

    Process::assertNothingRan();
    expect($done->fresh()->status)->toBe(AnalysisStatus::Done);
});

it('помечает анализ как ошибочный, если задача упала аварийно', function () {
    $job = new RunVhiAnalysis($this->analysis);

    $job->failed(new RuntimeException('Worker killed: D:\\path'));

    $analysis = $this->analysis->fresh();
    expect($analysis->status)->toBe(AnalysisStatus::Failed)
        ->and($analysis->error_message)->not->toContain('D:\\path');
});

it('не оставляет скачанный слой, если вторая картинка не скачалась', function () {
    Process::fake(['*' => Process::result(output: scriptSuccess())]);
    Http::fake([LAYER_URL => Http::response(LAYER_BYTES), VCI_URL => Http::response(LAYER_BYTES), TCI_URL => Http::response(LAYER_BYTES), PNG_URL => Http::response('Service Unavailable', 503)]);

    $job = runJob($this->analysis);

    expect($this->analysis->fresh()->status)->toBe(AnalysisStatus::Pending);
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
    $job->assertReleased();
});

it('не оставляет картинок, если не скачался один из слоёв', function () {
    Process::fake(['*' => Process::result(output: scriptSuccess())]);
    Http::fake([
        LAYER_URL => Http::response(LAYER_BYTES), VCI_URL => Http::response(LAYER_BYTES),
        TCI_URL => fn () => throw new ConnectionException('timeout'), PNG_URL => Http::response(PNG_BYTES),
    ]);

    $job = runJob($this->analysis);

    expect($this->analysis->fresh()->status)->toBe(AnalysisStatus::Pending)
        ->and(Storage::disk('local')->allFiles())->toBeEmpty();
    $job->assertReleased();
});
