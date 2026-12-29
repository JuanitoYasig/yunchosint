<?php

declare(strict_types=1);

namespace App\Modules\Connectors\Adapters;

use App\Modules\Connectors\Contracts\SourceConnectorInterface;
use App\Modules\Connectors\DTOs\ConnectorRequest;
use App\Modules\Connectors\DTOs\ConnectorResult;
use App\Modules\Connectors\DTOs\EvidenceEntityDTO;
use App\Modules\Providers\Models\ApiProvider;

/**
 * Builds targeted direct OSINT search links across Yandex (Web + Images), Google (Dorks + Images),
 * TikTok, Instagram, Facebook, LinkedIn, X/Twitter, YouTube, and Reddit.
 */
class SocialDorkDiscoveryAdapter implements SourceConnectorInterface
{
    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return true;
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $name = trim((string) ($request->plan['names'][0] ?? $request->queryText));
        $location = trim((string) ($request->plan['locations'][0] ?? 'Ecuador'));
        $plate = trim((string) ($request->plan['license_plates'][0] ?? ''));
        $fullQuery = trim("{$name} {$location}");
        $encName = urlencode($name);
        $encFull = urlencode($fullQuery);
        $encExact = urlencode("\"{$name}\" {$location}");

        $links = [
            // Search Engines (Yandex + Google + Images)
            [
                'category' => 'assisted_portal',
                'platform' => 'Yandex Web',
                'url' => "https://yandex.com/search/?text={$encExact}",
                'title' => "Yandex Web: \"{$name}\" {$location}",
                'snippet' => 'Excelente indexación alternativa para redes sociales, fotos y documentos públicos.',
                'http_status' => 200,
                'is_manual_verification' => true,
            ],
            [
                'category' => 'image',
                'platform' => 'Yandex Images',
                'url' => "https://yandex.com/images/search?text={$encFull}",
                'title' => "Yandex Imágenes: {$fullQuery}",
                'snippet' => 'Búsqueda visual de fotografías públicas y coincidencias relacionadas.',
                'http_status' => 200,
                'is_manual_verification' => true,
            ],
            [
                'category' => 'assisted_portal',
                'platform' => 'Google Dorks',
                'url' => 'https://www.google.com/search?q='.urlencode("\"{$name}\" \"{$location}\" (site:facebook.com OR site:instagram.com OR site:tiktok.com OR site:linkedin.com)"),
                'title' => "Google Social Dork: {$name}",
                'snippet' => 'Filtra simultáneamente Facebook, Instagram, TikTok y LinkedIn.',
                'http_status' => 200,
                'is_manual_verification' => true,
            ],
            [
                'category' => 'image',
                'platform' => 'Google Imágenes',
                'url' => "https://www.google.com/search?tbm=isch&q={$encFull}",
                'title' => "Google Imágenes: {$fullQuery}",
                'snippet' => 'Fotos públicas, eventos, perfiles y menciones visuales indexadas.',
                'http_status' => 200,
                'is_manual_verification' => true,
            ],
            // Social Platforms
            [
                'category' => 'social_profile',
                'platform' => 'TikTok',
                'url' => "https://www.tiktok.com/search?q={$encFull}",
                'title' => "TikTok: {$fullQuery}",
                'snippet' => 'Videos públicos, comentarios, etiquetas y perfiles relacionados.',
                'http_status' => 200,
                'is_manual_verification' => true,
            ],
            [
                'category' => 'social_profile',
                'platform' => 'Instagram',
                'url' => 'https://www.google.com/search?q='.urlencode("site:instagram.com \"{$name}\" {$location}"),
                'title' => "Instagram (indexado): {$name}",
                'snippet' => 'Localiza perfiles, Reels y publicaciones públicas en Instagram.',
                'http_status' => 200,
                'is_manual_verification' => true,
            ],
            [
                'category' => 'social_profile',
                'platform' => 'Facebook',
                'url' => 'https://www.google.com/search?q='.urlencode("site:facebook.com \"{$name}\" {$location}"),
                'title' => "Facebook (indexado): {$name}",
                'snippet' => 'Perfiles, fotos públicas, grupos, menciones y familiares etiquetados.',
                'http_status' => 200,
                'is_manual_verification' => true,
            ],
            [
                'category' => 'social_profile',
                'platform' => 'LinkedIn',
                'url' => 'https://www.google.com/search?q='.urlencode("site:linkedin.com/in \"{$name}\" Ecuador"),
                'title' => "LinkedIn: {$name}",
                'snippet' => 'Experiencia laboral, universidad, empresa y cargo profesional.',
                'http_status' => 200,
                'is_manual_verification' => true,
            ],
            [
                'category' => 'video',
                'platform' => 'YouTube',
                'url' => "https://www.youtube.com/results?search_query={$encFull}",
                'title' => "YouTube: {$fullQuery}",
                'snippet' => 'Entrevistas, videos, menciones o canales públicos asociados.',
                'http_status' => 200,
                'is_manual_verification' => true,
            ],
            [
                'category' => 'social_profile',
                'platform' => 'X / Twitter',
                'url' => "https://x.com/search?q={$encName}&src=typed_query",
                'title' => "X / Twitter: {$name}",
                'snippet' => 'Publicaciones, hilos y menciones públicas en tiempo real.',
                'http_status' => 200,
                'is_manual_verification' => true,
            ],
            [
                'category' => 'document_pdf',
                'platform' => 'PDF Dork (Google)',
                'url' => 'https://www.google.com/search?q='.urlencode("filetype:pdf \"{$name}\" {$location}"),
                'title' => "Documentos PDF públicos: {$name}",
                'snippet' => 'Tesis, nóminas públicas, actas, contratos, resoluciones y gacetas en PDF.',
                'http_status' => 200,
                'is_manual_verification' => true,
            ],
        ];

        if ($plate !== '') {
            $links[] = [
                'category' => 'assisted_portal',
                'platform' => 'ANT / Placa',
                'url' => 'https://www.google.com/search?q='.urlencode("\"{$plate}\" Ecuador OR ANT OR citacion OR matricula"),
                'title' => "Rastreo público de placa {$plate}",
                'snippet' => 'Busca menciones indexadas de la placa detectada en el texto o imagen.',
                'http_status' => 200,
                'is_manual_verification' => true,
            ];
        }

        $entity = new EvidenceEntityDTO(
            type: $request->targetType === 'company' ? 'company' : 'person',
            canonicalName: $name,
            summary: 'Centro de descubrimiento rápido: '.count($links).' enlaces dirigidos (Yandex, Google Dorks, Imágenes, TikTok, Instagram, Facebook, LinkedIn, YouTube, X y PDFs).',
            attributes: [
                ['key' => 'social_discovery_links', 'value' => (string) count($links), 'confidence' => 0.85],
                ['key' => 'target_location', 'value' => $location, 'confidence' => 0.80],
            ],
            links: $links,
        );

        return new ConnectorResult(
            success: true,
            httpStatus: 200,
            externalUrl: "https://yandex.com/search/?text={$encExact}",
            rawPayload: json_encode(['query' => $fullQuery, 'links_generated' => count($links)], JSON_UNESCAPED_UNICODE) ?: '{}',
            entities: [$entity],
            sourceType: 'assisted_link',
        );
    }
}
