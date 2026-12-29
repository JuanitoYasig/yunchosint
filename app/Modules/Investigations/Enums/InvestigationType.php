<?php

declare(strict_types=1);

namespace App\Modules\Investigations\Enums;

enum InvestigationType: string
{
    case Auto = 'auto';
    case Person = 'person';
    case Company = 'company';
    case DomainUsername = 'domain_username';

    public function label(): string
    {
        return match ($this) {
            self::Auto => 'Auto-detectar',
            self::Person => 'Persona',
            self::Company => 'Empresa / RUC',
            self::DomainUsername => 'Dominio / Username',
        };
    }
}
