<?php

declare(strict_types=1);

namespace App\Modules\Scoring\Services;

use App\Modules\Entities\Models\Entity;
use App\Modules\Entities\Models\EntityAttribute;
use App\Modules\Entities\Models\EntityIdentifier;
use App\Modules\Entities\Models\EntityLink;
use App\Modules\Entities\Models\EntityRelationship;
use App\Modules\Investigations\Models\Investigation;
use App\Modules\Investigations\Models\InvestigationCandidate;
use Illuminate\Support\Facades\DB;

/**
 * Entity Resolution 2.0:
 * Deduplicates and consolidates candidate records returned by multiple search engines
 * (Serper, Exa, Tavily, Firecrawl, GitHub, Wikipedia, etc.) inside an investigation
 * when they share a canonical URL, a strong identifier, or high name similarity.
 */
class EntityResolutionService
{
    /**
     * @return array{before: int, after: int, merged_groups: int}
     */
    public function resolve(Investigation $investigation): array
    {
        $candidates = InvestigationCandidate::with([
            'entity.identifiers',
            'entity.attributesList',
            'entity.links',
            'entity.outgoingRelationships',
        ])
            ->where('investigation_id', $investigation->id)
            ->get()
            ->values();

        $before = $candidates->count();
        if ($before < 2) {
            return ['before' => $before, 'after' => $before, 'merged_groups' => 0];
        }

        // Union-Find clustering for deterministic transitive merging
        $count = $candidates->count();
        $parent = range(0, $count - 1);

        $find = function (int $i) use (&$parent): int {
            while ($parent[$i] !== $i) {
                $parent[$i] = $parent[$parent[$i]];
                $i = $parent[$i];
            }

            return $i;
        };

        $union = function (int $a, int $b) use (&$parent, $find): void {
            $ra = $find($a);
            $rb = $find($b);
            if ($ra !== $rb) {
                $parent[$rb] = $ra;
            }
        };

        // Precompute lightweight signatures per candidate
        $sigs = [];
        foreach ($candidates as $idx => $candidate) {
            $entity = $candidate->entity;
            $urls = [];
            foreach ($entity->links as $link) {
                if ($link->category === 'assisted_portal' || $link->category === 'image' || $link->is_manual_verification) {
                    continue;
                }
                $canonical = self::canonicalizeUrl($link->url);
                if ($canonical !== '') {
                    $urls[$canonical] = true;
                }
            }

            $strongIds = [];
            foreach ($entity->identifiers as $id) {
                if (in_array($id->type, ['email', 'phone', 'cedula', 'ruc', 'placa', 'username', 'domain', 'scvs_expediente'], true)) {
                    $strongIds[$id->type.':'.$id->value_hash] = true;
                }
            }

            $sigs[$idx] = [
                'type' => $entity->type,
                'name' => $entity->normalized_name ?: Entity::normalizeName($entity->canonical_name),
                'urls' => $urls,
                'ids' => $strongIds,
                'is_gallery' => str_contains(strtolower($entity->canonical_name), 'imágenes')
                    || str_contains(strtolower($entity->canonical_name), 'fotografías')
                    || str_contains(strtolower($entity->canonical_name), 'galería'),
            ];
        }

        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                if ($this->shouldMerge($sigs[$i], $sigs[$j])) {
                    $union($i, $j);
                }
            }
        }

        $clusters = [];
        for ($i = 0; $i < $count; $i++) {
            $clusters[$find($i)][] = $candidates[$i];
        }

        $mergedGroups = 0;
        $statusPriority = ['confirmed' => 3, 'needs_review' => 2, 'pending' => 1, 'dismissed' => 0];

        foreach ($clusters as $group) {
            if (count($group) < 2) {
                continue;
            }

            $mergedGroups++;

            // Pick richest survivor (confirmed status first, then links+identifiers+attributes count)
            usort($group, function (InvestigationCandidate $a, InvestigationCandidate $b) use ($statusPriority): int {
                $pa = $statusPriority[$a->analyst_status] ?? 1;
                $pb = $statusPriority[$b->analyst_status] ?? 1;
                if ($pa !== $pb) {
                    return $pb <=> $pa;
                }

                $richA = $a->entity->links->count() * 2 + $a->entity->identifiers->count() * 3 + $a->entity->attributesList->count();
                $richB = $b->entity->links->count() * 2 + $b->entity->identifiers->count() * 3 + $b->entity->attributesList->count();

                return $richB <=> $richA;
            });

            $survivorCandidate = array_shift($group);
            $survivorEntity = $survivorCandidate->entity;

            $existingMerged = (array) ($survivorCandidate->score_breakdown['merged_names'] ?? []);
            $mergedNames = $existingMerged;
            $notes = array_filter([(string) ($survivorCandidate->analyst_notes ?? '')]);
            $bestSummary = (string) ($survivorEntity->summary ?? '');

            DB::transaction(function () use (
                $group,
                $survivorCandidate,
                $survivorEntity,
                &$mergedNames,
                &$notes,
                &$bestSummary
            ): void {
                foreach ($group as $dupCandidate) {
                    $dupEntity = $dupCandidate->entity;
                    if ($dupEntity->id === $survivorEntity->id) {
                        continue;
                    }

                    $mergedNames[] = $dupEntity->canonical_name;
                    if (mb_strlen((string) ($dupEntity->summary ?? '')) > mb_strlen($bestSummary)) {
                        $bestSummary = (string) $dupEntity->summary;
                    }
                    if (filled($dupCandidate->analyst_notes)) {
                        $notes[] = (string) $dupCandidate->analyst_notes;
                    }

                    // Merge unique identifiers
                    foreach ($dupEntity->identifiers as $id) {
                        $exists = EntityIdentifier::where('entity_id', $survivorEntity->id)
                            ->where('type', $id->type)
                            ->where('value_hash', $id->value_hash)
                            ->exists();
                        if (! $exists) {
                            EntityIdentifier::create([
                                'entity_id' => $survivorEntity->id,
                                'raw_evidence_id' => $id->raw_evidence_id,
                                'type' => $id->type,
                                'value_hash' => $id->value_hash,
                                'value_encrypted' => $id->value_encrypted,
                                'value_masked' => $id->value_masked,
                                'is_verified' => $id->is_verified,
                            ]);
                        }
                    }

                    // Merge unique attributes
                    foreach ($dupEntity->attributesList as $attr) {
                        $exists = EntityAttribute::where('entity_id', $survivorEntity->id)
                            ->where('attr_key', $attr->attr_key)
                            ->where('attr_value', $attr->attr_value)
                            ->exists();
                        if (! $exists) {
                            EntityAttribute::create([
                                'entity_id' => $survivorEntity->id,
                                'raw_evidence_id' => $attr->raw_evidence_id,
                                'attr_key' => $attr->attr_key,
                                'attr_value' => $attr->attr_value,
                                'confidence' => $attr->confidence,
                                'observed_at' => $attr->observed_at,
                            ]);
                        }
                    }

                    // Merge unique links
                    foreach ($dupEntity->links as $link) {
                        $exists = EntityLink::where('entity_id', $survivorEntity->id)
                            ->where('url_hash', $link->url_hash)
                            ->exists();
                        if (! $exists) {
                            EntityLink::create([
                                'entity_id' => $survivorEntity->id,
                                'raw_evidence_id' => $link->raw_evidence_id,
                                'category' => $link->category,
                                'platform' => $link->platform,
                                'url' => $link->url,
                                'url_hash' => $link->url_hash,
                                'title' => $link->title,
                                'snippet' => $link->snippet,
                                'http_status' => $link->http_status,
                                'is_manual_verification' => $link->is_manual_verification,
                                'last_checked_at' => $link->last_checked_at,
                            ]);
                        }
                    }

                    // Merge relationships
                    foreach ($dupEntity->outgoingRelationships as $rel) {
                        if ($rel->target_entity_id === $survivorEntity->id) {
                            continue;
                        }
                        EntityRelationship::firstOrCreate(
                            [
                                'source_entity_id' => $survivorEntity->id,
                                'target_entity_id' => $rel->target_entity_id,
                                'relation_type' => $rel->relation_type,
                            ],
                            [
                                'raw_evidence_id' => $rel->raw_evidence_id,
                                'confidence' => $rel->confidence,
                                'notes' => $rel->notes,
                            ]
                        );
                    }

                    $dupCandidate->delete();
                }

                if ($bestSummary !== '' && $bestSummary !== (string) ($survivorEntity->summary ?? '')) {
                    $survivorEntity->forceFill(['summary' => $bestSummary])->save();
                }

                $breakdown = (array) ($survivorCandidate->score_breakdown ?? []);
                $breakdown['merged_names'] = array_values(array_unique(array_filter($mergedNames)));
                $breakdown['merged_count'] = count($breakdown['merged_names']);

                $survivorCandidate->forceFill([
                    'score_breakdown' => $breakdown,
                    'analyst_notes' => ! empty($notes) ? implode(' | ', array_unique($notes)) : $survivorCandidate->analyst_notes,
                ])->save();
            });
        }

        $after = InvestigationCandidate::where('investigation_id', $investigation->id)->count();

        return [
            'before' => $before,
            'after' => $after,
            'merged_groups' => $mergedGroups,
        ];
    }

    /**
     * Normalize URLs so duplicate hits across Serper/Exa/Tavily/Firecrawl match reliably.
     */
    public static function canonicalizeUrl(string $url): string
    {
        $trimmed = trim($url);
        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return '';
        }

        $parts = parse_url($trimmed);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        $path = rtrim(strtolower((string) ($parts['path'] ?? '')), '/');

        // Keep meaningful non-tracking query parameters
        $query = '';
        if (! empty($parts['query'])) {
            parse_str($parts['query'], $params);
            foreach (array_keys($params) as $k) {
                $lk = strtolower((string) $k);
                if (str_starts_with($lk, 'utm_') || in_array($lk, ['fbclid', 'gclid', 'ref', 'source'], true)) {
                    unset($params[$k]);
                }
            }
            if (! empty($params)) {
                ksort($params);
                $query = '?'.http_build_query($params);
            }
        }

        return $host.$path.$query;
    }

    /**
     * @param  array{type: string, name: string, urls: array<string, true>, ids: array<string, true>, is_gallery: bool}  $a
     * @param  array{type: string, name: string, urls: array<string, true>, ids: array<string, true>, is_gallery: bool}  $b
     */
    private function shouldMerge(array $a, array $b): bool
    {
        // Never merge pure image gallery cards with text profiles
        if ($a['is_gallery'] !== $b['is_gallery']) {
            return false;
        }

        // 1. Shared canonical URL across search engines
        if (! empty($a['urls']) && ! empty($b['urls'])) {
            if (! empty(array_intersect_key($a['urls'], $b['urls']))) {
                return true;
            }
        }

        // 2. Shared strong identifier (email, phone, cedula, ruc, placa, username, domain)
        if (! empty($a['ids']) && ! empty($b['ids'])) {
            if (! empty(array_intersect_key($a['ids'], $b['ids']))) {
                return true;
            }
        }

        // 3. Very high normalized name similarity for compatible entity types
        $compatible = $a['type'] === $b['type']
            || (in_array($a['type'], ['person', 'account'], true) && in_array($b['type'], ['person', 'account'], true));

        if ($compatible && strlen($a['name']) >= 6 && strlen($b['name']) >= 6) {
            if ($a['name'] === $b['name']) {
                return true;
            }

            similar_text($a['name'], $b['name'], $percent);
            if ($percent >= 90.0) {
                return true;
            }
        }

        return false;
    }
}
