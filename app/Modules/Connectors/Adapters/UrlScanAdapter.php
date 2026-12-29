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

class UrlScanAdapter implements SourceConnectorInterface
{
    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return ! empty($request->plan['domains'] ?? []);
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $domain = (string) (($request->plan['domains'][0] ?? '') ?: $request->queryText);
        $url = rtrim($provider->base_url, '/').'/api/v1/search/';

        try {
            $options = $provider->authRequestOptions();
            $params = [...$options['query'], 'q' => "domain:{$domain}", 'size' => 10];
            $response = Http::timeout($provider->timeout_seconds)
                ->withHeaders($options['headers'])
                ->get($url, $params);

            if (! $response->successful()) {
                return ConnectorResult::failed("URLScan.io respondió HTTP {$response->status()}.", $response->status(), $url);
            }

            $results = (array) $response->json('results', []);
            $links = [];
            $attributes = [];

            foreach (array_slice($results, 0, 8) as $item) {
                $page = (array) ($item['page'] ?? []);
                $resultUrl = (string) ($item['result'] ?? '');
                $screenshot = (string) ($item['screenshot'] ?? '');
                if ($resultUrl !== '') {
                    $links[] = [
                        'category' => 'domain_asset',
                        'platform' => 'URLScan.io',
                        'url' => $resultUrl,
                        'title' => 'Escaneo público: '.(string) ($page['title'] ?? $domain),
                        'snippet' => 'IP: '.($page['ip'] ?? '?').' · ASN: '.($page['asnname'] ?? '?').' · País: '.($page['country'] ?? '?'),
                        'http_status' => 200,
                    ];
                }
                if ($screenshot !== '') {
                    $links[] = [
                        'category' => 'image',
                        'platform' => 'URLScan.io Screenshot',
                        'url' => $screenshot,
                        'title' => 'Captura pública de '.$domain,
                        'snippet' => 'Screenshot del sitio registrado en URLScan.io.',
                        'http_status' => 200,
                    ];
                }
                if (! empty($page['ip'])) {
                    $attributes[] = ['key' => 'ip', 'value' => (string) $page['ip'], 'confidence' => 0.90];
                }
                if (! empty($page['asnname'])) {
                    $attributes[] = ['key' => 'asn', 'value' => (string) $page['asnname'], 'confidence' => 0.88];
                }
            }

            $entities = [];
            if (! empty($links)) {
                $entities[] = new EvidenceEntityDTO(
                    type: 'domain',
                    canonicalName: $domain,
                    summary: count($results).' escaneo(s) público(s) registrado(s) en URLScan.io.',
                    identifiers: [['type' => 'domain', 'value' => $domain, 'verified' => true]],
                    attributes: array_slice($attributes, 0, 10),
                    links: $links,
                );
            }

            return new ConnectorResult(true, $response->status(), $url, json_encode(['results' => array_slice($results, 0, 8)], JSON_UNESCAPED_UNICODE) ?: '{}', $entities, null, 'open_api');
        } catch (Throwable $e) {
            return ConnectorResult::failed('Error consultando URLScan.io: '.$e->getMessage(), null, $url);
        }
    }
}
