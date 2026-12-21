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
     */
    public function __construct(
        public string $mapPngUrl,
        public ?float $vhiMean,
        public array $classShare,
        public array $legend,
        public ?array $series,
        public string $baseline,
    ) {}
}
