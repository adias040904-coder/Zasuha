<?php

namespace App\Http\Controllers;

use App\Actions\StartAnalysis;
use App\Http\Requests\StoreAnalysisRequest;
use App\Models\Analysis;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalysisController extends Controller
{
    public function index(): Response
    {
        $analyses = Analysis::query()
            ->latest()
            ->latest('id')
            ->paginate(25)
            ->through(fn (Analysis $analysis) => $this->summary($analysis));

        return Inertia::render('analyses/index', [
            'analyses' => $analyses,
        ]);
    }

    public function create(Request $request): Response
    {
        $from = $request->integer('from') ? Analysis::find($request->integer('from')) : null;
        [$defaultYear, $defaultMonth] = $this->lastCompletedGrowingMonth();

        return Inertia::render('analyses/create', [
            'defaults' => [
                'lat' => $from?->lat,
                'lon' => $from?->lon,
                'radius_km' => $from->radius_km ?? 10,
                'year' => $from->year ?? $defaultYear,
                'month' => $from->month ?? $defaultMonth,
                'series_from' => $from?->series_from,
                'title' => $from?->title,
            ],
            'limits' => [
                'latMin' => StoreAnalysisRequest::LAT_MIN,
                'latMax' => StoreAnalysisRequest::LAT_MAX,
                'lonMin' => StoreAnalysisRequest::LON_MIN,
                'lonMax' => StoreAnalysisRequest::LON_MAX,
                'radiusMin' => StoreAnalysisRequest::RADIUS_MIN,
                'radiusMax' => StoreAnalysisRequest::RADIUS_MAX,
                'minYear' => StoreAnalysisRequest::YEAR_MIN,
                'maxYear' => now()->year,
                'currentMonth' => now()->month,
                'southLatitude' => StoreAnalysisRequest::SOUTH_LATITUDE,
                'seasonSouth' => StoreAnalysisRequest::SEASON_SOUTH,
                'seasonNorth' => StoreAnalysisRequest::SEASON_NORTH,
            ],
        ]);
    }

    public function store(StoreAnalysisRequest $request, StartAnalysis $startAnalysis): RedirectResponse
    {
        [$analysis, $reused] = $startAnalysis($request->user(), $request->analysisParams());

        if ($reused) {
            Inertia::flash('toast', [
                'type' => 'info',
                'message' => 'Такой анализ уже был посчитан — показываем готовый результат.',
            ]);
        }

        return to_route('analyses.show', $analysis);
    }

    public function show(Analysis $analysis): Response
    {
        return Inertia::render('analyses/show', [
            'analysis' => [
                ...$this->summary($analysis),
                'class_share' => $analysis->class_share,
                'series' => $analysis->series,
                'legend' => $analysis->legend,
                'baseline' => $analysis->baseline,
                'error_message' => $analysis->error_message,
                'started_at' => $analysis->started_at?->toIso8601String(),
                'finished_at' => $analysis->finished_at?->toIso8601String(),
                'bounds' => $analysis->bounds,
                'image_url' => $analysis->image_path ? route('analyses.image', $analysis) : null,
                'layer_url' => $analysis->layer_path ? route('analyses.layer', $analysis) : null,
                'vci_layer_url' => $analysis->vci_layer_path ? route('analyses.layer', [$analysis, 'vci']) : null,
                'tci_layer_url' => $analysis->tci_layer_path ? route('analyses.layer', [$analysis, 'tci']) : null,
                'indices' => $analysis->indices,
                'index_series' => $analysis->index_series,
                'download_url' => $analysis->image_path ? route('analyses.image', [$analysis, 'download' => 1]) : null,
            ],
        ]);
    }

    public function image(Request $request, Analysis $analysis): StreamedResponse
    {
        $disk = Storage::disk('local');

        abort_if($analysis->image_path === null || ! $disk->exists($analysis->image_path), 404);

        $name = sprintf('vhi-%d-%04d-%02d.png', $analysis->id, $analysis->year, $analysis->month);
        $headers = ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400'];

        return $request->boolean('download')
            ? $disk->download($analysis->image_path, $name, $headers)
            : $disk->response($analysis->image_path, $name, $headers);
    }

    /** Слой VHI, VCI или TCI на прозрачном фоне для наложения на карту. */
    public function layer(Analysis $analysis, string $index = 'vhi'): StreamedResponse
    {
        $disk = Storage::disk('local');
        $path = match ($index) {
            'vci' => $analysis->vci_layer_path,
            'tci' => $analysis->tci_layer_path,
            default => $analysis->layer_path,
        };

        abort_if($path === null || ! $disk->exists($path), 404);

        return $disk->response($path, "{$index}-{$analysis->id}-layer.png", [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function destroy(Analysis $analysis): RedirectResponse
    {
        $analysis->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Анализ удалён.']);

        return to_route('analyses.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Analysis $analysis): array
    {
        return [
            'id' => $analysis->id,
            'title' => $analysis->title,
            'lat' => $analysis->lat,
            'lon' => $analysis->lon,
            'radius_km' => $analysis->radius_km,
            'year' => $analysis->year,
            'month' => $analysis->month,
            'series_from' => $analysis->series_from,
            'status' => $analysis->status->value,
            'status_label' => $analysis->status->label(),
            'vhi_mean' => $analysis->vhi_mean,
            'created_at' => $analysis->created_at?->toIso8601String(),
        ];
    }

    /**
     * Последний полностью завершившийся месяц сезона май–сентябрь (подходит для любой широты).
     *
     * @return array{0: int, 1: int}
     */
    private function lastCompletedGrowingMonth(): array
    {
        $now = now();
        [$first, $last] = StoreAnalysisRequest::SEASON_NORTH;

        if ($now->month > $last) {
            return [$now->year, $last];
        }

        if ($now->month <= $first) {
            return [$now->year - 1, $last];
        }

        return [$now->year, $now->month - 1];
    }
}
