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

class DnsRdapAdapter implements SourceConnectorInterface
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
            return ConnectorResult::failed('No se detectó un dominio válido para DNS/RDAP.');
        }

        $attributes = [];
        $dnsSummary = [];

        try {
            $records = @dns_get_record($domain, DNS_A | DNS_AAAA | DNS_MX | DNS_TXT | DNS_NS) ?: [];
            foreach ($records as $rec) {
                $type = (string) ($rec['type'] ?? '');
                $value = match ($type) {
                    'A' => (string) ($rec['ip'] ?? ''),
                    'AAAA' => (string) ($rec['ipv6'] ?? ''),
                    'MX' => (string) ($rec['target'] ?? ''),
                    'NS' => (string) ($rec['target'] ?? ''),
                    'TXT' => (string) ($rec['txt'] ?? ''),
                    default => '',
                };

                if ($value !== '') {
                    $dnsSummary[$type][] = $value;
                    $attributes[] = ['key' => 'dns_'.strtolower($type), 'value' => mb_substr($value, 0, 220), 'confidence' => 0.95];
                }
            }

            // Check DMARC record
            $dmarc = @dns_get_record('_dmarc.'.$domain, DNS_TXT) ?: [];
            if (! empty($dmarc[0]['txt'])) {
                $attributes[] = ['key' => 'dmarc', 'value' => mb_substr((string) $dmarc[0]['txt'], 0, 220), 'confidence' => 0.95];
                $dnsSummary['DMARC'][] = (string) $dmarc[0]['txt'];
            } else {
                $attributes[] = ['key' => 'security_note', 'value' => 'Sin registro _dmarc público detectado', 'confidence' => 0.80];
            }
        } catch (Throwable) {
            // Keep going to RDAP lookup
        }

        $rdapUrl = rtrim($provider->base_url, '/').'/domain/'.urlencode($domain);
        $rdapData = null;
        $httpStatus = 200;

        try {
            $response = Http::timeout($provider->timeout_seconds)
                ->withHeaders($provider->authRequestOptions()['headers'])
                ->get($rdapUrl);
            $httpStatus = $response->status();
            if ($response->successful()) {
                $rdapData = $response->json();
                foreach ((array) ($rdapData['status'] ?? []) as $st) {
                    $attributes[] = ['key' => 'rdap_status', 'value' => (string) $st, 'confidence' => 0.95];
                }
                foreach ((array) ($rdapData['events'] ?? []) as $ev) {
                    $action = (string) ($ev['eventAction'] ?? '');
                    $date = (string) ($ev['eventDate'] ?? '');
                    if ($action !== '' && $date !== '') {
                        $attributes[] = ['key' => 'rdap_'.$action, 'value' => $date, 'confidence' => 0.95];
                    }
                }
            }
        } catch (Throwable) {
            // DNS results still valuable
        }

        $entity = new EvidenceEntityDTO(
            type: 'domain',
            canonicalName: $domain,
            summary: 'Análisis DNS & RDAP: '.count($dnsSummary).' tipo(s) de registro público detectados.',
            identifiers: [['type' => 'domain', 'value' => $domain, 'verified' => true]],
            attributes: array_slice($attributes, 0, 30),
            links: [
                [
                    'category' => 'domain_asset',
                    'platform' => 'RDAP',
                    'url' => $rdapUrl,
                    'title' => 'Registro RDAP público — '.$domain,
                    'snippet' => 'Estado de dominio, fechas de registro/expiración y DNS público.',
                    'http_status' => $httpStatus,
                ],
            ],
        );

        return new ConnectorResult(
            success: true,
            httpStatus: $httpStatus,
            externalUrl: $rdapUrl,
            rawPayload: json_encode(['domain' => $domain, 'dns' => $dnsSummary, 'rdap_available' => $rdapData !== null], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}',
            entities: [$entity],
            sourceType: 'open_api',
        );
    }
}
