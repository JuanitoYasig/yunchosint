<?php

declare(strict_types=1);

namespace App\Modules\Providers\Enums;

enum ConnectorType: string
{
    case ApiRest = 'api_rest';
    case OpenDataset = 'open_dataset';
    case AssistedLink = 'assisted_link';
    case Sandbox = 'sandbox';
    case Internal = 'internal';

    public function label(): string
    {
        return match ($this) {
            self::ApiRest => 'API REST',
            self::OpenDataset => 'Dataset Abierto',
            self::AssistedLink => 'Enlace Asistido',
            self::Sandbox => 'Sandbox Demo',
            self::Internal => 'Módulo Interno',
        };
    }
}
