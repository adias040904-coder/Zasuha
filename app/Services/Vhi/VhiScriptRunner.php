<?php

namespace App\Services\Vhi;

use App\Models\Analysis;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;

/**
 * Запускает gee/vhi_buffer.py и переводит его вывод в VhiResult или VhiScriptException.
 *
 * Аргументы передаются массивом (без командной оболочки) и состоят только из чисел
 * модели и значений конфигурации.
 */
class VhiScriptRunner
{
    public function run(Analysis $analysis): VhiResult
    {
        $project = config('gee.project');

        if (blank($project)) {
            throw new VhiScriptException(
                VhiErrorType::Gee,
                'Сервис Google Earth Engine не настроен. Обратитесь к администратору.',
                'GEE_PROJECT is not configured',
            );
        }

        try {
            $result = Process::timeout((int) config('gee.timeout'))->run($this->command($analysis, (string) $project));
        } catch (ProcessTimedOutException $e) {
            throw new VhiScriptException(
                VhiErrorType::Timeout,
                'Расчёт занял слишком много времени, попробуйте меньший радиус или повторите позже.',
                $e->getMessage(),
            );
        }

        return $this->parse($result);
    }

    /**
     * @return list<string>
     */
    private function command(Analysis $analysis, string $project): array
    {
        $command = [
            (string) config('gee.python'),
            (string) config('gee.script'),
            '--lat', $this->number($analysis->lat),
            '--lon', $this->number($analysis->lon),
            '--radius', $this->number($analysis->radius_km),
            '--year', (string) (int) $analysis->year,
            '--month', (string) (int) $analysis->month,
            '--project', $project,
        ];

        $serviceAccount = config('gee.service_account');
        $keyFile = config('gee.key_file');

        if (filled($serviceAccount) && filled($keyFile)) {
            array_push($command, '--service-account', (string) $serviceAccount, '--key-file', (string) $keyFile);
        }

        if ($analysis->series_from !== null) {
            array_push($command, '--series-from', (string) (int) $analysis->series_from);
        }

        return $command;
    }

    private function number(float $value): string
    {
        // Без экспоненты и лишних нулей: 54.87, 10, 12.5.
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }

    private function parse(ProcessResult $result): VhiResult
    {
        $details = trim("exit code: {$result->exitCode()}\nstdout:\n{$result->output()}\nstderr:\n{$result->errorOutput()}");
        $data = json_decode(trim($result->output()), true);

        if (! is_array($data)) {
            throw $this->invalidOutput($details);
        }

        if (isset($data['error'])) {
            $type = VhiErrorType::tryFrom((string) ($data['error']['type'] ?? ''));
            $message = trim((string) ($data['error']['message'] ?? ''));

            if (! in_array($type, [VhiErrorType::Validation, VhiErrorType::Gee, VhiErrorType::Network], true) || $message === '') {
                throw $this->invalidOutput($details);
            }

            throw new VhiScriptException($type, $message, $details);
        }

        if (! $result->successful() || ! $this->isValidSuccess($data)) {
            throw $this->invalidOutput($details);
        }

        $mean = $data['stats']['vhi_mean'];

        return new VhiResult(
            mapPngUrl: $data['map_png_url'],
            layerPngUrl: $data['layer_png_url'],
            bounds: [
                'south' => (float) $data['map_bounds']['south'],
                'west' => (float) $data['map_bounds']['west'],
                'north' => (float) $data['map_bounds']['north'],
                'east' => (float) $data['map_bounds']['east'],
            ],
            vhiMean: $mean === null ? null : (float) $mean,
            classShare: array_map('floatval', $data['stats']['class_share_pct']),
            legend: array_values($data['legend']),
            series: isset($data['series']) && is_array($data['series'])
                ? array_values(array_map(fn (array $row) => [
                    'year' => (int) $row['year'],
                    'vhi' => $row['vhi'] === null ? null : (float) $row['vhi'],
                ], $data['series']))
                : null,
            baseline: (string) $data['baseline'],
        );
    }

    /**
     * @param  array<mixed>  $data
     */
    private function isValidSuccess(array $data): bool
    {
        return $this->isHttpsUrl($data['map_png_url'] ?? null)
            && $this->isHttpsUrl($data['layer_png_url'] ?? null)
            && $this->isValidBounds($data['map_bounds'] ?? null)
            && is_string($data['baseline'] ?? null)
            && is_array($data['stats'] ?? null)
            && array_key_exists('vhi_mean', $data['stats'])
            && (is_numeric($data['stats']['vhi_mean']) || $data['stats']['vhi_mean'] === null)
            && is_array($data['stats']['class_share_pct'] ?? null)
            && is_array($data['legend'] ?? null)
            && (! isset($data['series']) || is_array($data['series']));
    }

    private function isHttpsUrl(mixed $value): bool
    {
        return is_string($value) && str_starts_with($value, 'https://');
    }

    private function isValidBounds(mixed $bounds): bool
    {
        if (! is_array($bounds)) {
            return false;
        }

        foreach (['south', 'west', 'north', 'east'] as $key) {
            if (! is_int($bounds[$key] ?? null) && ! is_float($bounds[$key] ?? null)) {
                return false;
            }
        }

        return $bounds['south'] < $bounds['north'] && $bounds['west'] < $bounds['east'];
    }

    private function invalidOutput(string $details): VhiScriptException
    {
        return new VhiScriptException(
            VhiErrorType::InvalidOutput,
            'Не удалось обработать результат расчёта. Попробуйте позже.',
            $details,
        );
    }
}
