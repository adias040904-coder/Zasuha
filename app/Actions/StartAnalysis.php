<?php

namespace App\Actions;

use App\Enums\AnalysisStatus;
use App\Jobs\RunVhiAnalysis;
use App\Models\Analysis;
use App\Models\User;
use App\Services\Vhi\VhiResult;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Запуск нового анализа: переиспользование готового результата, лимит частоты, постановка в очередь.
 */
class StartAnalysis
{
    public const MAX_PER_HOUR = 10;

    /**
     * @param  array{lat: float, lon: float, radius_km: float, year: int, month: int, series_from: int|null, title: string|null}  $params
     * @return array{0: Analysis, 1: bool} анализ и признак «взят готовый результат»
     */
    public function __invoke(User $user, array $params): array
    {
        $baseline = (string) config('gee.baseline');

        $existing = $this->findDone($params, $baseline);

        if ($existing !== null) {
            return [$existing, true];
        }

        $key = "analyses:{$user->id}";

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw ValidationException::withMessages([
                'limit' => 'Лимит: не больше '.self::MAX_PER_HOUR." новых расчётов в час. Повторите через {$minutes} мин.",
            ]);
        }

        RateLimiter::hit($key, 3600);

        $analysis = Analysis::create([
            'user_id' => $user->id,
            'title' => $params['title'] ?? null,
            'lat' => $params['lat'],
            'lon' => $params['lon'],
            'radius_km' => $params['radius_km'],
            'year' => $params['year'],
            'month' => $params['month'],
            'series_from' => $params['series_from'] ?? null,
            'baseline' => $baseline,
            'status' => AnalysisStatus::Pending,
        ]);

        RunVhiAnalysis::dispatch($analysis);

        return [$analysis, false];
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function findDone(array $params, string $baseline): ?Analysis
    {
        $seriesFrom = $params['series_from'] ?? null;

        return Analysis::query()
            // только с полным набором индексов: старые и неполные пересчитываются
            ->tap(function ($query): void {
                foreach (VhiResult::INDEX_KEYS as $key) {
                    $query->whereNotNull("indices->{$key}");
                }
            })
            ->where('status', AnalysisStatus::Done)
            ->whereNotNull('bounds') // старые круглые анализы не переиспользуются
            ->where('lat', $params['lat'])
            ->where('lon', $params['lon'])
            ->where('radius_km', $params['radius_km'])
            ->where('year', $params['year'])
            ->where('month', $params['month'])
            ->when(
                $seriesFrom === null,
                fn ($query) => $query->whereNull('series_from'),
                fn ($query) => $query->where('series_from', $seriesFrom),
            )
            ->where('baseline', $baseline)
            ->latest('id')
            ->first();
    }
}
