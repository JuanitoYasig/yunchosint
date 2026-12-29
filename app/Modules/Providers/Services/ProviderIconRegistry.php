<?php

declare(strict_types=1);

namespace App\Modules\Providers\Services;

class ProviderIconRegistry
{
    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            'sparkles' => 'IA / Sparkles',
            'shield-check' => 'Ciberseguridad',
            'globe-alt' => 'Web / Red',
            'building-office-2' => 'Empresas / Estado',
            'command-line' => 'Código / Git',
            'magnifying-glass' => 'Búsqueda / Dorks',
            'map-pin' => 'Geolocalización',
            'identification' => 'Identidad / Sandbox',
            'clock' => 'Archivo Histórico',
            'user-circle' => 'Perfil Social',
            'link' => 'Portal Oficial',
            'cpu-chip' => 'API Genérica',
        ];
    }

    public static function defaultForSlug(string $slug): string
    {
        return match ($slug) {
            'gemini_ai' => 'sparkles',
            'sercop_ocds', 'scvs_companies', 'datos_abiertos_ec' => 'building-office-2',
            'crt_sh', 'dns_rdap', 'urlscan_io' => 'shield-check',
            'github_public' => 'command-line',
            'wayback_cdx' => 'clock',
            'gravatar_public', 'username_probe' => 'user-circle',
            'nominatim_geo' => 'map-pin',
            'searxng_local', 'tavily_search', 'serper_search', 'exa_search', 'firecrawl_search' => 'magnifying-glass',
            'sandbox_ecuador' => 'identification',
            'portal_sri', 'portal_senescyt', 'portal_ant', 'portal_satje' => 'link',
            default => 'cpu-chip',
        };
    }
}
