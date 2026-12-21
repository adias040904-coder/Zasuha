<?php

namespace App\Services\Vhi;

use RuntimeException;

/**
 * Ошибка расчёта VHI.
 *
 * userMessage — безопасный текст для пользователя (без путей, ключей и трейсов);
 * details — полный вывод скрипта для журнала приложения.
 */
class VhiScriptException extends RuntimeException
{
    public function __construct(
        public readonly VhiErrorType $type,
        public readonly string $userMessage,
        public readonly string $details = '',
    ) {
        parent::__construct("VHI script error [{$type->value}]: {$userMessage}");
    }
}
