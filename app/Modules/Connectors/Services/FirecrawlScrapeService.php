<?php

declare(strict_types=1);

namespace App\Modules\Connectors\Services;

use App\Modules\Investigations\Models\RawEvidence;
use App\Modules\Providers\Models\ApiProvider;
use App\Modules\Providers\Services\UrlSafetyValidator;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * On-demand Firecrawl v2 /scrape extractor.
 * Pulls clean Markdown + emails/phones/images from a single verifiable URL and caches it in raw_evidences.
 */
class FirecrawlScrapeService
{
    public function __construct(private readonly UrlSafetyValidator $urlValidator) {}

    /**
     * @return array{ok: bool, cached: bool, markdown: string, emails: list<string>, phones: list<string>, error: ?string}
     */
    public function scrape(string $url, int $workspaceId): array
    {
        if (! $this->urlValidator->isSafe($url, false)) {
            return ['ok' => false, 'cached' => false, 'markdown' => '', 'emails' => [], 'phones' => [], 'error' => 'URL no permitida por protección SSRF.'];
        }

        $provider = ApiProvider::visibleToWorkspace($workspaceId)
            ->where('slug', 'firecrawl_search')
            ->where('is_active', true)
            ->first();

        if (! $provider || ! $provider->hasSecret()) {
            return ['ok' => false, 'cached' => false, 'markdown' => '', 'emails' => [], 'phones' => [], 'error' => 'Configura tu API Key de Firecrawl en Proveedores y APIs.'];
        }

        $cacheKey = RawEvidence::makeCacheKey('firecrawl_scrape_v2', $url);
        $cached = RawEvidence::forWorkspace($workspaceId)
            ->where('cache_key', $cacheKey)
            ->where('expires_at', '>', now())
            ->latest('retrieved_at')
            ->first();

        if ($cached) {
            return $this->extractResult($cached->raw_payload, true);
        }

        try {
            $endpoint = rtrim($provider->base_url, '/').'/v2/scrape';
            $response = Http::timeout(max(20, $provider->timeout_seconds))
                ->withoutRedirecting()
                ->withHeaders([
                    'Authorization' => 'Bearer '.$provider->api_key,
                    'Content-Type' => 'application/json',
                ])
                ->post($endpoint, [
                    'url' => $url,
                    'formats' => ['markdown'],
                ]);

            if (! $response->successful()) {
                return ['ok' => false, 'cached' => false, 'markdown' => '', 'emails' => [], 'phones' => [], 'error' => "Firecrawl /v2/scrape respondió HTTP {$response->status()}."];
            }

            $markdown = (string) data_get($response->json(), 'data.markdown', '');
            $payload = json_encode(['url' => $url, 'markdown' => mb_substr($markdown, 0, 12000)], JSON_UNESCAPED_UNICODE) ?: '{}';

            RawEvidence::create([
                'workspace_id' => $workspaceId,
                'source_name' => 'Firecrawl v2 Scrape',
                'source_type' => 'web_search',
                'cache_key' => $cacheKey,
                'external_url' => $url,
                'http_status' => $response->status(),
                'payload_hash' => hash('sha256', $payload),
                'raw_payload' => $payload,
                'retrieved_at' => now(),
                'expires_at' => now()->addHours(48),
            ]);

            return $this->extractResult($payload, false);
        } catch (Throwable $e) {
            return ['ok' => false, 'cached' => false, 'markdown' => '', 'emails' => [], 'phones' => [], 'error' => $e->getMessage()];
        }
    }

    /**
     * @return array{ok: bool, cached: bool, markdown: string, emails: list<string>, phones: list<string>, error: ?string}
     */
    private function extractResult(string $payload, bool $cached): array
    {
        $decoded = json_decode($payload, true) ?: [];
        $md = (string) ($decoded['markdown'] ?? '');

        $emails = [];
        if (preg_match_all('/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/', $md, $m)) {
            $emails = array_values(array_unique(array_slice($m[0], 0, 10)));
        }

        $phones = [];
        if (preg_match_all('/(?:\+?593[\s\-]?|0)9\d[\s\-]?\d{3}[\s\-]?\d{4}/', $md, $m)) {
            $phones = array_values(array_unique(array_slice($m[0], 0, 10)));
        }

        return [
            'ok' => true,
            'cached' => $cached,
            'markdown' => mb_substr($md, 0, 3500),
            'emails' => $emails,
            'phones' => $phones,
            'error' => null,
        ];
    }
}
