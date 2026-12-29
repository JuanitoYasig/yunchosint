<?php

declare(strict_types=1);

namespace App\Modules\Scoring\Services;

use App\Modules\Entities\Models\Entity;
use Illuminate\Support\Str;

/**
 * Deterministic, reproducible and explainable 0-100% match scoring engine.
 */
class CandidateScoringService
{
    public function __construct(
        private readonly DomainReputationScorer $domainReputation = new DomainReputationScorer,
    ) {}

    /**
     * @param  array<string, mixed>  $plan
     * @return array{score: float, breakdown: array{total: float, sources: list<string>, factors: list<array{code: string, label: string, points: float, source: string}>}}
     */
    public function score(Entity $entity, array $plan, string $rawInput): array
    {
        $entity->loadMissing(['attributesList.rawEvidence', 'identifiers.rawEvidence', 'links.rawEvidence']);

        $factors = [];
        $total = 0.0;

        $normalizedInput = Entity::normalizeName($rawInput);
        $entityNameNorm = $entity->normalized_name ?: Entity::normalizeName($entity->canonical_name);

        // Collect unique source names backing this entity
        $sources = collect();
        foreach ($entity->attributesList as $attr) {
            if ($attr->rawEvidence?->source_name) {
                $sources->push($attr->rawEvidence->source_name);
            }
        }
        foreach ($entity->links as $link) {
            if ($link->rawEvidence?->source_name) {
                $sources->push($link->rawEvidence->source_name);
            }
        }
        $uniqueSources = $sources->filter()->unique()->values();
        $primarySource = (string) ($uniqueSources->first() ?? 'multi_source');

        // 1. Exact identifier matches (cedula, ruc, domain, username, email)
        $targetIdentifiers = array_filter(array_map(
            fn ($v): string => strtolower(trim((string) $v)),
            array_merge(
                (array) ($plan['identifiers'] ?? []),
                (array) ($plan['domains'] ?? []),
                (array) ($plan['usernames'] ?? []),
            )
        ));

        foreach ($entity->identifiers as $identifier) {
            foreach ($targetIdentifiers as $targetId) {
                $expectedHash = hash('sha256', strtolower($identifier->type).':'.$targetId);
                if (hash_equals($identifier->value_hash, $expectedHash)) {
                    $pts = in_array($identifier->type, ['cedula', 'ruc', 'placa'], true) ? 50.0 : 42.0;
                    $factors[] = [
                        'code' => 'id_exact_'.$identifier->type,
                        'label' => 'Identificador exacto ('.strtoupper($identifier->type).': '.$identifier->value_masked.')',
                        'points' => $pts,
                        'source' => $identifier->rawEvidence->source_name ?? $primarySource,
                    ];
                    $total += $pts;
                    break 2;
                }
            }
        }

        // 2. Name matching
        $targetNames = array_filter(array_map(
            fn ($n): string => Entity::normalizeName((string) $n),
            (array) ($plan['names'] ?? [])
        ));

        if (empty($targetNames) && $normalizedInput !== '') {
            $targetNames = [$normalizedInput];
        }

        $bestNamePoints = 0.0;
        $bestNameLabel = '';

        foreach ($targetNames as $targetName) {
            if ($entityNameNorm === $targetName) {
                $bestNamePoints = 32.0;
                $bestNameLabel = 'Coincidencia exacta de nombre';
                break;
            }

            $tokensA = array_values(array_filter(explode(' ', $targetName), fn ($t): bool => strlen($t) >= 2));
            $tokensB = array_values(array_filter(explode(' ', $entityNameNorm), fn ($t): bool => strlen($t) >= 2));
            $overlap = count(array_intersect($tokensA, $tokensB));

            if ($overlap > 0 && count($tokensA) > 0) {
                $ratio = $overlap / max(1, count($tokensA));
                $pts = round(min(26.0, 10.0 + ($ratio * 16.0)), 1);
                if ($pts > $bestNamePoints) {
                    $bestNamePoints = $pts;
                    $bestNameLabel = "Coincidencia parcial de nombre ({$overlap} término(s))";
                }
            } elseif (str_contains($entityNameNorm, $targetName) || str_contains($targetName, $entityNameNorm)) {
                if ($bestNamePoints < 16.0) {
                    $bestNamePoints = 16.0;
                    $bestNameLabel = 'Subcadena coincidente en nombre';
                }
            }
        }

        if ($bestNamePoints > 0) {
            $factors[] = [
                'code' => 'name_match',
                'label' => $bestNameLabel,
                'points' => $bestNamePoints,
                'source' => $primarySource,
            ];
            $total += $bestNamePoints;
        }

        // Flatten searchable attributes text
        $attrsByKey = $entity->attributesList->groupBy('attr_key');
        $fullText = Entity::normalizeName(
            $entity->canonical_name.' '
            .($entity->summary ?? '').' '
            .$entity->attributesList->pluck('attr_value')->implode(' ').' '
            .$entity->links->pluck('title')->implode(' ').' '
            .$entity->links->pluck('snippet')->implode(' ')
        );

        // 3. Location matching
        $locations = array_filter(array_map(
            fn ($loc): string => Entity::normalizeName((string) $loc),
            (array) ($plan['locations'] ?? [])
        ));
        $entityLocationText = Entity::normalizeName(
            ($attrsByKey->get('city')?->pluck('attr_value')->implode(' ') ?? '').' '
            .($attrsByKey->get('province')?->pluck('attr_value')->implode(' ') ?? '').' '
            .($attrsByKey->get('location')?->pluck('attr_value')->implode(' ') ?? '')
        );

        $locationMatched = false;
        foreach ($locations as $loc) {
            if ($entityLocationText !== '' && str_contains($entityLocationText, $loc)) {
                $factors[] = [
                    'code' => 'location_match',
                    'label' => 'Ubicación coincidente: '.Str::title($loc),
                    'points' => 18.0,
                    'source' => $primarySource,
                ];
                $total += 18.0;
                $locationMatched = true;
                break;
            }
            if (str_contains($fullText, $loc)) {
                $factors[] = [
                    'code' => 'location_text_match',
                    'label' => 'Ubicación mencionada en evidencia: '.Str::title($loc),
                    'points' => 10.0,
                    'source' => $primarySource,
                ];
                $total += 10.0;
                $locationMatched = true;
                break;
            }
        }

        if (! $locationMatched && ! empty($locations) && $entityLocationText !== '') {
            $factors[] = [
                'code' => 'location_mismatch',
                'label' => 'Ubicación distinta a la consultada',
                'points' => -18.0,
                'source' => $primarySource,
            ];
            $total -= 18.0;
        }

        // 4. Age compatibility
        $targetAge = isset($plan['age']) && is_numeric($plan['age']) ? (int) $plan['age'] : null;
        $entityAgeAttr = $attrsByKey->get('age')?->first();
        if ($targetAge !== null && $entityAgeAttr !== null && is_numeric($entityAgeAttr->attr_value)) {
            $entityAge = (int) $entityAgeAttr->attr_value;
            $diff = abs($targetAge - $entityAge);
            if ($diff <= 1) {
                $factors[] = [
                    'code' => 'age_exact',
                    'label' => "Edad coincidente ({$entityAge} años)",
                    'points' => 15.0,
                    'source' => $entityAgeAttr->rawEvidence->source_name ?? $primarySource,
                ];
                $total += 15.0;
            } elseif ($diff <= 3) {
                $factors[] = [
                    'code' => 'age_close',
                    'label' => "Edad cercana ({$entityAge} años vs ~{$targetAge})",
                    'points' => 9.0,
                    'source' => $entityAgeAttr->rawEvidence->source_name ?? $primarySource,
                ];
                $total += 9.0;
            } elseif ($diff >= 10) {
                $factors[] = [
                    'code' => 'age_mismatch',
                    'label' => "Diferencia alta de edad ({$entityAge} vs ~{$targetAge})",
                    'points' => -16.0,
                    'source' => $entityAgeAttr->rawEvidence->source_name ?? $primarySource,
                ];
                $total -= 16.0;
            }
        }

        // 5. Contextual keywords (moto, empresa, profesión, etc.)
        $keywords = array_filter(array_map(
            fn ($kw): string => Entity::normalizeName((string) $kw),
            (array) ($plan['keywords'] ?? [])
        ));
        $matchedKeywords = [];
        foreach ($keywords as $kw) {
            if (strlen($kw) >= 3 && str_contains($fullText, $kw)) {
                $matchedKeywords[] = $kw;
            }
        }
        if (! empty($matchedKeywords)) {
            $kwPoints = round(min(18.0, count($matchedKeywords) * 11.0), 1);
            $factors[] = [
                'code' => 'keyword_match',
                'label' => 'Coincidencia contextual: '.implode(', ', array_slice($matchedKeywords, 0, 4)),
                'points' => $kwPoints,
                'source' => $primarySource,
            ];
            $total += $kwPoints;
        }

        // 6. Cross-source corroboration bonus
        if ($uniqueSources->count() >= 2) {
            $bonus = min(14.0, ($uniqueSources->count() - 1) * 7.0);
            $factors[] = [
                'code' => 'cross_source',
                'label' => 'Respaldado por '.$uniqueSources->count().' fuentes independientes',
                'points' => $bonus,
                'source' => 'multiple',
            ];
            $total += $bonus;
        }

        // 7. Evidence richness (links / verifiable artifacts)
        $nonAssistedLinks = $entity->links->where('is_manual_verification', false)->count();
        if ($nonAssistedLinks > 0) {
            $linkPts = round(min(8.0, $nonAssistedLinks * 2.5), 1);
            $factors[] = [
                'code' => 'verifiable_links',
                'label' => "Evidencia con {$nonAssistedLinks} enlace(s) verificable(s)",
                'points' => $linkPts,
                'source' => $primarySource,
            ];
            $total += $linkPts;
        }

        // 8. Domain reputation & Ecuador priority (boost official/press/social EC, penalize generic noise)
        $rep = $this->domainReputation->scoreEntity($entity);
        if ($rep !== null) {
            $factors[] = [
                'code' => 'domain_rep_'.$rep['tier'],
                'label' => $rep['label'],
                'points' => $rep['points'],
                'source' => $rep['host'],
            ];
            $total += $rep['points'];
        }

        // Slight baseline calibration if entity has zero factors
        if (empty($factors)) {
            $factors[] = [
                'code' => 'baseline_discovery',
                'label' => 'Coincidencia general de descubrimiento en fuentes abiertas',
                'points' => 10.0,
                'source' => $primarySource,
            ];
            $total = 10.0;
        }

        $clamped = round(max(5.0, min(98.0, $total)), 1);

        /** @var list<string> $sourceList */
        $sourceList = array_values(array_map('strval', $uniqueSources->all()));

        return [
            'score' => $clamped,
            'breakdown' => [
                'total' => $clamped,
                'sources' => $sourceList,
                'factors' => $factors,
            ],
        ];
    }
}
