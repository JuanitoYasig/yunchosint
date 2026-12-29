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

class GravatarAdapter implements SourceConnectorInterface
{
    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return ! empty($request->plan['emails'] ?? []);
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $email = strtolower(trim((string) ($request->plan['emails'][0] ?? '')));
        if ($email === '' || ! str_contains($email, '@')) {
            return ConnectorResult::failed('No hay correo electrónico para consultar en Gravatar.');
        }

        $hash = hash('sha256', $email);
        $url = rtrim($provider->base_url, '/').'/'.$hash.'.json';

        try {
            $response = Http::timeout($provider->timeout_seconds)
                ->withHeaders($provider->authRequestOptions()['headers'])
                ->get($url);

            if ($response->status() === 404) {
                return new ConnectorResult(true, 404, $url, '{"found":false}', [], null, 'open_api');
            }

            if (! $response->successful()) {
                return ConnectorResult::failed("Gravatar respondió HTTP {$response->status()}.", $response->status(), $url);
            }

            $entry = (array) data_get($response->json(), 'entry.0', []);
            $displayName = (string) ($entry['displayName'] ?? $entry['preferredUsername'] ?? $email);

            $entity = new EvidenceEntityDTO(
                type: 'account',
                canonicalName: $displayName,
                summary: (string) ($entry['aboutMe'] ?? 'Perfil público detectado vía Gravatar.'),
                identifiers: [['type' => 'email', 'value' => $email, 'verified' => true]],
                attributes: array_filter([
                    ! empty($entry['currentLocation']) ? ['key' => 'location', 'value' => (string) $entry['currentLocation'], 'confidence' => 0.80] : null,
                ]),
                links: [
                    [
                        'category' => 'social_profile',
                        'platform' => 'Gravatar',
                        'url' => (string) ($entry['profileUrl'] ?? 'https://gravatar.com/'.$hash),
                        'title' => 'Perfil Gravatar — '.$displayName,
                        'snippet' => (string) ($entry['aboutMe'] ?? 'Perfil vinculado a correo electrónico público.'),
                        'http_status' => 200,
                    ],
                ],
            );

            return new ConnectorResult(true, 200, $url, $response->body(), [$entity], null, 'open_api');
        } catch (Throwable $e) {
            return ConnectorResult::failed('Error consultando Gravatar: '.$e->getMessage(), null, $url);
        }
    }
}
