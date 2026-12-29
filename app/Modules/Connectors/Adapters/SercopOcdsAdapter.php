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

class SercopOcdsAdapter implements SourceConnectorInterface
{
    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return in_array($targetType, ['company', 'person', 'auto'], true);
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $term = (string) ($request->plan['names'][0] ?? $request->queryText);
        $url = rtrim($provider->base_url, '/').'/api/v1/search_ocds?search='.urlencode($term).'&page=1';

        try {
            $response = Http::timeout($provider->timeout_seconds)
                ->withHeaders($provider->authRequestOptions()['headers'])
                ->get($url);

            if (! $response->successful()) {
                return ConnectorResult::failed("SERCOP OCDS respondió HTTP {$response->status()}.", $response->status(), $url);
            }

            $items = (array) ($response->json('data') ?? $response->json('releases') ?? []);
            $entities = [];

            foreach (array_slice($items, 0, 5) as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $title = (string) ($item['title'] ?? $item['description'] ?? $item['ocid'] ?? 'Proceso SERCOP');
                $ocid = (string) ($item['ocid'] ?? '');
                $buyer = (string) ($item['buyerName'] ?? $item['buyer'] ?? '');
                $supplier = (string) ($item['suppliers'] ?? $item['supplier'] ?? '');
                $amount = isset($item['amount']) ? (string) $item['amount'] : '';

                $attributes = [];
                if ($buyer !== '') {
                    $attributes[] = ['key' => 'sercop_buyer', 'value' => $buyer, 'confidence' => 0.95];
                }
                if ($amount !== '') {
                    $attributes[] = ['key' => 'contract_amount', 'value' => '$'.$amount, 'confidence' => 0.95];
                }

                $identifiers = [];
                if ($ocid !== '') {
                    $identifiers[] = ['type' => 'sercop_code', 'value' => $ocid, 'verified' => true];
                }

                $entities[] = new EvidenceEntityDTO(
                    type: 'company',
                    canonicalName: $supplier !== '' ? $supplier : ($buyer !== '' ? $buyer : $term),
                    summary: 'Contratación pública SERCOP: '.mb_substr($title, 0, 180),
                    identifiers: $identifiers,
                    attributes: $attributes,
                    links: [
                        [
                            'category' => 'official_record',
                            'platform' => 'SERCOP OCDS',
                            'url' => 'https://datosabiertos.compraspublicas.gob.ec/PLATAFORMA/ocds/'.urlencode($ocid),
                            'title' => mb_substr($title, 0, 160),
                            'snippet' => trim("OCID: {$ocid} · Entidad: {$buyer} · Monto: {$amount}"),
                            'http_status' => $response->status(),
                        ],
                    ],
                );
            }

            return new ConnectorResult(
                success: true,
                httpStatus: $response->status(),
                externalUrl: $url,
                rawPayload: json_encode(['count' => count($items), 'sample' => array_slice($items, 0, 5)], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}',
                entities: $entities,
                sourceType: 'official',
            );
        } catch (Throwable $e) {
            return ConnectorResult::failed('Error consultando SERCOP OCDS: '.$e->getMessage(), null, $url);
        }
    }
}
