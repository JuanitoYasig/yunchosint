<?php

declare(strict_types=1);

namespace App\Modules\Providers\Enums;

enum ProviderCategory: string
{
    case Ai = 'ai';
    case OpenDataEc = 'open_data_ec';
    case CyberOsint = 'cyber_osint';
    case WebSearch = 'web_search';
    case SocialUsername = 'social_username';
    case IdentitySandbox = 'identity_sandbox';
    case Geo = 'geo';
    case OfficialPortal = 'official_portal';

    public function label(): string
    {
        return match ($this) {
            self::Ai => 'Inteligencia Artificial',
            self::OpenDataEc => 'Datos Abiertos EC',
            self::CyberOsint => 'OSINT Ciberseguridad',
            self::WebSearch => 'Búsqueda Web & Dorks',
            self::SocialUsername => 'Redes & Usernames',
            self::IdentitySandbox => 'Sandbox Sintético EC',
            self::Geo => 'Geolocalización',
            self::OfficialPortal => 'Portales Oficiales Asistidos',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Ai => 'violet',
            self::OpenDataEc => 'emerald',
            self::CyberOsint => 'cyan',
            self::WebSearch => 'amber',
            self::SocialUsername => 'sky',
            self::IdentitySandbox => 'lime',
            self::Geo => 'teal',
            self::OfficialPortal => 'zinc',
        };
    }
}
