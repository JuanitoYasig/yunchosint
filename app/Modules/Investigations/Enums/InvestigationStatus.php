<?php

declare(strict_types=1);

namespace App\Modules\Investigations\Enums;

enum InvestigationStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Completed = 'completed';
    case Partial = 'partial';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::Running => 'Ejecutando',
            self::Completed => 'Completada',
            self::Partial => 'Completada (parcial)',
            self::Failed => 'Fallida',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Pending => 'zinc',
            self::Running => 'cyan',
            self::Completed => 'emerald',
            self::Partial => 'amber',
            self::Failed => 'red',
        };
    }
}
