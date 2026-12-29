<?php

declare(strict_types=1);

namespace App\Modules\AI\Services;

use App\Modules\AI\Models\AiUsageLog;
use App\Modules\Providers\Models\ApiProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Google Gemini REST client with:
 * - Senior OSINT & Cybersecurity Analyst system_instruction (anti-hallucination)
 * - MCP-style token compaction (McpContextCompactor)
 * - Live usageMetadata tracking in ai_usage_logs
 * - Structured Outputs (JSON Schema) + multimodal image/plate scanning
 */
class GeminiClient
{
    private const SYSTEM_ROLE_PLANNER = <<<'ROLE'
Eres un Analista Senior de Ciberseguridad e Inteligencia de Fuentes Abiertas (OSINT) especializado en Ecuador.
Reglas estrictas anti-alucinación:
1. Extrae ÚNICAMENTE entidades, nombres, edades, ubicaciones, placas, teléfonos, correos, dominios y usuarios explícitamente presentes en la consulta o visibles en la imagen adjunta.
2. PROHIBIDO inventar cédulas, RUCs, direcciones, familiares, cuentas o URLs privadas.
3. Si un campo no aparece en la entrada, devuélvelo como array vacío [] o null.
4. Genera dorks precisos y éticos orientados a fuentes abiertas legítimas (Yandex, Google, redes públicas, PDFs, registros abiertos).
5. Responde estrictamente en formato JSON válido conforme al esquema proporcionado.
ROLE;

    private const SYSTEM_ROLE_SYNTHESIZER = <<<'ROLE'
Eres un Analista Senior de Ciberseguridad e Inteligencia de Fuentes Abiertas (OSINT) redactando un informe para una persona no técnica.
Reglas estrictas anti-alucinación:
1. Basa cada afirmación EXCLUSIVAMENTE en los datos del sobre JSON compactado (mcp_schema).
2. NO inventes porcentajes, hechos, direcciones, teléfonos, parentescos ni resultados que no estén presentes.
3. Respeta exactamente los puntajes determinísticos calculados (s=score_pct).
4. Escribe en español claro, directo y comprensible para cualquier persona; primero explica qué se encontró y cuál es la mejor coincidencia, luego aclara qué datos requieren verificación manual.
5. Si no hay evidencia suficiente, dilo explícitamente con honestidad.
ROLE;

    public function __construct(
        private readonly DeterministicQueryPlanner $fallbackPlanner,
        private readonly McpContextCompactor $compactor,
    ) {}

    /**
     * Call 1: Parse free-text input (+ optional image/plate scan) into a structured OSINT search plan.
     *
     * @return array<string, mixed>
     */
    public function buildSearchPlan(
        string $rawInput,
        string $requestedType,
        ?ApiProvider $provider = null,
        ?string $imagePath = null,
        ?int $workspaceId = null,
        ?int $investigationId = null,
    ): array {
        $fallback = $this->fallbackPlanner->plan($rawInput, $requestedType);

        if (! $provider || ! $provider->is_active || ! filled($provider->api_key)) {
            return $fallback;
        }

        $model = (string) ($provider->config['model'] ?? config('yunchosint.default_gemini_model', 'gemini-3.5-flash-lite'));
        $endpoint = rtrim($provider->base_url, '/')."/v1beta/models/{$model}:generateContent";

        $compacted = $this->compactor->compactInput($rawInput, 600);
        $userPrompt = "type={$requestedType}|q={$compacted['text']}\n"
            .'Si hay imagen adjunta, lee texto visible (placas, nombres, logos, carteles) y resume el contexto visual en image_notes.';

        $parts = [['text' => $userPrompt]];

        if ($imagePath && Storage::disk('local')->exists($imagePath)) {
            $mime = Storage::disk('local')->mimeType($imagePath) ?: 'image/jpeg';
            if (str_starts_with($mime, 'image/')) {
                $parts[] = [
                    'inline_data' => [
                        'mime_type' => $mime,
                        'data' => base64_encode((string) Storage::disk('local')->get($imagePath)),
                    ],
                ];
            }
        }

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'target_type' => ['type' => 'STRING', 'enum' => ['person', 'company', 'domain_username']],
                'names' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'age' => ['type' => 'INTEGER', 'nullable' => true],
                'locations' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'keywords' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'identifiers' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'license_plates' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'phones' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'emails' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'domains' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'usernames' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'dorks' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'image_notes' => ['type' => 'STRING', 'nullable' => true],
            ],
            'required' => ['target_type', 'names', 'locations', 'keywords', 'domains', 'usernames', 'dorks'],
        ];

        $started = hrtime(true);

        try {
            $response = Http::timeout(max(12, $provider->timeout_seconds))
                ->post($endpoint.'?key='.$provider->api_key, [
                    'system_instruction' => ['parts' => [['text' => self::SYSTEM_ROLE_PLANNER]]],
                    'contents' => [['parts' => $parts]],
                    'generationConfig' => [
                        'temperature' => 0.05,
                        'responseMimeType' => 'application/json',
                        'responseSchema' => $schema,
                    ],
                ]);

            $durationMs = (int) round((hrtime(true) - $started) / 1_000_000);
            $this->recordUsage(
                $provider,
                $model,
                'plan',
                $response->json('usageMetadata'),
                $compacted['saved_tokens'],
                $response->status(),
                $durationMs,
                $workspaceId,
                $investigationId,
            );

            if (! $response->successful()) {
                Log::warning('Gemini plan call failed', [
                    'status' => $response->status(),
                    'model' => $model,
                    'error' => mb_substr((string) $response->json('error.message', ''), 0, 200),
                ]);

                return $fallback;
            }

            $text = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
            $decoded = json_decode($text, true);
            if (! is_array($decoded)) {
                return $fallback;
            }

            $mergedPlates = array_values(array_unique(array_merge($decoded['license_plates'] ?? [], $fallback['license_plates'] ?? [])));
            $mergedPhones = array_values(array_unique(array_merge($decoded['phones'] ?? [], $fallback['phones'] ?? [])));
            $mergedEmails = array_values(array_unique(array_merge($decoded['emails'] ?? [], $fallback['emails'] ?? [])));

            return [
                ...$fallback,
                ...$decoded,
                'target_type' => $requestedType !== 'auto' ? $requestedType : ($decoded['target_type'] ?? $fallback['target_type']),
                'names' => array_values(array_unique(array_merge($decoded['names'] ?? [], $fallback['names']))),
                'locations' => array_values(array_unique(array_merge($decoded['locations'] ?? [], $fallback['locations']))),
                'keywords' => array_values(array_unique(array_merge($decoded['keywords'] ?? [], $fallback['keywords']))),
                'identifiers' => array_values(array_unique(array_merge(
                    $decoded['identifiers'] ?? [],
                    $fallback['identifiers'] ?? [],
                    $mergedPlates,
                    $mergedPhones,
                    $mergedEmails,
                ))),
                'license_plates' => $mergedPlates,
                'phones' => $mergedPhones,
                'emails' => $mergedEmails,
                'domains' => array_values(array_unique(array_merge($decoded['domains'] ?? [], $fallback['domains']))),
                'usernames' => array_values(array_unique(array_merge($decoded['usernames'] ?? [], $fallback['usernames']))),
                'dorks' => array_values(array_unique(array_merge($decoded['dorks'] ?? [], $fallback['dorks'] ?? []))),
                'search_terms' => array_values(array_unique(array_filter([
                    $decoded['names'][0] ?? null,
                    ...($decoded['domains'] ?? []),
                    ...($decoded['usernames'] ?? []),
                    ...$mergedPlates,
                    ...($fallback['search_terms'] ?? []),
                ]))),
                'planner' => 'gemini_ai:'.$model,
            ];
        } catch (Throwable $e) {
            Log::warning('Gemini plan exception', ['message' => $e->getMessage()]);

            return $fallback;
        }
    }

    /**
     * Call 2: Produce a clear, plain-Spanish executive summary grounded strictly on compacted MCP evidence.
     *
     * @param  list<array<string, mixed>>  $candidateSummaries
     */
    public function synthesizeSummary(
        string $rawInput,
        array $candidateSummaries,
        ?ApiProvider $provider = null,
        ?int $workspaceId = null,
        ?int $investigationId = null,
    ): string {
        $deterministic = $this->buildDeterministicSummary($candidateSummaries);

        if (! $provider || ! $provider->is_active || ! filled($provider->api_key) || empty($candidateSummaries)) {
            return $deterministic;
        }

        $model = (string) ($provider->config['model'] ?? config('yunchosint.default_gemini_model', 'gemini-3.5-flash-lite'));
        $endpoint = rtrim($provider->base_url, '/')."/v1beta/models/{$model}:generateContent";

        $compactedInput = $this->compactor->compactInput($rawInput, 300);
        $compactedCands = $this->compactor->compactCandidates($candidateSummaries, 8);
        $savedTokens = $compactedInput['saved_tokens'] + $compactedCands['saved_tokens'];

        $prompt = "Consulta: \"{$compactedInput['text']}\"\n"
            ."Evidencia:\n{$compactedCands['payload']}\n"
            .'Redacta un resumen claro para cualquier persona (máx. 170 palabras): explica quién o qué coincidió más, por qué, y qué conviene verificar manualmente.';

        $started = hrtime(true);

        try {
            $response = Http::timeout(max(12, $provider->timeout_seconds))
                ->post($endpoint.'?key='.$provider->api_key, [
                    'system_instruction' => ['parts' => [['text' => self::SYSTEM_ROLE_SYNTHESIZER]]],
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    'generationConfig' => [
                        'temperature' => 0.15,
                        'maxOutputTokens' => 420,
                    ],
                ]);

            $durationMs = (int) round((hrtime(true) - $started) / 1_000_000);
            $this->recordUsage(
                $provider,
                $model,
                'synthesize',
                $response->json('usageMetadata'),
                $savedTokens,
                $response->status(),
                $durationMs,
                $workspaceId,
                $investigationId,
            );

            if (! $response->successful()) {
                return $deterministic;
            }

            $text = trim((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''));

            return $text !== '' ? $text : $deterministic;
        } catch (Throwable) {
            return $deterministic;
        }
    }

    /**
     * Ultra-compact MCP anti-homonym classification.
     * Labels each candidate as "high" | "homonym" | "noise" without altering deterministic KPI %.
     *
     * @param  list<array{id: int, title: string, host: string, snippet: string}>  $items
     * @return array<int, array{tag: string, reason: string}>
     */
    public function classifyHomonyms(
        string $rawInput,
        array $items,
        ?ApiProvider $provider = null,
        ?int $workspaceId = null,
        ?int $investigationId = null,
    ): array {
        if (! $provider || ! $provider->is_active || ! filled($provider->api_key) || empty($items)) {
            return [];
        }

        $model = (string) ($provider->config['model'] ?? config('yunchosint.default_gemini_model', 'gemini-3.5-flash-lite'));
        $endpoint = rtrim($provider->base_url, '/')."/v1beta/models/{$model}:generateContent";

        $compactList = [];
        foreach (array_slice($items, 0, 15) as $item) {
            $compactList[] = [
                'id' => $item['id'],
                't' => mb_substr($item['title'], 0, 80),
                'h' => mb_substr($item['host'], 0, 40),
                's' => mb_substr($item['snippet'], 0, 110),
            ];
        }

        $compactJson = json_encode($compactList, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
        $rawTokens = $this->compactor->estimateTokens(json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '[]');
        $savedTokens = max(0, $rawTokens - $this->compactor->estimateTokens($compactJson));

        $prompt = "Objetivo buscado: \"{$this->compactor->compactInput($rawInput, 220)['text']}\"\n"
            ."Candidatos (id,t=titulo,h=host,s=snippet):\n{$compactJson}\n"
            .'Clasifica cada id: "high" (alta afinidad real), "homonym" (posible homónimo / otra persona o país) o "noise" (agregador, tienda, ruido irrelevante). Da una razón breve (máx. 12 palabras).';

        $schema = [
            'type' => 'ARRAY',
            'items' => [
                'type' => 'OBJECT',
                'properties' => [
                    'id' => ['type' => 'INTEGER'],
                    'tag' => ['type' => 'STRING', 'enum' => ['high', 'homonym', 'noise']],
                    'reason' => ['type' => 'STRING'],
                ],
                'required' => ['id', 'tag', 'reason'],
            ],
        ];

        $started = hrtime(true);

        try {
            $response = Http::timeout(max(12, $provider->timeout_seconds))
                ->post($endpoint.'?key='.$provider->api_key, [
                    'system_instruction' => ['parts' => [['text' => self::SYSTEM_ROLE_PLANNER]]],
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    'generationConfig' => [
                        'temperature' => 0.05,
                        'responseMimeType' => 'application/json',
                        'responseSchema' => $schema,
                    ],
                ]);

            $durationMs = (int) round((hrtime(true) - $started) / 1_000_000);
            $this->recordUsage(
                $provider,
                $model,
                'homonym_check',
                $response->json('usageMetadata'),
                $savedTokens,
                $response->status(),
                $durationMs,
                $workspaceId,
                $investigationId,
            );

            if (! $response->successful()) {
                return [];
            }

            $text = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
            $decoded = json_decode($text, true);
            if (! is_array($decoded)) {
                return [];
            }

            $map = [];
            foreach ($decoded as $row) {
                $id = (int) ($row['id'] ?? 0);
                $tag = (string) ($row['tag'] ?? '');
                if ($id > 0 && in_array($tag, ['high', 'homonym', 'noise'], true)) {
                    $map[$id] = [
                        'tag' => $tag,
                        'reason' => mb_substr(trim((string) ($row['reason'] ?? '')), 0, 140),
                    ];
                }
            }

            return $map;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  array<string, mixed>|null  $usageMeta
     */
    private function recordUsage(
        ApiProvider $provider,
        string $model,
        string $operation,
        ?array $usageMeta,
        int $savedTokens,
        int $httpStatus,
        int $durationMs,
        ?int $workspaceId,
        ?int $investigationId,
    ): void {
        try {
            $promptTokens = (int) ($usageMeta['promptTokenCount'] ?? 0);
            $completionTokens = (int) ($usageMeta['candidatesTokenCount'] ?? 0);
            $totalTokens = (int) ($usageMeta['totalTokenCount'] ?? ($promptTokens + $completionTokens));

            AiUsageLog::create([
                'workspace_id' => $workspaceId,
                'investigation_id' => $investigationId,
                'provider_slug' => $provider->slug,
                'model' => $model,
                'operation' => $operation,
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'total_tokens' => $totalTokens,
                'compacted_saved_tokens' => $savedTokens,
                'http_status' => $httpStatus,
                'duration_ms' => $durationMs,
                'created_at' => now(),
            ]);
        } catch (Throwable) {
            // Never interrupt an investigation if usage logging fails
        }
    }

    /**
     * @param  list<array<string, mixed>>  $candidateSummaries
     */
    private function buildDeterministicSummary(array $candidateSummaries): string
    {
        if (empty($candidateSummaries)) {
            return 'No se encontraron coincidencias públicas automáticas con los conectores activos. Revisa los enlaces parametrizados de redes sociales, Yandex, Google y Truecaller para verificación directa.';
        }

        $count = count($candidateSummaries);
        $top = $candidateSummaries[0];
        $name = $top['name'] ?? 'Candidato principal';
        $score = $top['score'] ?? 0;
        $sources = ! empty($top['sources']) ? implode(', ', $top['sources']) : 'fuentes abiertas';

        return "Se encontraron {$count} posible(s) coincidencia(s) en fuentes públicas. "
            ."La opción más cercana es {$name} con {$score}% de afinidad, "
            ."respaldada por: {$sources}. Puedes abrir cada resultado para revisar sus datos, enlaces parametrizados y evidencias verificables.";
    }
}
