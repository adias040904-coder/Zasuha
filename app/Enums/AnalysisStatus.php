<?php

namespace App\Enums;

enum AnalysisStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Done = 'done';
    case Failed = 'failed';

    /**
     * Расчёт завершён (успешно или с ошибкой) и больше не изменится.
     */
    public function isFinal(): bool
    {
        return $this === self::Done || $this === self::Failed;
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'в очереди',
            self::Running => 'считается',
            self::Done => 'готово',
            self::Failed => 'ошибка',
        };
    }
}
