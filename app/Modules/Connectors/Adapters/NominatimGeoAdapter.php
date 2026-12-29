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

class NominatimGeoAdapter implements SourceConnectorInterface
{
    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return ! empty($request->plan['locations'] ?? []);
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $loc = (string) ($request->plan['locations'][0] ?? '');
        if ($loc === '') {
            return ConnectorResult::failed('Sin ubicación para geocodificar.');
        }

        $query = str_contains(strtolower($loc), 'ecuador') ? $loc : $loc.', Ecuador';
        $url = rtrim($provider->base_url, '/').'/search?q='.urlencode($query).'&format=json&limit=2';

        try {
            $response = Http::timeout($provider->timeout_seconds)
                ->withHeaders($provider->authRequestOptions()['headers'])
                ->get($url);

            if (! $response->successful()) {
                return ConnectorResult::failed("Nominatim respondió HTTP {$response->status()}.", $response->status(), $url);
            }

            $rows = (array) $response->json();
            if (empty($rows)) {
                return new ConnectorResult(true, 200, $url, '[]', [], null, 'open_api');
            }

            $first = $rows[0];
            $displayName = (string) ($first['display_name'] ?? $loc);
            $lat = (string) ($first['lat'] ?? '');
            $lon = (string) ($first['lon'] ?? '');

            $entity = new EvidenceEntityDTO(
                type: 'domain',
                canonicalName: $loc.' (Georreferencia EC)',
                summary: $displayName,
                attributes: array_filter([
                    ['key' => 'location', 'value' => $displayName, 'confidence' => 0.90],
                    $lat !== '' && $lon !== '' ? ['key' => 'coordinates', 'value' => "{$lat}, {$lon}", 'confidence' => 0.90] : null,
                ]),
                links: [
                    [
                        'category' => 'official_record',
                        'platform' => 'OpenStreetMap',
                        'url' => "https://www.openstreetmap.org/?mlat={$lat}&mlon={$lon}#map=12/{$lat}/{$lon}",
                        'title' => "Mapa OSM — {$loc}",
                        'snippet' => $displayName,
                        'http_status' => 200,
                    ],
                ],
            );

            return new ConnectorResult(true, 200, $url, $response->body(), [$entity], null, 'open_api');
        } catch (Throwable $e) {
            return ConnectorResult::failed('Error consultando Nominatim: '.$e->getMessage(), null, $url);
        }
    }
}
