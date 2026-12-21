<?php

namespace App\Services\Vhi;

/**
 * Тип ошибки расчёта. validation/gee/network приходят из JSON-контракта скрипта,
 * timeout и invalid_output определяет само приложение.
 */
enum VhiErrorType: string
{
    case Validation = 'validation';
    case Gee = 'gee';
    case Network = 'network';
    case Timeout = 'timeout';
    case InvalidOutput = 'invalid_output';

    /**
     * Повтор имеет смысл только при сетевой ошибке.
     */
    public function isRetryable(): bool
    {
        return $this === self::Network;
    }
}
