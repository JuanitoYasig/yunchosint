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

class UsernameProbeAdapter implements SourceConnectorInterface
{
    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return ! empty($request->plan['usernames'] ?? []);
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $username = (string) ($request->plan['usernames'][0] ?? '');
        if ($username === '' || ! preg_match('/^[a-zA-Z0-9_\-\.]{3,39}$/', $username)) {
            return ConnectorResult::failed('Username no válido para verificación pública.');
        }

        $platforms = (array) config('yunchosint.username_platforms', []);
        $foundLinks = [];
        $probeLog = [];

        foreach ($platforms as $platform) {
            $name = (string) $platform['name'];
            $url = str_replace('{username}', urlencode($username), (string) $platform['url']);
            $category = (string) ($platform['category'] ?? 'social_profile');

            try {
                $response = Http::timeout(6)
                    ->withHeaders(['User-Agent' => (string) config('yunchosint.http.user_agent')])
                    ->get($url);

                $status = $response->status();
                $exists = $status === 200 && ! ($name === 'Hacker News' && trim($response->body()) === 'null');
                $probeLog[] = ['platform' => $name, 'url' => $url, 'http_status' => $status, 'found' => $exists];

                if ($exists) {
                    $foundLinks[] = [
                        'category' => $category,
                        'platform' => $name,
                        'url' => str_replace(['/about.json', '.json'], '', $url),
                        'title' => "{$name} — @{$username}",
                        'snippet' => "Perfil público detectado (HTTP {$status}).",
                        'http_status' => $status,
                    ];
                }
            } catch (Throwable $e) {
                $probeLog[] = ['platform' => $name, 'url' => $url, 'error' => $e->getMessage(), 'found' => false];
            }
        }

        $entities = [];
        if (! empty($foundLinks)) {
            $entities[] = new EvidenceEntityDTO(
                type: 'account',
                canonicalName: '@'.$username,
                summary: count($foundLinks).' perfil(es) público(s) coincidente(s) en plataformas verificadas.',
                identifiers: [['type' => 'username', 'value' => $username, 'verified' => true]],
                attributes: [['key' => 'platforms_matched', 'value' => (string) count($foundLinks), 'confidence' => 0.85]],
                links: $foundLinks,
            );
        }

        return new ConnectorResult(
            success: true,
            httpStatus: 200,
            externalUrl: null,
            rawPayload: json_encode(['username' => $username, 'checks' => $probeLog], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}',
            entities: $entities,
            sourceType: 'open_api',
        );
    }
}
