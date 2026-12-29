<?php

declare(strict_types=1);

namespace App\Modules\Providers\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Providers\Enums\ConnectorType;
use App\Modules\Providers\Models\ApiProvider;
use App\Modules\Providers\Services\UrlSafetyValidator;
use Illuminate\Support\Facades\Http;
use Throwable;

class TestProviderConnectionAction
{
    public function __construct(
        private readonly UrlSafetyValidator $urlValidator,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array{status: string, latency_ms: int, http_status: ?int, message: string}
     */
    public function execute(ApiProvider $provider): array
    {
        $started = hrtime(true);

        if ($provider->connector_type === ConnectorType::Sandbox) {
            return $this->record($provider, 'ok', 2, 200, 'Sandbox local listo (desactivado por defecto para priorizar datos reales).');
        }

        if ($provider->connector_type === ConnectorType::Internal) {
            return $this->record($provider, 'ok', 1, 200, 'Módulo interno operativo.');
        }

        if ($provider->requires_key && ! $provider->isConfigured()) {
            return $this->record($provider, 'unauthorized', 0, null, 'Falta configurar la API Key para este proveedor.');
        }

        $targetUrl = $provider->health_endpoint ?: $provider->base_url;

        try {
            $this->urlValidator->assertSafe($targetUrl, $provider->allow_local_host);

            $options = $provider->authRequestOptions();
            $request = Http::timeout(min(10, max(3, $provider->timeout_seconds)))
                ->withoutRedirecting()
                ->withHeaders($options['headers']);

            if ($provider->slug === 'gemini_ai' && filled($provider->api_key)) {
                // Actually verify generateContent so retired models are caught immediately!
                $model = (string) ($provider->config['model'] ?? config('yunchosint.default_gemini_model', 'gemini-3.5-flash-lite'));
                $response = $request->post(
                    rtrim($provider->base_url, '/')."/v1beta/models/{$model}:generateContent?key=".$provider->api_key,
                    ['contents' => [['parts' => [['text' => 'OK']]]]]
                );
            } elseif ($provider->slug === 'firecrawl_search' && filled($provider->api_key)) {
                $response = Http::timeout(min(15, max(5, $provider->timeout_seconds)))
                    ->withHeaders([
                        'Authorization' => 'Bearer '.$provider->api_key,
                        'Content-Type' => 'application/json',
                        'Accept' => 'application/json',
                    ])->post(rtrim($provider->base_url, '/').'/v2/search', [
                        'query' => 'ecuador',
                        'limit' => 1,
                    ]);
            } elseif ($provider->slug === 'serper_search' && filled($provider->api_key)) {
                $response = Http::timeout(min(15, max(5, $provider->timeout_seconds)))
                    ->withHeaders([
                        'X-API-KEY' => (string) $provider->api_key,
                        'Content-Type' => 'application/json',
                        'Accept' => 'application/json',
                    ])->post(rtrim($provider->base_url, '/').'/search', [
                        'q' => 'ecuador',
                        'gl' => 'ec',
                        'hl' => 'es',
                        'num' => 1,
                    ]);
            } elseif ($provider->slug === 'exa_search' && filled($provider->api_key)) {
                $response = Http::timeout(min(15, max(5, $provider->timeout_seconds)))
                    ->withHeaders([
                        'x-api-key' => (string) $provider->api_key,
                        'Content-Type' => 'application/json',
                        'Accept' => 'application/json',
                    ])->post(rtrim($provider->base_url, '/').'/search', [
                        'query' => 'ecuador',
                        'type' => 'auto',
                        'numResults' => 1,
                    ]);
            } elseif ($provider->slug === 'tavily_search' && filled($provider->api_key)) {
                $response = Http::timeout(min(15, max(5, $provider->timeout_seconds)))
                    ->withHeaders([
                        'Authorization' => 'Bearer '.$provider->api_key,
                        'Content-Type' => 'application/json',
                        'Accept' => 'application/json',
                    ])->post(rtrim($provider->base_url, '/').'/search', [
                        'query' => 'ecuador',
                        'search_depth' => 'basic',
                        'max_results' => 1,
                    ]);
            } else {
                $response = empty($options['query'])
                    ? $request->get($targetUrl)
                    : $request->get($targetUrl, $options['query']);
            }

            $latencyMs = (int) round((hrtime(true) - $started) / 1_000_000);
            $httpStatus = $response->status();

            if ($response->successful() || in_array($httpStatus, [301, 302, 405], true)) {
                return $this->record($provider, 'ok', $latencyMs, $httpStatus, "Conexión exitosa (HTTP {$httpStatus}).");
            }

            if ($provider->slug === 'gemini_ai' && $httpStatus === 404) {
                $err = mb_substr((string) $response->json('error.message', 'Modelo no disponible'), 0, 180);

                return $this->record($provider, 'error', $latencyMs, $httpStatus, "Modelo Gemini no disponible: {$err}");
            }

            if (in_array($httpStatus, [401, 403], true)) {
                return $this->record($provider, 'unauthorized', $latencyMs, $httpStatus, "Autenticación rechazada o acceso restringido (HTTP {$httpStatus}).");
            }

            if ($httpStatus === 429) {
                return $this->record($provider, 'rate_limited', $latencyMs, $httpStatus, 'Límite de peticiones alcanzado (HTTP 429).');
            }

            return $this->record($provider, 'error', $latencyMs, $httpStatus, "Respuesta inesperada del servidor (HTTP {$httpStatus}).");
        } catch (Throwable $e) {
            $latencyMs = (int) round((hrtime(true) - $started) / 1_000_000);

            return $this->record($provider, 'error', $latencyMs, null, mb_substr($e->getMessage(), 0, 240));
        }
    }

    /**
     * @return array{status: string, latency_ms: int, http_status: ?int, message: string}
     */
    private function record(ApiProvider $provider, string $status, int $latencyMs, ?int $httpStatus, string $message): array
    {
        $provider->forceFill([
            'last_status' => $status,
            'last_latency_ms' => $latencyMs,
            'last_error' => $status === 'ok' ? null : $message,
            'last_checked_at' => now(),
        ])->save();

        $this->auditLogger->log('provider.tested', $provider, [
            'provider_slug' => $provider->slug,
            'status' => $status,
            'http_status' => $httpStatus,
            'latency_ms' => $latencyMs,
        ]);

        return [
            'status' => $status,
            'latency_ms' => $latencyMs,
            'http_status' => $httpStatus,
            'message' => $message,
        ];
    }
}
