<?php

namespace App\Services\Vhi;

/**
 * Успешный результат скрипта vhi_buffer.py (JSON-контракт из spec vhi-computation).
 */
final readonly class VhiResult
{
    public const INDEX_KEYS = ['vci', 'tci', 'spi3', 'sei', 'smci', 'cdi'];

    /**
     * @param  array<string, float>  $classShare  доли площади по классам, %
     * @param  list<array<string, mixed>>  $legend
     * @param  list<array{year: int, vhi: float|null}>|null  $series
     * @param  array{south: float, west: float, north: float, east: float}  $bounds  границы области, градусы
     * @param  array<string, float|null>  $indices  ключи — INDEX_KEYS
     * @param  list<array<string, float|int|null>>|null  $indexSeries  year и INDEX_KEYS
     */
    public function __construct(
        public string $mapPngUrl,
        public string $layerPngUrl,
        public string $vciLayerPngUrl,
        public string $tciLayerPngUrl,
        public array $bounds,
        public array $indices,
        public ?array $indexSeries,
        public ?float $vhiMean,
        public array $classShare,
        public array $legend,
        public ?array $series,
        public string $baseline,
    ) {}
}
