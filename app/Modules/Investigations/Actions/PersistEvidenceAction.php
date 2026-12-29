<?php

declare(strict_types=1);

namespace App\Modules\Investigations\Actions;

use App\Modules\Connectors\DTOs\ConnectorResult;
use App\Modules\Entities\Models\Entity;
use App\Modules\Entities\Models\EntityAttribute;
use App\Modules\Entities\Models\EntityIdentifier;
use App\Modules\Entities\Models\EntityLink;
use App\Modules\Entities\Models\EntityRelationship;
use App\Modules\Investigations\Models\Investigation;
use App\Modules\Investigations\Models\InvestigationCandidate;
use App\Modules\Investigations\Models\RawEvidence;
use App\Modules\Investigations\Models\SearchQuery;
use App\Modules\Providers\Models\ApiProvider;
use Illuminate\Support\Facades\DB;

class PersistEvidenceAction
{
    public function execute(
        Investigation $investigation,
        SearchQuery $searchQuery,
        ApiProvider $provider,
        ConnectorResult $result,
        string $cacheKey,
    ): int {
        return DB::transaction(function () use ($investigation, $searchQuery, $provider, $result, $cacheKey): int {
            $rawEvidence = RawEvidence::create([
                'workspace_id' => $investigation->workspace_id,
                'search_query_id' => $searchQuery->id,
                'source_name' => $provider->name,
                'source_type' => $result->sourceType,
                'cache_key' => $cacheKey,
                'external_url' => $result->externalUrl,
                'http_status' => $result->httpStatus,
                'payload_hash' => hash('sha256', $result->rawPayload),
                'raw_payload' => $result->rawPayload,
                'retrieved_at' => now(),
                'expires_at' => $provider->cache_ttl_hours > 0
                    ? now()->addHours($provider->cache_ttl_hours)
                    : null,
            ]);

            $entitiesCount = 0;

            foreach ($result->entities as $dto) {
                $normalized = Entity::normalizeName($dto->canonicalName);
                if ($normalized === '') {
                    continue;
                }

                $entity = Entity::firstOrCreate(
                    [
                        'workspace_id' => $investigation->workspace_id,
                        'type' => $dto->type,
                        'normalized_name' => $normalized,
                    ],
                    [
                        'canonical_name' => $dto->canonicalName,
                        'summary' => $dto->summary,
                        'is_synthetic' => $dto->isSynthetic,
                    ]
                );

                if (! $entity->wasRecentlyCreated && blank($entity->summary) && filled($dto->summary)) {
                    $entity->forceFill(['summary' => $dto->summary])->save();
                }

                // Identifiers (encrypted at rest, indexed by SHA-256 hash)
                foreach ($dto->identifiers as $id) {
                    $val = trim($id['value']);
                    $type = $id['type'];
                    if ($val === '' || $type === '') {
                        continue;
                    }
                    $hash = EntityIdentifier::hashValue($type, $val);
                    EntityIdentifier::firstOrCreate(
                        [
                            'entity_id' => $entity->id,
                            'type' => $type,
                            'value_hash' => $hash,
                        ],
                        [
                            'raw_evidence_id' => $rawEvidence->id,
                            'value_encrypted' => $val,
                            'value_masked' => EntityIdentifier::maskValue($type, $val),
                            'is_verified' => (bool) ($id['verified'] ?? false),
                        ]
                    );
                }

                // Attributes (keep distinct values across sources)
                foreach ($dto->attributes as $attr) {
                    $key = $attr['key'];
                    $value = trim($attr['value']);
                    if ($key === '' || $value === '') {
                        continue;
                    }
                    $exists = EntityAttribute::where('entity_id', $entity->id)
                        ->where('attr_key', $key)
                        ->where('attr_value', $value)
                        ->exists();

                    if (! $exists) {
                        EntityAttribute::create([
                            'entity_id' => $entity->id,
                            'raw_evidence_id' => $rawEvidence->id,
                            'attr_key' => $key,
                            'attr_value' => $value,
                            'confidence' => (float) ($attr['confidence'] ?? 0.70),
                            'observed_at' => now(),
                        ]);
                    }
                }

                // Verifiable URLs & links (strictly http/https to prevent stored javascript:/data: XSS)
                foreach ($dto->links as $link) {
                    $url = trim($link['url']);
                    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
                    if ($url === '' || ! in_array($scheme, ['http', 'https'], true)) {
                        continue;
                    }
                    $urlHash = hash('sha256', strtolower($url));
                    EntityLink::firstOrCreate(
                        [
                            'entity_id' => $entity->id,
                            'url_hash' => $urlHash,
                        ],
                        [
                            'raw_evidence_id' => $rawEvidence->id,
                            'category' => $link['category'],
                            'platform' => isset($link['platform']) ? (string) $link['platform'] : null,
                            'url' => mb_substr($url, 0, 990),
                            'title' => isset($link['title']) ? mb_substr((string) $link['title'], 0, 250) : null,
                            'snippet' => isset($link['snippet']) ? (string) $link['snippet'] : null,
                            'http_status' => isset($link['http_status']) ? (int) $link['http_status'] : null,
                            'is_manual_verification' => (bool) ($link['is_manual_verification'] ?? false),
                            'last_checked_at' => now(),
                        ]
                    );
                }

                // Relationships to other entities
                foreach ($dto->relationships as $rel) {
                    $relName = trim($rel['related_name']);
                    if ($relName === '') {
                        continue;
                    }
                    $target = Entity::firstOrCreate(
                        [
                            'workspace_id' => $investigation->workspace_id,
                            'type' => $rel['related_type'],
                            'normalized_name' => Entity::normalizeName($relName),
                        ],
                        [
                            'canonical_name' => $relName,
                            'is_synthetic' => $dto->isSynthetic,
                        ]
                    );

                    EntityRelationship::firstOrCreate(
                        [
                            'source_entity_id' => $entity->id,
                            'target_entity_id' => $target->id,
                            'relation_type' => $rel['relation_type'],
                        ],
                        [
                            'raw_evidence_id' => $rawEvidence->id,
                            'confidence' => (float) ($rel['confidence'] ?? 0.70),
                            'notes' => isset($rel['notes']) ? (string) $rel['notes'] : null,
                        ]
                    );
                }

                // Attach candidate to investigation
                InvestigationCandidate::firstOrCreate(
                    [
                        'investigation_id' => $investigation->id,
                        'entity_id' => $entity->id,
                    ],
                    [
                        'match_score' => 0,
                        'rank_position' => 999,
                    ]
                );

                $entitiesCount++;
            }

            return $entitiesCount;
        });
    }
}
