<?php

namespace App\Jobs;

use App\Enums\AnalysisStatus;
use App\Models\Analysis;
use App\Services\Vhi\VhiErrorType;
use App\Services\Vhi\VhiResult;
use App\Services\Vhi\VhiScriptException;
use App\Services\Vhi\VhiScriptRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Фоновый расчёт VHI: запуск скрипта, скачивание PNG, сохранение результата.
 *
 * Повтор (одна попытка через 30 с) — только при сетевой ошибке.
 */
class RunVhiAnalysis implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /** Больше таймаута скрипта (300 с) с запасом на скачивание PNG; меньше retry_after очереди (400 с). */
    public int $timeout = 330;

    public int $backoff = 30;

    public bool $failOnTimeout = true;

    public bool $deleteWhenMissingModels = true;

    private const GENERIC_ERROR = 'Не удалось выполнить расчёт. Попробуйте позже.';

    public function __construct(public Analysis $analysis) {}

    public function handle(VhiScriptRunner $runner): void
    {
        $analysis = $this->analysis->fresh();

        if ($analysis === null || $analysis->status->isFinal()) {
            return;
        }

        $analysis->update([
            'status' => AnalysisStatus::Running,
            'started_at' => now(),
            'error_message' => null,
        ]);

        try {
            $result = $runner->run($analysis);
            $paths = $this->storeImages($analysis, $result);
            $this->markDone($analysis, $result, $paths);
        } catch (VhiScriptException $e) {
            $this->logError($analysis, $e->type->value, $e->userMessage, $e->details);

            if ($e->type->isRetryable() && $this->attempts() < $this->tries) {
                $analysis->update(['status' => AnalysisStatus::Pending]);
                $this->release($this->backoff);

                return;
            }

            $this->markFailed($analysis, $e->userMessage);
        } catch (Throwable $e) {
            $this->logError($analysis, 'unexpected', $e->getMessage(), (string) $e);
            $this->markFailed($analysis, self::GENERIC_ERROR);
        }
    }

    /**
     * Вызывается очередью при аварийном завершении (таймаут воркера и т. п.).
     */
    public function failed(?Throwable $exception): void
    {
        $analysis = $this->analysis->fresh();

        if ($analysis === null || $analysis->status->isFinal()) {
            return;
        }

        $this->logError($analysis, 'job_failed', $exception?->getMessage() ?? '', (string) $exception);
        $this->markFailed($analysis, self::GENERIC_ERROR);
    }

    /**
     * Ссылки GEE временные, поэтому картинки скачиваются сразу, все одновременно, и сохраняются, только если скачались все:
     * при повторе или ошибке не остаётся лишних файлов.
     *
     * @return array<string, string> колонка анализа → путь к файлу
     */
    private function storeImages(Analysis $analysis, VhiResult $result): array
    {
        $images = [
            'image_path' => [$result->mapPngUrl, "analyses/{$analysis->id}.png"],
            'layer_path' => [$result->layerPngUrl, "analyses/{$analysis->id}-layer.png"],
            'vci_layer_path' => [$result->vciLayerPngUrl, "analyses/{$analysis->id}-vci.png"],
            'tci_layer_path' => [$result->tciLayerPngUrl, "analyses/{$analysis->id}-tci.png"],
        ];

        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn (string $column) => $pool->as($column)->timeout(60)->get($images[$column][0]),
            array_keys($images),
        ));

        $bodies = array_map(fn (mixed $response) => $this->pngBody($response), $responses);

        foreach ($images as $column => [, $path]) {
            Storage::disk('local')->put($path, $bodies[$column]);
        }

        return array_map(fn (array $image) => $image[1], $images);
    }

    private function pngBody(mixed $response): string
    {
        if (! $response instanceof Response) {
            throw new VhiScriptException(
                VhiErrorType::Network,
                'Не удалось скачать карту с сервера Google Earth Engine.',
                $response instanceof Throwable ? $response->getMessage() : 'No response',
            );
        }

        if (! $response->successful()) {
            throw new VhiScriptException(
                VhiErrorType::Network,
                'Не удалось скачать карту с сервера Google Earth Engine.',
                "HTTP {$response->status()}: ".mb_substr($response->body(), 0, 1000),
            );
        }

        if (! str_starts_with($response->body(), "\x89PNG\r\n\x1a\n")) {
            throw new VhiScriptException(
                VhiErrorType::InvalidOutput,
                'Сервер вернул некорректную карту. Попробуйте позже.',
                'Downloaded file is not a PNG: '.mb_substr($response->body(), 0, 200),
            );
        }

        return $response->body();
    }

    /**
     * @param  array<string, string>  $paths
     */
    private function markDone(Analysis $analysis, VhiResult $result, array $paths): void
    {
        $analysis->update([
            'status' => AnalysisStatus::Done,
            'finished_at' => now(),
            'vhi_mean' => $result->vhiMean,
            'class_share' => $result->classShare,
            'series' => $result->series,
            'legend' => $result->legend,
            'baseline' => $result->baseline,
            'bounds' => $result->bounds,
            'indices' => $result->indices,
            'index_series' => $result->indexSeries,
            ...$paths,
            'error_message' => null,
        ]);
    }

    private function markFailed(Analysis $analysis, string $message): void
    {
        $analysis->update([
            'status' => AnalysisStatus::Failed,
            'finished_at' => now(),
            'error_message' => $message,
        ]);
    }

    private function logError(Analysis $analysis, string $type, string $message, string $details): void
    {
        Log::error("VHI analysis #{$analysis->id} failed: {$message}", [
            'analysis_id' => $analysis->id,
            'type' => $type,
            'attempt' => $this->attempts(),
            'details' => $details,
        ]);
    }
}
