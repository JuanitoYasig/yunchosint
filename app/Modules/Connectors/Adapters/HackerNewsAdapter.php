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

class HackerNewsAdapter implements SourceConnectorInterface
{
    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return true;
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $term = trim((string) ($request->plan['domains'][0] ?? $request->plan['usernames'][0] ?? $request->plan['names'][0] ?? $request->queryText));
        if ($term === '') {
            return ConnectorResult::failed('Sin término válido para Hacker News.');
        }

        $url = rtrim($provider->base_url, '/').'/api/v1/search';

        try {
            $response = Http::timeout($provider->timeout_seconds)
                ->get($url, ['query' => $term, 'hitsPerPage' => 5]);

            if (! $response->successful()) {
                return ConnectorResult::failed("HN Algolia respondió HTTP {$response->status()}.", $response->status(), $url);
            }

            $hits = (array) ($response->json('hits') ?? []);
            $links = [];
            foreach (array_slice($hits, 0, 5) as $hit) {
                $objectId = (string) ($hit['objectID'] ?? '');
                $hitTitle = (string) ($hit['title'] ?? $hit['story_title'] ?? 'Mención pública en Hacker News');
                $hitUrl = (string) ($hit['url'] ?? "https://news.ycombinator.com/item?id={$objectId}");
                if ($hitUrl === '') {
                    continue;
                }
                $links[] = [
                    'category' => 'news',
                    'platform' => 'Hacker News',
                    'url' => $hitUrl,
                    'title' => mb_substr($hitTitle, 0, 180),
                    'snippet' => 'Autor: '.($hit['author'] ?? 'N/D').' · Puntos: '.($hit['points'] ?? 0).' · Fecha: '.substr((string) ($hit['created_at'] ?? ''), 0, 10),
                    'http_status' => 200,
                ];
            }

            $entities = [];
            if (! empty($links)) {
                $entities[] = new EvidenceEntityDTO(
                    type: $request->targetType === 'domain_username' ? 'domain' : 'account',
                    canonicalName: $term.' — Menciones HN',
                    summary: count($links).' mención(es) pública(s) encontrada(s) en Hacker News.',
                    attributes: [['key' => 'hn_mentions', 'value' => (string) count($links), 'confidence' => 0.80]],
                    links: $links,
                );
            }

            return new ConnectorResult(true, 200, $url, json_encode(['hits' => count($hits)], JSON_UNESCAPED_UNICODE) ?: '{}', $entities, null, 'open_api');
        } catch (Throwable $e) {
            return ConnectorResult::failed('Error consultando HN Algolia: '.$e->getMessage(), null, $url);
        }
    }
}
