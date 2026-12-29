<?php

declare(strict_types=1);

namespace App\Modules\Connectors\Adapters;

use App\Modules\Connectors\Contracts\SourceConnectorInterface;
use App\Modules\Connectors\DTOs\ConnectorRequest;
use App\Modules\Connectors\DTOs\ConnectorResult;
use App\Modules\Connectors\DTOs\EvidenceEntityDTO;
use App\Modules\Providers\Models\ApiProvider;
use App\Modules\Providers\Services\UrlSafetyValidator;
use Illuminate\Support\Facades\Http;
use Throwable;

class CrtShAdapter implements SourceConnectorInterface
{
    public function __construct(private readonly UrlSafetyValidator $urlValidator) {}

    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return ! empty($request->plan['domains'] ?? []);
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $domain = (string) (($request->plan['domains'][0] ?? '') ?: $request->queryText);
        $domain = strtolower(trim(preg_replace('#^https?://#', '', $domain) ?? $domain, '/'));
        if ($domain === '' || ! str_contains($domain, '.')) {
            return ConnectorResult::failed('No se detectó un dominio válido para consultar en crt.sh.');
        }

        $url = rtrim($provider->base_url, '/').'/?q='.urlencode('%.'.$domain).'&output=json';

        try {
            $this->urlValidator->assertSafe($url, $provider->allow_local_host);
            $response = Http::timeout($provider->timeout_seconds)
                ->withHeaders($provider->authRequestOptions()['headers'])
                ->get($url);

            if (! $response->successful()) {
                return ConnectorResult::failed("crt.sh respondió HTTP {$response->status()}.", $response->status(), $url);
            }

            $rows = $response->json();
            if (! is_array($rows)) {
                return new ConnectorResult(true, $response->status(), $url, $response->body(), [], null, 'open_api');
            }

            $subdomains = [];
            $issuers = [];
            foreach (array_slice($rows, 0, 200) as $row) {
                $nameVal = (string) ($row['name_value'] ?? '');
                foreach (explode("\n", $nameVal) as $line) {
                    $clean = strtolower(trim(ltrim($line, '*.')));
                    if ($clean !== '' && str_ends_with($clean, $domain)) {
                        $subdomains[$clean] = true;
                    }
                }
                if (! empty($row['issuer_name'])) {
                    $issuers[(string) $row['issuer_name']] = true;
                }
            }

            $subList = array_slice(array_keys($subdomains), 0, 40);
            $attributes = [
                ['key' => 'certificates_found', 'value' => (string) count($rows), 'confidence' => 0.95],
                ['key' => 'unique_subdomains', 'value' => (string) count($subdomains), 'confidence' => 0.95],
            ];
            foreach (array_slice($subList, 0, 12) as $sub) {
                $attributes[] = ['key' => 'subdomain', 'value' => $sub, 'confidence' => 0.90];
            }
            foreach (array_slice(array_keys($issuers), 0, 3) as $issuer) {
                $attributes[] = ['key' => 'ssl_issuer', 'value' => mb_substr($issuer, 0, 160), 'confidence' => 0.85];
            }

            $links = [
                [
                    'category' => 'domain_asset',
                    'platform' => 'crt.sh',
                    'url' => 'https://crt.sh/?q='.urlencode($domain),
                    'title' => 'Certificate Transparency Logs — '.$domain,
                    'snippet' => count($subdomains).' subdominio(s) único(s) detectado(s) en '.count($rows).' certificado(s).',
                    'http_status' => $response->status(),
                ],
            ];

            $entity = new EvidenceEntityDTO(
                type: 'domain',
                canonicalName: $domain,
                summary: 'Superficie SSL/TLS pública: '.count($subdomains).' subdominio(s) detectado(s) vía Certificate Transparency.',
                identifiers: [['type' => 'domain', 'value' => $domain, 'verified' => true]],
                attributes: $attributes,
                links: $links,
            );

            return new ConnectorResult(
                success: true,
                httpStatus: $response->status(),
                externalUrl: $url,
                rawPayload: json_encode(['domain' => $domain, 'total_certs' => count($rows), 'subdomains' => $subList], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}',
                entities: [$entity],
                sourceType: 'open_api',
            );
        } catch (Throwable $e) {
            return ConnectorResult::failed('Error consultando crt.sh: '.$e->getMessage(), null, $url);
        }
    }
}
