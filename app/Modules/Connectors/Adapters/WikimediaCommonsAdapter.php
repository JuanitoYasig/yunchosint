<?php

declare(strict_types=1);

namespace App\Modules\Connectors\Adapters;

use App\Modules\Connectors\Contracts\SourceConnectorInterface;
use App\Modules\Connectors\DTOs\ConnectorRequest;
use App\Modules\Connectors\DTOs\ConnectorResult;
use App\Modules\Connectors\DTOs\EvidenceEntityDTO;
use App\Modules\Providers\Models\ApiProvider;
use Illuminate\Support\Facades\Http;
use Throwable;

class WikimediaCommonsAdapter implements SourceConnectorInterface
{
    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return true;
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $term = trim((string) ($request->plan['names'][0] ?? $request->plan['locations'][0] ?? $request->queryText));
        if ($term === '') {
            return ConnectorResult::failed('Sin término válido para Wikimedia Commons.');
        }

        $url = rtrim($provider->base_url, '/').'/w/api.php';

        try {
            $response = Http::timeout($provider->timeout_seconds)
                ->withHeaders(['User-Agent' => (string) config('yunchosint.http.user_agent')])
                ->get($url, [
                    'action' => 'query',
                    'list' => 'search',
                    'srsearch' => $term,
                    'srnamespace' => 6,
                    'srlimit' => 6,
                    'format' => 'json',
                ]);

            if (! $response->successful()) {
                return ConnectorResult::failed("Wikimedia Commons respondió HTTP {$response->status()}.", $response->status(), $url);
            }

            $hits = (array) data_get($response->json(), 'query.search', []);
            if (empty($hits)) {
                return new ConnectorResult(true, 200, $url, '{"results":[]}', [], null, 'open_api');
            }

            $titles = implode('|', array_map(fn ($h): string => (string) ($h['title'] ?? ''), array_slice($hits, 0, 6)));
            $infoRes = Http::timeout($provider->timeout_seconds)
                ->withHeaders(['User-Agent' => (string) config('yunchosint.http.user_agent')])
                ->get($url, [
                    'action' => 'query',
                    'titles' => $titles,
                    'prop' => 'imageinfo',
                    'iiprop' => 'url|mime|extmetadata',
                    'iiurlwidth' => 480,
                    'format' => 'json',
                ]);

            $pages = (array) data_get($infoRes->json(), 'query.pages', []);
            $links = [];

            foreach ($pages as $page) {
                $info = (array) data_get($page, 'imageinfo.0', []);
                $mime = (string) ($info['mime'] ?? '');
                $thumb = (string) ($info['thumburl'] ?? $info['url'] ?? '');
                $descUrl = (string) ($info['descriptionurl'] ?? $thumb);
                $title = preg_replace('/^File:/i', '', (string) ($page['title'] ?? 'Imagen pública')) ?? 'Imagen pública';

                if ($thumb !== '' && str_starts_with($mime, 'image/')) {
                    $links[] = [
                        'category' => 'image',
                        'platform' => 'Wikimedia Commons',
                        'url' => $thumb,
                        'title' => mb_substr($title, 0, 140),
                        'snippet' => 'Archivo multimedia público verificable. Página origen: '.$descUrl,
                        'http_status' => 200,
                    ];
                }
            }

            $entities = [];
            if (! empty($links)) {
                $entities[] = new EvidenceEntityDTO(
                    type: $request->targetType === 'company' ? 'company' : 'person',
                    canonicalName: $term.' — Imágenes públicas',
                    summary: count($links).' fotografía(s) / imagen(es) pública(s) encontrada(s) en Wikimedia Commons.',
                    attributes: [['key' => 'public_images_found', 'value' => (string) count($links), 'confidence' => 0.80]],
                    links: $links,
                );
            }

            return new ConnectorResult(true, 200, $url, json_encode(['images_found' => count($links)], JSON_UNESCAPED_UNICODE) ?: '{}', $entities, null, 'open_api');
        } catch (Throwable $e) {
            return ConnectorResult::failed('Error consultando Wikimedia Commons: '.$e->getMessage(), null, $url);
        }
    }
}
