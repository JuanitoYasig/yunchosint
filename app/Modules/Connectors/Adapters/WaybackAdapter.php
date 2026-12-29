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

class WaybackAdapter implements SourceConnectorInterface
{
    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return ! empty($request->plan['domains'] ?? []);
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $domain = (string) (($request->plan['domains'][0] ?? '') ?: $request->queryText);
        $domain = strtolower(trim(preg_replace('#^https?://#', '', $domain) ?? $domain, '/'));
        if ($domain === '' || ! str_contains($domain, '.')) {
            return ConnectorResult::failed('Sin dominio válido para Wayback Machine.');
        }

        $url = rtrim($provider->base_url, '/').'/cdx/search/cdx?url='.urlencode($domain.'/*').'&output=json&limit=15&fl=timestamp,original,statuscode,mimetype&collapse=urlkey';

        try {
            $response = Http::timeout($provider->timeout_seconds)
                ->withHeaders($provider->authRequestOptions()['headers'])
                ->get($url);

            if (! $response->successful()) {
                return ConnectorResult::failed("Wayback CDX respondió HTTP {$response->status()}.", $response->status(), $url);
            }

            $rows = $response->json();
            if (! is_array($rows) || count($rows) <= 1) {
                return new ConnectorResult(true, $response->status(), $url, $response->body(), [], null, 'open_api');
            }

            array_shift($rows); // header row
            $links = [];
            foreach (array_slice($rows, 0, 10) as $row) {
                $ts = (string) ($row[0] ?? '');
                $orig = (string) ($row[1] ?? '');
                $mime = (string) ($row[3] ?? '');
                $category = str_contains($mime, 'pdf') ? 'document_pdf' : 'domain_asset';
                if ($ts !== '' && $orig !== '') {
                    $links[] = [
                        'category' => $category,
                        'platform' => 'Wayback Machine',
                        'url' => "https://web.archive.org/web/{$ts}/{$orig}",
                        'title' => 'Archivo histórico: '.mb_substr($orig, 0, 120),
                        'snippet' => "Captura {$ts} · {$mime} · HTTP ".($row[2] ?? '?'),
                        'http_status' => 200,
                    ];
                }
            }

            $entity = new EvidenceEntityDTO(
                type: 'domain',
                canonicalName: $domain,
                summary: count($links).' captura(s) histórica(s) recuperada(s) desde Wayback Machine.',
                identifiers: [['type' => 'domain', 'value' => $domain, 'verified' => true]],
                attributes: [['key' => 'archived_snapshots', 'value' => (string) count($rows), 'confidence' => 0.90]],
                links: $links,
            );

            return new ConnectorResult(
                success: true,
                httpStatus: $response->status(),
                externalUrl: $url,
                rawPayload: json_encode(['snapshots' => $rows], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}',
                entities: [$entity],
                sourceType: 'open_api',
            );
        } catch (Throwable $e) {
            return ConnectorResult::failed('Error consultando Wayback Machine: '.$e->getMessage(), null, $url);
        }
    }
}
