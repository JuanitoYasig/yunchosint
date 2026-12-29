<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Actions;

use App\Modules\AI\Models\AiUsageLog;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Investigations\Models\Investigation;
use App\Modules\Reporting\Models\Export;
use Illuminate\Support\Facades\Storage;

class ExportJsonAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function execute(Investigation $investigation, int $userId): Export
    {
        $investigation->load([
            'user',
            'queries',
            'candidates.entity.identifiers',
            'candidates.entity.attributesList.rawEvidence',
            'candidates.entity.links.rawEvidence',
            'candidates.entity.outgoingRelationships.target',
        ]);

        $aiLogs = AiUsageLog::where('investigation_id', $investigation->id)->get();
        $activeCandidates = $investigation->candidates
            ->reject(fn ($c): bool => $c->analyst_status === 'dismissed')
            ->values();
        $dismissedCount = $investigation->candidates->count() - $activeCandidates->count();

        $payload = [
            'schema_version' => '1.1',
            'generated_at' => now()->toIso8601String(),
            'tool' => 'yunchosint',
            // 1. Human-friendly overview first (dismissed candidates excluded)
            'executive_overview' => [
                'case_code' => $investigation->code,
                'title' => $investigation->title,
                'searched_text' => $investigation->raw_input,
                'purpose' => $investigation->purpose,
                'plain_summary' => $investigation->ai_executive_summary,
                'total_matches' => $activeCandidates->count(),
                'dismissed_excluded_count' => $dismissedCount,
                'matches' => $activeCandidates->map(function ($candidate): array {
                    $entity = $candidate->entity;

                    return [
                        'rank' => $candidate->rank_position,
                        'match_percentage' => $candidate->match_score,
                        'confidence_level' => match (true) {
                            $candidate->match_score >= 75 => 'Alta',
                            $candidate->match_score >= 50 => 'Media-Alta',
                            $candidate->match_score >= 30 => 'Media',
                            default => 'Referencial',
                        },
                        'name' => $entity->canonical_name,
                        'type' => $entity->type,
                        'summary' => $entity->summary,
                        'analyst_status' => $candidate->analyst_status,
                        'analyst_notes' => $candidate->analyst_notes,
                        'why_it_matched' => collect((array) ($candidate->score_breakdown['factors'] ?? []))
                            ->map(fn ($f): string => ($f['label'] ?? '').' ('.(($f['points'] ?? 0) >= 0 ? '+' : '').($f['points'] ?? 0).')')
                            ->values()
                            ->all(),
                        'key_facts' => $entity->attributesList->map(fn ($a): array => [
                            'label' => $a->attr_key,
                            'value' => $a->attr_value,
                            'source' => $a->rawEvidence?->source_name,
                        ])->values()->all(),
                        'identifiers_masked' => $entity->identifiers->map(fn ($i): array => [
                            'type' => $i->type,
                            'value' => $i->value_masked,
                            'verified' => $i->is_verified,
                        ])->values()->all(),
                        'links' => $entity->links->map(fn ($l): array => [
                            'category' => $l->categoryLabel(),
                            'platform' => $l->platform,
                            'title' => $l->title,
                            'url' => $l->url,
                            'manual_verification' => $l->is_manual_verification,
                        ])->values()->all(),
                        'relationships' => $entity->outgoingRelationships->map(fn ($r): array => [
                            'relation' => $r->relation_type,
                            'target' => $r->target->canonical_name,
                            'notes' => $r->notes,
                        ])->values()->all(),
                    ];
                })->values()->all(),
            ],
            // 2. Technical annex at the end (no API keys ever)
            'technical_annex' => [
                'target_type' => $investigation->target_type->value,
                'status' => $investigation->status->value,
                'ai_provider_used' => $investigation->ai_provider_used,
                'ai_usage' => [
                    'calls' => $aiLogs->count(),
                    'total_tokens' => (int) $aiLogs->sum('total_tokens'),
                    'compacted_saved_tokens' => (int) $aiLogs->sum('compacted_saved_tokens'),
                ],
                'parsed_plan' => $investigation->parsed_plan,
                'started_at' => $investigation->started_at?->toIso8601String(),
                'completed_at' => $investigation->completed_at?->toIso8601String(),
                'queries_executed' => $investigation->queries->map(fn ($q): array => [
                    'provider' => $q->provider_name,
                    'query' => $q->query_text,
                    'status' => $q->status,
                    'http_status' => $q->http_status,
                    'duration_ms' => $q->duration_ms,
                    'results_count' => $q->results_count,
                    'error' => $q->error_message,
                    'executed_at' => $q->executed_at?->toIso8601String(),
                ])->values()->all(),
            ],
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $checksum = hash('sha256', $json);
        $filePath = "exports/{$investigation->workspace_id}/{$investigation->code}-".now()->format('YmdHis').'.json';

        Storage::disk('local')->put($filePath, $json);

        $export = Export::create([
            'workspace_id' => $investigation->workspace_id,
            'investigation_id' => $investigation->id,
            'user_id' => $userId,
            'format' => 'json',
            'schema_version' => '1.1',
            'file_path' => $filePath,
            'checksum_sha256' => $checksum,
            'file_size_bytes' => strlen($json),
        ]);

        $this->auditLogger->log('export.json', $investigation, [
            'export_id' => $export->id,
            'checksum_sha256' => $checksum,
        ], $investigation->workspace_id, $userId);

        return $export;
    }
}
