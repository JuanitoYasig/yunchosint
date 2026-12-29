<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Enums;

enum WorkspaceRole: string
{
    case Owner = 'owner';
    case Analyst = 'analyst';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Propietario',
            self::Analyst => 'Analista',
            self::Viewer => 'Lector',
        };
    }

    public function canManageProviders(): bool
    {
        return $this === self::Owner;
    }

    public function canRunInvestigations(): bool
    {
        return in_array($this, [self::Owner, self::Analyst], true);
    }
}
