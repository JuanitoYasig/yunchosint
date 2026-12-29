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

class ArchiveOrgAdapter implements SourceConnectorInterface
{
    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return true;
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $term = trim((string) ($request->plan['names'][0] ?? $request->plan['domains'][0] ?? $request->queryText));
        if ($term === '') {
            return ConnectorResult::failed('Sin término válido para Internet Archive.');
        }

        $url = rtrim($provider->base_url, '/').'/advancedsearch.php';

        try {
            $response = Http::timeout($provider->timeout_seconds)
                ->withHeaders(['User-Agent' => (string) config('yunchosint.http.user_agent')])
                ->get($url, [
                    'q' => $term,
                    'rows' => 6,
                    'output' => 'json',
                    'fl' => ['identifier', 'title', 'mediatype', 'creator', 'year', 'description'],
                ]);

            if (! $response->successful()) {
                return ConnectorResult::failed("Archive.org respondió HTTP {$response->status()}.", $response->status(), $url);
            }

            $docs = (array) data_get($response->json(), 'response.docs', []);
            $entities = [];

            foreach (array_slice($docs, 0, 5) as $doc) {
                $id = (string) ($doc['identifier'] ?? '');
                if ($id === '') {
                    continue;
                }
                $title = is_array($doc['title'] ?? null) ? implode(' ', $doc['title']) : (string) ($doc['title'] ?? $id);
                $media = strtolower((string) ($doc['mediatype'] ?? 'texts'));
                $desc = is_array($doc['description'] ?? null) ? implode(' ', $doc['description']) : (string) ($doc['description'] ?? '');
                $year = (string) ($doc['year'] ?? '');

                $category = match ($media) {
                    'movies' => 'video',
                    'image' => 'image',
                    default => 'document_pdf',
                };

                $attributes = [
                    ['key' => 'mediatype', 'value' => $media, 'confidence' => 0.90],
                ];
                if ($year !== '') {
                    $attributes[] = ['key' => 'year', 'value' => $year, 'confidence' => 0.85];
                }
                if (! empty($doc['creator'])) {
                    $creator = is_array($doc['creator']) ? implode(', ', $doc['creator']) : (string) $doc['creator'];
                    $attributes[] = ['key' => 'creator', 'value' => mb_substr($creator, 0, 120), 'confidence' => 0.85];
                }

                $entities[] = new EvidenceEntityDTO(
                    type: $request->targetType === 'company' ? 'company' : 'person',
                    canonicalName: mb_substr($title, 0, 140),
                    summary: mb_substr(strip_tags($desc) ?: "Archivo público ({$media}) en Internet Archive.", 0, 240),
                    attributes: $attributes,
                    links: [
                        [
                            'category' => $category,
                            'platform' => 'Internet Archive',
                            'url' => "https://archive.org/details/{$id}",
                            'title' => mb_substr($title, 0, 160),
                            'snippet' => mb_substr(strip_tags($desc) ?: "Recurso público tipo {$media}.", 0, 220),
                            'http_status' => 200,
                        ],
                    ],
                );
            }

            return new ConnectorResult(
                success: true,
                httpStatus: $response->status(),
                externalUrl: $url,
                rawPayload: json_encode(['count' => count($docs), 'docs' => array_slice($docs, 0, 5)], JSON_UNESCAPED_UNICODE) ?: '{}',
                entities: $entities,
                sourceType: 'open_api',
            );
        } catch (Throwable $e) {
            return ConnectorResult::failed('Error consultando Internet Archive: '.$e->getMessage(), null, $url);
        }
    }
}
