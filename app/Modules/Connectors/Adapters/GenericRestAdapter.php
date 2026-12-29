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

/**
 * Allows admins to plug custom REST JSON APIs from the UI without writing PHP.
 */
class GenericRestAdapter implements SourceConnectorInterface
{
    public function __construct(private readonly UrlSafetyValidator $urlValidator) {}

    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return true;
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $template = $provider->endpoint_template ?: '';
        $encodedQuery = urlencode($request->queryText);
        $url = str_starts_with($template, 'http')
            ? $template
            : rtrim($provider->base_url, '/').'/'.ltrim($template, '/');

        $url = str_replace(
            ['{query}', '{domain}', '{username}', '{ruc}'],
            [
                $encodedQuery,
                urlencode((string) ($request->plan['domains'][0] ?? $request->queryText)),
                urlencode((string) ($request->plan['usernames'][0] ?? $request->queryText)),
                urlencode((string) ($request->plan['identifiers'][0] ?? $request->queryText)),
            ],
            $url
        );

        try {
            $this->urlValidator->assertSafe($url, $provider->allow_local_host);
            $options = $provider->authRequestOptions();

            $http = Http::timeout($provider->timeout_seconds)->withoutRedirecting()->withHeaders($options['headers']);
            $response = strtoupper($provider->http_method) === 'POST'
                ? $http->post($url, [...$options['query'], 'query' => $request->queryText])
                : $http->get($url, $options['query']);

            if (! $response->successful()) {
                return ConnectorResult::failed("HTTP {$response->status()} en {$provider->name}.", $response->status(), $url);
            }

            $body = $response->body();
            $entity = new EvidenceEntityDTO(
                type: $request->targetType === 'company' ? 'company' : ($request->targetType === 'domain_username' ? 'domain' : 'person'),
                canonicalName: (string) ($request->plan['names'][0] ?? $request->queryText),
                summary: 'Respuesta JSON capturada desde conector personalizado '.$provider->name.'.',
                links: [
                    [
                        'category' => 'official_record',
                        'platform' => $provider->name,
                        'url' => $url,
                        'title' => 'Consulta API — '.$provider->name,
                        'snippet' => mb_substr($body, 0, 220),
                        'http_status' => $response->status(),
                    ],
                ],
            );

            return new ConnectorResult(true, $response->status(), $url, mb_substr($body, 0, 60000), [$entity], null, 'open_api');
        } catch (Throwable $e) {
            return ConnectorResult::failed("Error en conector {$provider->name}: ".$e->getMessage(), null, $url);
        }
    }
}
