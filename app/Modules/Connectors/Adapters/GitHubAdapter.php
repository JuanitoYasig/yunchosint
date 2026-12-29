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

class GitHubAdapter implements SourceConnectorInterface
{
    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return ! empty($request->plan['usernames'] ?? []) || ! empty($request->plan['names'] ?? []);
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $username = $request->plan['usernames'][0] ?? null;
        $searchTerm = trim((string) ($username ?: ($request->plan['names'][0] ?? $request->queryText)));
        $base = rtrim($provider->base_url, '/');

        $options = $provider->authRequestOptions();
        $options['headers']['Accept'] = 'application/vnd.github+json';

        $url = $username
            ? "{$base}/users/".urlencode((string) $username)
            : "{$base}/search/users";

        $params = $username
            ? $options['query']
            : [...$options['query'], 'q' => $searchTerm, 'per_page' => 6];

        try {
            $http = Http::timeout($provider->timeout_seconds)->withHeaders($options['headers']);
            $response = empty($params) ? $http->get($url) : $http->get($url, $params);

            if ($response->status() === 404) {
                return new ConnectorResult(true, 404, $url, '{}', [], null, 'open_api');
            }

            if (! $response->successful()) {
                return ConnectorResult::failed("GitHub API respondió HTTP {$response->status()}.", $response->status(), $url);
            }

            $data = $response->json();
            $users = $username ? [$data] : (array) ($data['items'] ?? []);

            $entities = [];
            foreach (array_slice($users, 0, 6) as $u) {
                if (! is_array($u) || empty($u['login'])) {
                    continue;
                }
                $login = (string) $u['login'];
                $profileUrl = (string) ($u['html_url'] ?? "https://github.com/{$login}");
                $avatarUrl = (string) ($u['avatar_url'] ?? '');

                $attributes = [];
                if (! empty($u['location'])) {
                    $attributes[] = ['key' => 'location', 'value' => (string) $u['location'], 'confidence' => 0.85];
                }
                if (! empty($u['company'])) {
                    $attributes[] = ['key' => 'company', 'value' => (string) $u['company'], 'confidence' => 0.80];
                }
                if (! empty($u['public_repos'])) {
                    $attributes[] = ['key' => 'public_repos', 'value' => (string) $u['public_repos'], 'confidence' => 0.95];
                }
                if (! empty($u['blog'])) {
                    $attributes[] = ['key' => 'website', 'value' => (string) $u['blog'], 'confidence' => 0.85];
                }

                $links = [
                    [
                        'category' => 'code_repo',
                        'platform' => 'GitHub',
                        'url' => $profileUrl,
                        'title' => "GitHub @{$login}",
                        'snippet' => (string) ($u['bio'] ?? 'Perfil público real de desarrollador en GitHub.'),
                        'http_status' => 200,
                    ],
                ];

                if ($avatarUrl !== '') {
                    $links[] = [
                        'category' => 'image',
                        'platform' => 'GitHub Avatar',
                        'url' => $avatarUrl,
                        'title' => "Foto/avatar público de @{$login}",
                        'snippet' => 'Avatar público asociado a la cuenta de GitHub.',
                        'http_status' => 200,
                    ];
                }

                $entities[] = new EvidenceEntityDTO(
                    type: 'account',
                    canonicalName: (string) ($u['name'] ?: $login),
                    summary: (string) ($u['bio'] ?? "Cuenta pública real en GitHub (@{$login})."),
                    identifiers: [['type' => 'username', 'value' => $login, 'verified' => true]],
                    attributes: $attributes,
                    links: $links,
                );
            }

            return new ConnectorResult(
                success: true,
                httpStatus: $response->status(),
                externalUrl: $url,
                rawPayload: $response->body(),
                entities: $entities,
                sourceType: 'open_api',
            );
        } catch (Throwable $e) {
            return ConnectorResult::failed('Error consultando GitHub API: '.$e->getMessage(), null, $url);
        }
    }
}
