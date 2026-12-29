<?php

declare(strict_types=1);

namespace App\Modules\Investigations\Jobs;

use App\Modules\AI\Services\GeminiClient;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Investigations\Enums\InvestigationStatus;
use App\Modules\Investigations\Models\Investigation;
use App\Modules\Providers\Models\ApiProvider;
use App\Modules\Scoring\Services\CandidateScoringService;
use App\Modules\Scoring\Services\EntityResolutionService;
use App\Modules\Scoring\Services\RelationExtractorService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class FinalizeInvestigationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly int $investigationId) {}

    public function handle(
        EntityResolutionService $resolver,
        RelationExtractorService $relationExtractor,
        CandidateScoringService $scorer,
        GeminiClient $gemini,
        AuditLogger $auditLogger,
    ): void {
        $investigation = Investigation::find($this->investigationId);
        if (! $investigation) {
            return;
        }

        // Entity Resolution 2.0: consolidate duplicates across search engines BEFORE scoring!
        $resolution = $resolver->resolve($investigation);

        // Extract publicly mentioned relations (universities, workplaces, family) for the graph!
        $relationExtractor->extractForInvestigation($investigation);

        $investigation->load([
            'candidates.entity.attributesList.rawEvidence',
            'candidates.entity.identifiers.rawEvidence',
            'candidates.entity.links.rawEvidence',
            'queries',
        ]);

        $plan = $investigation->effectivePlan();
        $scored = [];

        foreach ($investigation->candidates as $candidate) {
            $existingMergedNames = (array) ($candidate->score_breakdown['merged_names'] ?? []);
            $result = $scorer->score($candidate->entity, $plan, $investigation->raw_input);
            $breakdown = $result['breakdown'];
            if (! empty($existingMergedNames)) {
                $breakdown['merged_names'] = $existingMergedNames;
                $breakdown['merged_count'] = count($existingMergedNames);
            }

            $candidate->forceFill([
                'match_score' => $result['score'],
                'score_breakdown' => $breakdown,
            ])->save();
            $scored[] = $candidate;
        }

        usort($scored, fn ($a, $b): int => $b->match_score <=> $a->match_score);

        $candidateSummaries = [];
        foreach ($scored as $index => $candidate) {
            $candidate->forceFill(['rank_position' => $index + 1])->save();
            if ($index < 5) {
                $candidateSummaries[] = [
                    'rank' => $index + 1,
                    'name' => $candidate->entity->canonical_name,
                    'type' => $candidate->entity->type,
                    'score' => $candidate->match_score,
                    'is_synthetic' => $candidate->entity->is_synthetic,
                    'sources' => $candidate->score_breakdown['sources'] ?? [],
                    'factors' => array_column($candidate->score_breakdown['factors'] ?? [], 'label'),
                ];
            }
        }

        $geminiProvider = ApiProvider::visibleToWorkspace($investigation->workspace_id)
            ->where('slug', 'gemini_ai')
            ->where('is_active', true)
            ->first();

        $summary = $gemini->synthesizeSummary(
            $investigation->raw_input,
            $candidateSummaries,
            $geminiProvider,
            $investigation->workspace_id,
            $investigation->id,
        );

        $totalQueries = $investigation->queries->count();
        $failedQueries = $investigation->queries->where('status', 'failed')->count();
        $completedQueries = $investigation->queries->whereIn('status', ['completed', 'cached'])->count();

        $status = match (true) {
            $totalQueries > 0 && $completedQueries === 0 && $failedQueries > 0 => InvestigationStatus::Failed,
            $failedQueries > 0 && $completedQueries > 0 => InvestigationStatus::Partial,
            default => InvestigationStatus::Completed,
        };

        $investigation->forceFill([
            'status' => $status,
            'ai_executive_summary' => $summary,
            'completed_queries' => $totalQueries,
            'completed_at' => now(),
        ])->save();

        $auditLogger->log('investigation.completed', $investigation, [
            'status' => $status->value,
            'candidates_before_merge' => $resolution['before'],
            'candidates_after_merge' => $resolution['after'],
            'merged_groups' => $resolution['merged_groups'],
            'failed_queries' => $failedQueries,
        ], $investigation->workspace_id, $investigation->user_id);
    }
}
