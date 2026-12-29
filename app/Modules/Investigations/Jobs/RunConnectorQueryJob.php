<?php

declare(strict_types=1);

namespace App\Modules\Investigations\Jobs;

use App\Modules\Connectors\DTOs\ConnectorRequest;
use App\Modules\Connectors\Registry\ConnectorResolver;
use App\Modules\Entities\Models\EntityAttribute;
use App\Modules\Entities\Models\EntityIdentifier;
use App\Modules\Entities\Models\EntityLink;
use App\Modules\Investigations\Actions\PersistEvidenceAction;
use App\Modules\Investigations\Models\Investigation;
use App\Modules\Investigations\Models\InvestigationCandidate;
use App\Modules\Investigations\Models\RawEvidence;
use App\Modules\Investigations\Models\SearchQuery;
use App\Modules\Providers\Enums\ConnectorType;
use App\Modules\Providers\Models\ApiProvider;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class RunConnectorQueryJob implements ShouldQueue
{
    use Batchable, Queueable;

    public int $tries = 2;

    public int $timeout = 45;

    public function __construct(
        public readonly int $investigationId,
        public readonly int $searchQueryId,
        public readonly int $providerId,
        public readonly bool $skipCache = false,
    ) {}

    public function handle(
        ConnectorResolver $resolver,
        PersistEvidenceAction $persister,
    ): void {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $investigation = Investigation::find($this->investigationId);
        $searchQuery = SearchQuery::find($this->searchQueryId);
        $provider = ApiProvider::find($this->providerId);

        if (! $investigation || ! $searchQuery || ! $provider) {
            return;
        }

        $searchQuery->forceFill(['status' => 'running'])->save();
        $started = hrtime(true);

        $cacheKey = RawEvidence::makeCacheKey($provider->slug, $searchQuery->query_text);
        $adapter = $resolver->resolve($provider);
        $request = new ConnectorRequest(
            rawInput: $investigation->raw_input,
            queryText: $searchQuery->query_text,
            targetType: $investigation->parsed_plan['target_type'] ?? $investigation->target_type->value,
            plan: (array) ($investigation->parsed_plan ?? []),
        );

        try {
            // Reuse unexpired evidence cache without calling the external API again
            if (
                ! $this->skipCache
                && $provider->cache_ttl_hours > 0
                && ! in_array($provider->connector_type, [ConnectorType::Sandbox, ConnectorType::AssistedLink], true)
            ) {
                $cachedEvidence = RawEvidence::forWorkspace($investigation->workspace_id)
                    ->where('cache_key', $cacheKey)
                    ->where('expires_at', '>', now())
                    ->latest('retrieved_at')
                    ->first();

                if ($cachedEvidence) {
                    $entityIds = collect()
                        ->merge(EntityAttribute::where('raw_evidence_id', $cachedEvidence->id)->pluck('entity_id'))
                        ->merge(EntityIdentifier::where('raw_evidence_id', $cachedEvidence->id)->pluck('entity_id'))
                        ->merge(EntityLink::where('raw_evidence_id', $cachedEvidence->id)->pluck('entity_id'))
                        ->unique()
                        ->values();

                    foreach ($entityIds as $entityId) {
                        InvestigationCandidate::firstOrCreate(
                            [
                                'investigation_id' => $investigation->id,
                                'entity_id' => $entityId,
                            ],
                            [
                                'match_score' => 0,
                                'rank_position' => 999,
                            ]
                        );
                    }

                    $durationMs = (int) round((hrtime(true) - $started) / 1_000_000);
                    $searchQuery->forceFill([
                        'status' => 'cached',
                        'http_status' => $cachedEvidence->http_status ?? 200,
                        'duration_ms' => $durationMs,
                        'results_count' => $entityIds->count(),
                        'executed_at' => now(),
                    ])->save();

                    return;
                }
            }

            $result = $adapter->query($provider, $request);
            $durationMs = (int) round((hrtime(true) - $started) / 1_000_000);

            if (! $result->success) {
                $searchQuery->forceFill([
                    'status' => 'failed',
                    'http_status' => $result->httpStatus,
                    'duration_ms' => $durationMs,
                    'error_message' => mb_substr((string) $result->errorMessage, 0, 500),
                    'executed_at' => now(),
                ])->save();
            } else {
                $count = $persister->execute($investigation, $searchQuery, $provider, $result, $cacheKey);

                $searchQuery->forceFill([
                    'status' => 'completed',
                    'http_status' => $result->httpStatus,
                    'duration_ms' => $durationMs,
                    'results_count' => $count,
                    'executed_at' => now(),
                ])->save();
            }
        } catch (Throwable $e) {
            $durationMs = (int) round((hrtime(true) - $started) / 1_000_000);
            $searchQuery->forceFill([
                'status' => 'failed',
                'duration_ms' => $durationMs,
                'error_message' => mb_substr($e->getMessage(), 0, 500),
                'executed_at' => now(),
            ])->save();
        } finally {
            $investigation->increment('completed_queries');
        }
    }
}
