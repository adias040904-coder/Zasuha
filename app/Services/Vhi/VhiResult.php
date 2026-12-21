<?php

namespace App\Services\Vhi;

/**
 * Успешный результат скрипта vhi_buffer.py (JSON-контракт из spec vhi-computation).
 */
final readonly class VhiResult
{
    /**
     * @param  array<string, float>  $classShare  доли площади по классам, %
     * @param  list<array<string, mixed>>  $legend
     * @param  list<array{year: int, vhi: float|null}>|null  $series
     * @param  array{south: float, west: float, north: float, east: float}  $bounds  границы области, градусы
     */
    public function __construct(
        public string $mapPngUrl,
        public string $layerPngUrl,
        public array $bounds,
        public ?float $vhiMean,
        public array $classShare,
        public array $legend,
        public ?array $series,
        public string $baseline,
    ) {}
}
