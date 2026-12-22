<?php

namespace App\Models;

use App\Enums\AnalysisStatus;
use Database\Factories\AnalysisFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Один запрос расчёта VHI в области вокруг точки и его результат.
 *
 * Область — прямоугольник (`bounds`); у анализов, посчитанных до этого, — круг и `bounds = null`.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $title
 * @property float $lat
 * @property float $lon
 * @property float $radius_km
 * @property int $year
 * @property int $month
 * @property int|null $series_from
 * @property string $baseline
 * @property AnalysisStatus $status
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property string|null $error_message
 * @property float|null $vhi_mean
 * @property array<string, float>|null $class_share
 * @property list<array{year: int, vhi: float|null}>|null $series
 * @property list<array{class: int, vhi: string, label: string, color: string}>|null $legend
 * @property array{south: float, west: float, north: float, east: float}|null $bounds
 * @property array<string, float|null>|null $indices VCI, TCI, SPI-3, SEI, SMCI, CDI за месяц анализа
 * @property list<array<string, float|int|null>>|null $index_series те же индексы по годам
 * @property string|null $vci_layer_path
 * @property string|null $tci_layer_path
 * @property string|null $image_path картинка для скачивания (слой на белом фоне)
 * @property string|null $layer_path слой засухи на прозрачном фоне для наложения на карту
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id', 'title', 'lat', 'lon', 'radius_km', 'year', 'month', 'series_from', 'baseline',
    'status', 'started_at', 'finished_at', 'error_message',
    'vhi_mean', 'class_share', 'series', 'legend', 'bounds', 'image_path', 'layer_path',
    'indices', 'index_series', 'vci_layer_path', 'tci_layer_path',
])]
class Analysis extends Model
{
    /** @use HasFactory<AnalysisFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'pending',
    ];

    protected static function booted(): void
    {
        static::deleting(function (Analysis $analysis): void {
            $files = array_filter([
                $analysis->image_path, $analysis->layer_path, $analysis->vci_layer_path, $analysis->tci_layer_path,
            ]);

            if ($files !== []) {
                Storage::disk('local')->delete($files);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lon' => 'float',
            'radius_km' => 'float',
            'year' => 'integer',
            'month' => 'integer',
            'series_from' => 'integer',
            'status' => AnalysisStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'vhi_mean' => 'float',
            'class_share' => 'array',
            'series' => 'array',
            'legend' => 'array',
            'bounds' => 'array',
            'indices' => 'array',
            'index_series' => 'array',
        ];
    }

    public function isRectangular(): bool
    {
        return $this->bounds !== null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
