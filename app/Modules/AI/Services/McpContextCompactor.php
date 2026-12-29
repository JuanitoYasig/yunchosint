<?php

declare(strict_types=1);

namespace App\Modules\AI\Services;

/**
 * MCP-style structured context compactor.
 * Reduces prompt token consumption before calling Gemini by trimming boilerplate,
 * deduplicating values, removing empty fields, and serializing compact JSON envelopes.
 */
class McpContextCompactor
{
    /**
     * @param  list<array<string, mixed>>  $candidateSummaries
     * @return array{payload: string, saved_tokens: int, raw_tokens: int, compact_tokens: int}
     */
    public function compactCandidates(array $candidateSummaries, int $maxCandidates = 8): array
    {
        $rawJson = json_encode($candidateSummaries, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '[]';
        $rawTokens = $this->estimateTokens($rawJson);

        $compact = [];
        foreach (array_slice($candidateSummaries, 0, $maxCandidates) as $c) {
            $factors = array_slice(array_values(array_unique(array_filter(
                array_map(fn ($f): string => mb_substr(trim((string) $f), 0, 56), (array) ($c['factors'] ?? []))
            ))), 0, 4);

            $sources = array_slice(array_values(array_unique(array_filter(
                array_map('strval', (array) ($c['sources'] ?? []))
            ))), 0, 4);

            $entry = array_filter([
                'r' => $c['rank'] ?? null,
                'n' => mb_substr(trim((string) ($c['name'] ?? '')), 0, 72),
                't' => $c['type'] ?? null,
                's' => isset($c['score']) ? round((float) $c['score'], 1) : null,
                'src' => $sources,
                'f' => $factors,
                'syn' => ! empty($c['is_synthetic']) ? 1 : null,
            ], fn ($v): bool => $v !== null && $v !== '' && $v !== []);

            $compact[] = $entry;
        }

        // Compact MCP-style envelope with legend so the LLM decodes accurately with minimal tokens
        $envelope = [
            'mcp_schema' => 'yunchosint.candidates.v1',
            'legend' => 'r=rank,n=nombre,t=tipo,s=score_pct,src=fuentes,f=factores',
            'items' => $compact,
        ];

        $compactJson = json_encode($envelope, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $compactTokens = $this->estimateTokens($compactJson);

        return [
            'payload' => $compactJson,
            'raw_tokens' => $rawTokens,
            'compact_tokens' => $compactTokens,
            'saved_tokens' => max(0, $rawTokens - $compactTokens),
        ];
    }

    /**
     * Compact raw user input before sending to the planner call.
     *
     * @return array{text: string, saved_tokens: int}
     */
    public function compactInput(string $rawInput, int $maxChars = 600): array
    {
        $rawTokens = $this->estimateTokens($rawInput);
        $clean = preg_replace('/\s+/u', ' ', trim($rawInput)) ?? trim($rawInput);
        $clean = mb_substr($clean, 0, $maxChars);
        $compactTokens = $this->estimateTokens($clean);

        return [
            'text' => $clean,
            'saved_tokens' => max(0, $rawTokens - $compactTokens),
        ];
    }

    public function estimateTokens(string $text): int
    {
        $len = mb_strlen($text);

        return $len > 0 ? (int) ceil($len / 4) : 0;
    }
}
