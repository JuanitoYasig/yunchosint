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

class WikipediaEsAdapter implements SourceConnectorInterface
{
    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return true;
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $term = trim((string) ($request->plan['names'][0] ?? $request->plan['locations'][0] ?? $request->queryText));
        if ($term === '') {
            return ConnectorResult::failed('Sin término válido para Wikipedia ES.');
        }

        $url = rtrim($provider->base_url, '/').'/w/api.php';

        try {
            $response = Http::timeout($provider->timeout_seconds)
                ->withHeaders(['User-Agent' => (string) config('yunchosint.http.user_agent')])
                ->get($url, [
                    'action' => 'query',
                    'generator' => 'search',
                    'gsrsearch' => $term,
                    'gsrlimit' => 5,
                    'prop' => 'extracts|pageimages|info',
                    'inprop' => 'url',
                    'exintro' => 1,
                    'explaintext' => 1,
                    'exchars' => 280,
                    'piprop' => 'thumbnail',
                    'pithumbsize' => 420,
                    'format' => 'json',
                ]);

            if (! $response->successful()) {
                return ConnectorResult::failed("Wikipedia ES respondió HTTP {$response->status()}.", $response->status(), $url);
            }

            $pages = (array) data_get($response->json(), 'query.pages', []);
            $entities = [];

            foreach (array_slice(array_values($pages), 0, 5) as $page) {
                if (! is_array($page) || empty($page['title'])) {
                    continue;
                }
                $title = (string) $page['title'];
                $extract = trim((string) ($page['extract'] ?? 'Artículo público en Wikipedia ES.'));
                $pageUrl = (string) ($page['fullurl'] ?? 'https://es.wikipedia.org/wiki/'.rawurlencode(str_replace(' ', '_', $title)));
                $thumb = (string) data_get($page, 'thumbnail.source', '');

                $links = [
                    [
                        'category' => 'news',
                        'platform' => 'Wikipedia ES',
                        'url' => $pageUrl,
                        'title' => $title,
                        'snippet' => $extract,
                        'http_status' => 200,
                    ],
                ];

                if ($thumb !== '' && filter_var($thumb, FILTER_VALIDATE_URL)) {
                    $links[] = [
                        'category' => 'image',
                        'platform' => 'Wikipedia / Wikimedia',
                        'url' => $thumb,
                        'title' => 'Foto pública: '.$title,
                        'snippet' => 'Imagen pública asociada al artículo de Wikipedia.',
                        'http_status' => 200,
                    ];
                }

                $entities[] = new EvidenceEntityDTO(
                    type: $request->targetType === 'company' ? 'company' : 'person',
                    canonicalName: $title,
                    summary: $extract,
                    attributes: [
                        ['key' => 'source', 'value' => 'Wikipedia ES (Enciclopedia pública)', 'confidence' => 0.85],
                    ],
                    links: $links,
                );
            }

            return new ConnectorResult(
                success: true,
                httpStatus: $response->status(),
                externalUrl: $url,
                rawPayload: json_encode(['query' => $term, 'results' => count($entities)], JSON_UNESCAPED_UNICODE) ?: '{}',
                entities: $entities,
                sourceType: 'open_api',
            );
        } catch (Throwable $e) {
            return ConnectorResult::failed('Error consultando Wikipedia ES: '.$e->getMessage(), null, $url);
        }
    }
}
