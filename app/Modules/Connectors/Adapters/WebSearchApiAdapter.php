<?php

declare(strict_types=1);

namespace App\Modules\Connectors\Adapters;

use App\Modules\Connectors\Contracts\SourceConnectorInterface;
use App\Modules\Connectors\DTOs\ConnectorRequest;
use App\Modules\Connectors\DTOs\ConnectorResult;
use App\Modules\Connectors\DTOs\EvidenceEntityDTO;
use App\Modules\Providers\Models\ApiProvider;
use App\Modules\Providers\Services\UrlSafetyValidator;
use App\Modules\Scoring\Services\SnippetIntelExtractor;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Unified adapter for real web search APIs:
 * - Firecrawl v2 (/v2/search)
 * - Serper.dev (/search + social dork + /images + Knowledge Graph, gl=ec, hl=es)
 * - Exa Neural (/search with highlights + dates + images)
 * - Tavily (/search with images + relevance score)
 * - SearXNG (self-hosted JSON API with language & time_range)
 *
 * Automatically runs SnippetIntelExtractor to detect emails, EC phones,
 * license plates and valid Modulo-10 cedulas inside public snippets.
 */
class WebSearchApiAdapter implements SourceConnectorInterface
{
    public function __construct(
        private readonly UrlSafetyValidator $urlValidator,
        private readonly SnippetIntelExtractor $intelExtractor,
    ) {}

    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return true;
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        if ($provider->requires_key && ! $provider->isConfigured()) {
            return ConnectorResult::failed("Proveedor {$provider->name} requiere API Key.");
        }

        $base = rtrim($provider->base_url, '/');

        try {
            $this->urlValidator->assertSafe($base, $provider->allow_local_host);

            return match ($provider->slug) {
                'firecrawl_search' => $this->queryFirecrawlV2($provider, $request, $base),
                'serper_search' => $this->querySerper($provider, $request, $base),
                'exa_search' => $this->queryExa($provider, $request, $base),
                'tavily_search' => $this->queryTavily($provider, $request, $base),
                'searxng_local' => $this->querySearxng($provider, $request, $base),
                default => $this->queryFallback($provider, $request, $base),
            };
        } catch (Throwable $e) {
            return ConnectorResult::failed("Error en {$provider->name}: ".$e->getMessage(), null, $base);
        }
    }

    private function queryExa(ApiProvider $provider, ConnectorRequest $request, string $base): ConnectorResult
    {
        $name = trim((string) ($request->plan['names'][0] ?? $request->queryText));
        $location = trim((string) ($request->plan['locations'][0] ?? 'Ecuador'));
        $query = $request->targetType === 'domain_username'
            ? (string) ($request->plan['domains'][0] ?? $request->plan['usernames'][0] ?? $name)
            : trim("{$name} {$location}");

        $numResults = max(3, min(10, (int) ($provider->config['num_results'] ?? 8)));
        $endpoint = "{$base}/search";

        $response = Http::timeout($provider->timeout_seconds)
            ->withHeaders([
                'x-api-key' => (string) $provider->api_key,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])
            ->post($endpoint, [
                'query' => $query,
                'type' => (string) ($provider->config['type'] ?? 'auto'),
                'numResults' => $numResults,
                'contents' => [
                    'highlights' => ['maxCharacters' => 400],
                ],
            ]);

        if (! $response->successful()) {
            return ConnectorResult::failed("Exa Neural respondió HTTP {$response->status()}.", $response->status(), $endpoint);
        }

        $items = (array) $response->json('results', []);
        $entities = [];

        foreach (array_slice($items, 0, $numResults) as $item) {
            if (! is_array($item) || empty($item['url'])) {
                continue;
            }
            $linkUrl = (string) $item['url'];
            $title = mb_substr(trim((string) ($item['title'] ?? $linkUrl)), 0, 180);
            $highlights = is_array($item['highlights'] ?? null) ? implode(' … ', $item['highlights']) : '';
            $snippet = mb_substr(trim($highlights ?: (string) ($item['text'] ?? '')), 0, 360);
            $platform = parse_url($linkUrl, PHP_URL_HOST) ?: 'Exa Neural';
            $category = $this->classifyUrl($linkUrl);

            $intel = $this->intelExtractor->extract($title.' '.$snippet);

            $links = [
                [
                    'category' => $category,
                    'platform' => $platform,
                    'url' => $linkUrl,
                    'title' => $title,
                    'snippet' => $snippet,
                    'http_status' => 200,
                ],
                ...$intel['links'],
            ];

            if (! empty($item['image']) && filter_var($item['image'], FILTER_VALIDATE_URL)) {
                $links[] = [
                    'category' => 'image',
                    'platform' => $platform,
                    'url' => (string) $item['image'],
                    'title' => 'Imagen: '.$title,
                    'snippet' => 'Imagen destacada recuperada por Exa Neural.',
                    'http_status' => 200,
                ];
            }

            $attrs = array_values(array_filter([
                ['key' => 'source_host', 'value' => $platform, 'confidence' => 0.88],
                ! empty($item['publishedDate']) ? ['key' => 'published_date', 'value' => substr((string) $item['publishedDate'], 0, 10), 'confidence' => 0.90] : null,
                ! empty($item['author']) ? ['key' => 'author', 'value' => mb_substr((string) $item['author'], 0, 100), 'confidence' => 0.85] : null,
                ...$intel['attributes'],
            ]));

            $entities[] = new EvidenceEntityDTO(
                type: $this->entityTypeFor($request->targetType, $linkUrl),
                canonicalName: $title,
                summary: $snippet !== '' ? $snippet : 'Coincidencia semántica encontrada por Exa Neural.',
                identifiers: $intel['identifiers'],
                attributes: $attrs,
                links: $links,
            );
        }

        return new ConnectorResult(
            success: true,
            httpStatus: $response->status(),
            externalUrl: $endpoint,
            rawPayload: json_encode(['query' => $query, 'results_count' => count($items), 'results' => array_slice($items, 0, $numResults)], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}',
            entities: $entities,
            sourceType: 'web_search',
        );
    }

    private function queryTavily(ApiProvider $provider, ConnectorRequest $request, string $base): ConnectorResult
    {
        $name = trim((string) ($request->plan['names'][0] ?? $request->queryText));
        $location = trim((string) ($request->plan['locations'][0] ?? 'Ecuador'));
        $query = $request->targetType === 'domain_username'
            ? (string) ($request->plan['domains'][0] ?? $request->plan['usernames'][0] ?? $name)
            : trim("{$name} {$location}");

        $maxResults = max(3, min(10, (int) ($provider->config['max_results'] ?? 8)));
        $endpoint = "{$base}/search";

        $response = Http::timeout($provider->timeout_seconds)
            ->withHeaders([
                'Authorization' => 'Bearer '.$provider->api_key,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])
            ->post($endpoint, [
                'query' => $query,
                'search_depth' => (string) ($provider->config['search_depth'] ?? 'basic'),
                'max_results' => $maxResults,
                'include_images' => (bool) ($provider->config['include_images'] ?? true),
                'include_answer' => false,
            ]);

        if (! $response->successful()) {
            return ConnectorResult::failed("Tavily respondió HTTP {$response->status()}.", $response->status(), $endpoint);
        }

        $items = (array) $response->json('results', []);
        $topImages = (array) $response->json('images', []);
        $entities = [];

        foreach (array_slice($items, 0, $maxResults) as $item) {
            if (! is_array($item) || empty($item['url'])) {
                continue;
            }
            $linkUrl = (string) $item['url'];
            $title = mb_substr(trim((string) ($item['title'] ?? $linkUrl)), 0, 180);
            $snippet = mb_substr(trim((string) ($item['content'] ?? '')), 0, 320);
            $platform = parse_url($linkUrl, PHP_URL_HOST) ?: 'Tavily';
            $category = $this->classifyUrl($linkUrl);

            $intel = $this->intelExtractor->extract($title.' '.$snippet);

            $attrs = array_values(array_filter([
                ['key' => 'source_host', 'value' => $platform, 'confidence' => 0.88],
                isset($item['score']) ? ['key' => 'tavily_relevance', 'value' => number_format(((float) $item['score']) * 100, 1).'%', 'confidence' => 0.85] : null,
                ...$intel['attributes'],
            ]));

            $entities[] = new EvidenceEntityDTO(
                type: $this->entityTypeFor($request->targetType, $linkUrl),
                canonicalName: $title,
                summary: $snippet !== '' ? $snippet : 'Resultado web filtrado por Tavily AI.',
                identifiers: $intel['identifiers'],
                attributes: $attrs,
                links: [
                    [
                        'category' => $category,
                        'platform' => $platform,
                        'url' => $linkUrl,
                        'title' => $title,
                        'snippet' => $snippet,
                        'http_status' => 200,
                    ],
                    ...$intel['links'],
                ],
            );
        }

        if (! empty($topImages)) {
            $imgLinks = [];
            foreach (array_slice($topImages, 0, 8) as $img) {
                $imgUrl = is_string($img) ? $img : (string) ($img['url'] ?? '');
                if ($imgUrl !== '' && filter_var($imgUrl, FILTER_VALIDATE_URL)) {
                    $imgLinks[] = [
                        'category' => 'image',
                        'platform' => 'Tavily Images',
                        'url' => $imgUrl,
                        'title' => 'Imagen pública relacionada',
                        'snippet' => 'Recuperada por Tavily AI.',
                        'http_status' => 200,
                    ];
                }
            }
            if (! empty($imgLinks)) {
                $entities[] = new EvidenceEntityDTO(
                    type: $request->targetType === 'company' ? 'company' : 'person',
                    canonicalName: $name.' — Imágenes (Tavily)',
                    summary: count($imgLinks).' imagen(es) pública(s) encontrada(s) vía Tavily.',
                    links: $imgLinks,
                );
            }
        }

        return new ConnectorResult(
            success: true,
            httpStatus: $response->status(),
            externalUrl: $endpoint,
            rawPayload: json_encode(['query' => $query, 'results_count' => count($items), 'images_count' => count($topImages)], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}',
            entities: $entities,
            sourceType: 'web_search',
        );
    }

    private function querySearxng(ApiProvider $provider, ConnectorRequest $request, string $base): ConnectorResult
    {
        $query = (string) ($request->plan['dorks'][0] ?? $request->queryText);
        $endpoint = "{$base}/search";

        $params = array_filter([
            'q' => $query,
            'format' => 'json',
            'language' => (string) ($provider->config['language'] ?? 'es'),
            'categories' => (string) ($provider->config['categories'] ?? 'general,images,social media'),
            'time_range' => $provider->config['time_range'] ?? null,
        ], fn ($v): bool => $v !== null && $v !== '');

        $response = Http::timeout($provider->timeout_seconds)
            ->withHeaders(['Accept' => 'application/json'])
            ->get($endpoint, $params);

        if ($response->status() === 403) {
            return ConnectorResult::failed('SearXNG devolvió HTTP 403: activa "json" en formats dentro de settings.yml.', 403, $endpoint);
        }

        if (! $response->successful()) {
            return ConnectorResult::failed("SearXNG respondió HTTP {$response->status()}.", $response->status(), $endpoint);
        }

        $items = (array) $response->json('results', []);
        $entities = [];

        foreach (array_slice($items, 0, 10) as $item) {
            if (! is_array($item) || empty($item['url'])) {
                continue;
            }
            $linkUrl = (string) $item['url'];
            $title = mb_substr(trim((string) ($item['title'] ?? $linkUrl)), 0, 180);
            $snippet = mb_substr(trim((string) ($item['content'] ?? '')), 0, 280);
            $platform = parse_url($linkUrl, PHP_URL_HOST) ?: 'SearXNG';
            $intel = $this->intelExtractor->extract($title.' '.$snippet);

            $links = [
                [
                    'category' => $this->classifyUrl($linkUrl),
                    'platform' => $platform,
                    'url' => $linkUrl,
                    'title' => $title,
                    'snippet' => $snippet,
                    'http_status' => 200,
                ],
                ...$intel['links'],
            ];

            $thumb = (string) ($item['thumbnail'] ?? $item['img_src'] ?? '');
            if ($thumb !== '' && filter_var($thumb, FILTER_VALIDATE_URL)) {
                $links[] = [
                    'category' => 'image',
                    'platform' => $platform,
                    'url' => $thumb,
                    'title' => 'Imagen: '.$title,
                    'snippet' => 'Miniatura pública de SearXNG.',
                    'http_status' => 200,
                ];
            }

            $entities[] = new EvidenceEntityDTO(
                type: $this->entityTypeFor($request->targetType, $linkUrl),
                canonicalName: $title,
                summary: $snippet !== '' ? $snippet : 'Resultado metabuscador SearXNG.',
                identifiers: $intel['identifiers'],
                attributes: [
                    ['key' => 'source_host', 'value' => $platform, 'confidence' => 0.80],
                    ...$intel['attributes'],
                ],
                links: $links,
            );
        }

        return new ConnectorResult(true, 200, $endpoint, json_encode(['query' => $query, 'results_count' => count($items)], JSON_UNESCAPED_UNICODE) ?: '{}', $entities, null, 'web_search');
    }

    private function queryFirecrawlV2(ApiProvider $provider, ConnectorRequest $request, string $base): ConnectorResult
    {
        $name = trim((string) ($request->plan['names'][0] ?? $request->queryText));
        $location = trim((string) ($request->plan['locations'][0] ?? 'Ecuador'));
        $query = $request->targetType === 'domain_username'
            ? (string) ($request->plan['domains'][0] ?? $request->plan['usernames'][0] ?? $name)
            : trim("{$name} {$location}");

        $limit = max(3, min(10, (int) ($provider->config['limit'] ?? 6)));
        $endpoint = "{$base}/v2/search";

        $response = Http::timeout(max(15, $provider->timeout_seconds))
            ->withHeaders([
                'Authorization' => 'Bearer '.$provider->api_key,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])
            ->post($endpoint, [
                'query' => $query,
                'limit' => $limit,
            ]);

        if (! $response->successful()) {
            return ConnectorResult::failed("Firecrawl v2 respondió HTTP {$response->status()}.", $response->status(), $endpoint);
        }

        $data = (array) $response->json('data', []);
        $webItems = isset($data['web']) && is_array($data['web'])
            ? $data['web']
            : (array_is_list($data) ? $data : []);
        $imageItems = is_array($data['images'] ?? null) ? $data['images'] : [];
        $newsItems = is_array($data['news'] ?? null) ? $data['news'] : [];

        $entities = [];

        foreach (array_slice($webItems, 0, $limit) as $item) {
            if (! is_array($item) || empty($item['url'])) {
                continue;
            }
            $linkUrl = (string) $item['url'];
            $title = mb_substr(trim((string) ($item['title'] ?? $linkUrl)), 0, 180);
            $rawDesc = (string) ($item['description'] ?? $item['markdown'] ?? '');
            $cleanDesc = mb_substr(trim(preg_replace('/!\[[^\]]*\]\([^)]+\)|[#*_`|]+/', ' ', $rawDesc) ?? $rawDesc), 0, 300);
            $platform = parse_url($linkUrl, PHP_URL_HOST) ?: 'Firecrawl';
            $category = $this->classifyUrl($linkUrl);

            $intel = $this->intelExtractor->extract($title.' '.$cleanDesc);

            $links = [
                [
                    'category' => $category,
                    'platform' => $platform,
                    'url' => $linkUrl,
                    'title' => $title,
                    'snippet' => $cleanDesc,
                    'http_status' => 200,
                ],
                ...$intel['links'],
            ];

            if (preg_match_all('/!\[[^\]]*\]\((https?:\/\/[^\s\)]+)\)/i', $rawDesc, $imgMatches)) {
                foreach (array_slice(array_unique($imgMatches[1]), 0, 2) as $imgUrl) {
                    if (filter_var($imgUrl, FILTER_VALIDATE_URL)) {
                        $links[] = [
                            'category' => 'image',
                            'platform' => $platform,
                            'url' => $imgUrl,
                            'title' => 'Imagen: '.$title,
                            'snippet' => 'Imagen pública extraída por Firecrawl v2.',
                            'http_status' => 200,
                        ];
                    }
                }
            }

            $entities[] = new EvidenceEntityDTO(
                type: $this->entityTypeFor($request->targetType, $linkUrl),
                canonicalName: $title,
                summary: $cleanDesc !== '' ? $cleanDesc : 'Resultado web real encontrado por Firecrawl v2.',
                identifiers: $intel['identifiers'],
                attributes: array_values(array_filter([
                    ['key' => 'source_host', 'value' => $platform, 'confidence' => 0.88],
                    ['key' => 'result_category', 'value' => $category, 'confidence' => 0.85],
                    ! empty($item['position']) ? ['key' => 'rank_position', 'value' => '#'.$item['position'], 'confidence' => 0.90] : null,
                    ...$intel['attributes'],
                ])),
                links: $links,
            );
        }

        foreach (array_slice($newsItems, 0, 4) as $news) {
            if (! is_array($news) || empty($news['url'])) {
                continue;
            }
            $nUrl = (string) $news['url'];
            $nTitle = mb_substr(trim((string) ($news['title'] ?? $nUrl)), 0, 180);
            $nSnippet = mb_substr(trim((string) ($news['snippet'] ?? '')), 0, 260);
            $entities[] = new EvidenceEntityDTO(
                type: $request->targetType === 'company' ? 'company' : 'person',
                canonicalName: $nTitle,
                summary: $nSnippet ?: 'Noticia pública indexada por Firecrawl v2.',
                attributes: array_values(array_filter([
                    ! empty($news['date']) ? ['key' => 'date', 'value' => (string) $news['date'], 'confidence' => 0.90] : null,
                    ['key' => 'source_host', 'value' => parse_url($nUrl, PHP_URL_HOST) ?: 'News', 'confidence' => 0.88],
                ])),
                links: [
                    [
                        'category' => 'news',
                        'platform' => parse_url($nUrl, PHP_URL_HOST) ?: 'News',
                        'url' => $nUrl,
                        'title' => $nTitle,
                        'snippet' => $nSnippet,
                        'http_status' => 200,
                    ],
                ],
            );
        }

        if (! empty($imageItems)) {
            $imgLinks = [];
            foreach (array_slice($imageItems, 0, 6) as $img) {
                $imgUrl = (string) ($img['imageUrl'] ?? $img['url'] ?? '');
                if ($imgUrl !== '' && filter_var($imgUrl, FILTER_VALIDATE_URL)) {
                    $imgLinks[] = [
                        'category' => 'image',
                        'platform' => 'Firecrawl Images',
                        'url' => $imgUrl,
                        'title' => mb_substr((string) ($img['title'] ?? 'Imagen pública'), 0, 150),
                        'snippet' => (string) ($img['url'] ?? ''),
                        'http_status' => 200,
                    ];
                }
            }
            if (! empty($imgLinks)) {
                $entities[] = new EvidenceEntityDTO(
                    type: $request->targetType === 'company' ? 'company' : 'person',
                    canonicalName: $name.' — Imágenes (Firecrawl)',
                    summary: count($imgLinks).' imagen(es) pública(s) encontrada(s) por Firecrawl v2.',
                    links: $imgLinks,
                );
            }
        }

        return new ConnectorResult(
            success: true,
            httpStatus: $response->status(),
            externalUrl: $endpoint,
            rawPayload: json_encode([
                'query' => $query,
                'web_count' => count($webItems),
                'news_count' => count($newsItems),
                'images_count' => count($imageItems),
                'web' => array_slice($webItems, 0, $limit),
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}',
            entities: $entities,
            sourceType: 'web_search',
        );
    }

    private function querySerper(ApiProvider $provider, ConnectorRequest $request, string $base): ConnectorResult
    {
        $headers = [
            'X-API-KEY' => (string) $provider->api_key,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];

        $name = trim((string) ($request->plan['names'][0] ?? $request->queryText));
        $location = trim((string) ($request->plan['locations'][0] ?? 'Ecuador'));
        $primaryQuery = $request->targetType === 'domain_username'
            ? (string) ($request->plan['domains'][0] ?? $request->plan['usernames'][0] ?? $name)
            : trim("{$name} {$location}");

        $includeSocial = (bool) ($provider->config['include_social_dork'] ?? true);
        $includeImages = (bool) ($provider->config['include_images'] ?? true);

        $searchEndpoint = "{$base}/search";
        $response = Http::timeout($provider->timeout_seconds)
            ->withHeaders($headers)
            ->post($searchEndpoint, [
                'q' => $primaryQuery,
                'gl' => 'ec',
                'hl' => 'es',
                'num' => 10,
            ]);

        if (! $response->successful()) {
            return ConnectorResult::failed("Serper.dev respondió HTTP {$response->status()}.", $response->status(), $searchEndpoint);
        }

        $entities = [];
        $organic = (array) $response->json('organic', []);
        $kg = $response->json('knowledgeGraph');

        if (is_array($kg) && ! empty($kg['title'])) {
            $kgAttrs = [];
            foreach ((array) ($kg['attributes'] ?? []) as $k => $v) {
                $kgAttrs[] = ['key' => (string) $k, 'value' => is_scalar($v) ? (string) $v : (json_encode($v) ?: ''), 'confidence' => 0.95];
            }
            if (! empty($kg['type'])) {
                $kgAttrs[] = ['key' => 'category', 'value' => (string) $kg['type'], 'confidence' => 0.95];
            }
            $kgLinks = [];
            if (! empty($kg['website'])) {
                $kgLinks[] = [
                    'category' => 'official_record',
                    'platform' => 'Sitio Oficial (KG)',
                    'url' => (string) $kg['website'],
                    'title' => 'Sitio oficial: '.$kg['title'],
                    'snippet' => (string) ($kg['description'] ?? ''),
                    'http_status' => 200,
                ];
            }
            if (! empty($kg['imageUrl']) && filter_var($kg['imageUrl'], FILTER_VALIDATE_URL)) {
                $kgLinks[] = [
                    'category' => 'image',
                    'platform' => 'Google Knowledge Graph',
                    'url' => (string) $kg['imageUrl'],
                    'title' => 'Foto: '.$kg['title'],
                    'snippet' => (string) ($kg['description'] ?? ''),
                    'http_status' => 200,
                ];
            }

            $entities[] = new EvidenceEntityDTO(
                type: $request->targetType === 'company' ? 'company' : 'person',
                canonicalName: (string) $kg['title'],
                summary: (string) ($kg['description'] ?? 'Entidad destacada en Google Knowledge Graph.'),
                attributes: $kgAttrs,
                links: $kgLinks,
            );
        }

        $this->appendSerperOrganicEntities($entities, array_values($organic), $request->targetType, 'Google / Serper EC');

        $socialCount = 0;
        if ($includeSocial && $request->targetType !== 'domain_username' && $name !== '') {
            $socialQuery = "\"{$name}\" (site:facebook.com OR site:instagram.com OR site:tiktok.com OR site:linkedin.com OR site:youtube.com OR site:x.com)";
            $socialRes = Http::timeout($provider->timeout_seconds)
                ->withHeaders($headers)
                ->post($searchEndpoint, [
                    'q' => $socialQuery,
                    'gl' => 'ec',
                    'hl' => 'es',
                    'num' => 8,
                ]);
            if ($socialRes->successful()) {
                $socialOrganic = (array) $socialRes->json('organic', []);
                $socialCount = count($socialOrganic);
                $this->appendSerperOrganicEntities($entities, array_values($socialOrganic), $request->targetType, 'Redes / Serper Dork');
            }
        }

        $imageLinks = [];
        if ($includeImages && $primaryQuery !== '') {
            $imgRes = Http::timeout($provider->timeout_seconds)
                ->withHeaders($headers)
                ->post("{$base}/images", [
                    'q' => $primaryQuery,
                    'gl' => 'ec',
                    'hl' => 'es',
                    'num' => 8,
                ]);
            if ($imgRes->successful()) {
                foreach (array_slice((array) $imgRes->json('images', []), 0, 8) as $img) {
                    $imgUrl = (string) ($img['imageUrl'] ?? $img['thumbnailUrl'] ?? '');
                    if ($imgUrl === '' || ! filter_var($imgUrl, FILTER_VALIDATE_URL)) {
                        continue;
                    }
                    $imageLinks[] = [
                        'category' => 'image',
                        'platform' => (string) ($img['source'] ?? 'Google Images'),
                        'url' => $imgUrl,
                        'title' => mb_substr((string) ($img['title'] ?? 'Fotografía pública'), 0, 160),
                        'snippet' => 'Página origen: '.(string) ($img['link'] ?? ''),
                        'http_status' => 200,
                    ];
                }
                if (! empty($imageLinks)) {
                    $entities[] = new EvidenceEntityDTO(
                        type: $request->targetType === 'company' ? 'company' : 'person',
                        canonicalName: $name.' — Fotografías Google (Serper)',
                        summary: count($imageLinks).' fotografía(s) / imagen(es) pública(s) encontrada(s) en Google Images.',
                        attributes: [['key' => 'google_images_found', 'value' => (string) count($imageLinks), 'confidence' => 0.85]],
                        links: $imageLinks,
                    );
                }
            }
        }

        return new ConnectorResult(
            success: true,
            httpStatus: $response->status(),
            externalUrl: $searchEndpoint,
            rawPayload: json_encode([
                'query' => $primaryQuery,
                'organic_count' => count($organic),
                'social_count' => $socialCount,
                'images_count' => count($imageLinks),
                'organic' => array_slice($organic, 0, 10),
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}',
            entities: $entities,
            sourceType: 'web_search',
        );
    }

    /**
     * @param  list<EvidenceEntityDTO>  $entities
     * @param  list<mixed>  $items
     */
    private function appendSerperOrganicEntities(array &$entities, array $items, string $targetType, string $originLabel): void
    {
        foreach (array_slice($items, 0, 10) as $item) {
            if (! is_array($item) || empty($item['link'])) {
                continue;
            }
            $linkUrl = (string) $item['link'];
            $title = mb_substr(trim((string) ($item['title'] ?? $linkUrl)), 0, 180);
            $snippet = mb_substr(trim((string) ($item['snippet'] ?? '')), 0, 280);
            $platform = parse_url($linkUrl, PHP_URL_HOST) ?: $originLabel;
            $category = $this->classifyUrl($linkUrl);

            $intel = $this->intelExtractor->extract($title.' '.$snippet);

            $attrs = [
                ['key' => 'source_host', 'value' => $platform, 'confidence' => 0.90],
                ['key' => 'origin', 'value' => $originLabel, 'confidence' => 0.90],
                ...$intel['attributes'],
            ];
            if (! empty($item['date'])) {
                $attrs[] = ['key' => 'date', 'value' => (string) $item['date'], 'confidence' => 0.90];
            }

            $links = [
                [
                    'category' => $category,
                    'platform' => $platform,
                    'url' => $linkUrl,
                    'title' => $title,
                    'snippet' => $snippet,
                    'http_status' => 200,
                ],
                ...$intel['links'],
            ];

            if (! empty($item['imageUrl']) && filter_var($item['imageUrl'], FILTER_VALIDATE_URL)) {
                $links[] = [
                    'category' => 'image',
                    'platform' => $platform,
                    'url' => (string) $item['imageUrl'],
                    'title' => 'Imagen: '.$title,
                    'snippet' => $snippet,
                    'http_status' => 200,
                ];
            }

            $entities[] = new EvidenceEntityDTO(
                type: $this->entityTypeFor($targetType, $linkUrl),
                canonicalName: $title,
                summary: $snippet !== '' ? $snippet : "Coincidencia real indexada vía {$originLabel}.",
                identifiers: $intel['identifiers'],
                attributes: $attrs,
                links: $links,
            );
        }
    }

    private function queryFallback(ApiProvider $provider, ConnectorRequest $request, string $base): ConnectorResult
    {
        $query = $request->plan['dorks'][0] ?? $request->queryText;
        $options = $provider->authRequestOptions();
        $response = Http::timeout($provider->timeout_seconds)
            ->withHeaders($options['headers'])
            ->get($base, [...$options['query'], 'q' => $query]);

        if (! $response->successful()) {
            return ConnectorResult::failed("{$provider->name} respondió HTTP {$response->status()}.", $response->status(), $base);
        }

        return new ConnectorResult(true, $response->status(), $base, mb_substr($response->body(), 0, 20000), [], null, 'web_search');
    }

    private function classifyUrl(string $url): string
    {
        $lower = strtolower($url);

        return match (true) {
            str_contains($lower, '.pdf') => 'document_pdf',
            str_contains($lower, 'youtube.com') || str_contains($lower, 'tiktok.com') || str_contains($lower, 'vimeo.com') => 'video',
            str_contains($lower, 'github.com') || str_contains($lower, 'gitlab.com') => 'code_repo',
            str_contains($lower, 'linkedin.com') || str_contains($lower, 'instagram.com') || str_contains($lower, 'facebook.com') || str_contains($lower, 'x.com') || str_contains($lower, 'twitter.com') => 'social_profile',
            str_contains($lower, 'gob.ec') => 'official_record',
            default => 'news',
        };
    }

    private function entityTypeFor(string $targetType, string $url): string
    {
        $category = $this->classifyUrl($url);
        if ($category === 'social_profile' || $category === 'code_repo') {
            return 'account';
        }

        return $targetType === 'company' ? 'company' : ($targetType === 'domain_username' ? 'domain' : 'person');
    }
}
