<?php

declare(strict_types=1);

namespace App\Modules\Scoring\Services;

use App\Modules\Entities\Models\Entity;
use App\Modules\Entities\Models\EntityRelationship;
use App\Modules\Investigations\Models\Investigation;

/**
 * Lightweight Spanish NER / pattern-based relation extractor (zero API cost).
 * Detects universities, workplaces, roles, and publicly stated family mentions inside
 * candidate summaries/snippets and converts them into Graph edges (EntityRelationship).
 */
class RelationExtractorService
{
    /** @var array<string, string> */
    private const KNOWN_UNIVERSITIES = [
        'espe' => 'Universidad de las Fuerzas Armadas ESPE',
        'epn' => 'Escuela Politécnica Nacional (EPN)',
        'uce' => 'Universidad Central del Ecuador (UCE)',
        'utpl' => 'Universidad Técnica Particular de Loja (UTPL)',
        'espoch' => 'Escuela Superior Politécnica de Chimborazo (ESPOCH)',
        'puce' => 'Pontificia Universidad Católica del Ecuador (PUCE)',
        'usfq' => 'Universidad San Francisco de Quito (USFQ)',
        'espol' => 'Escuela Superior Politécnica del Litoral (ESPOL)',
        'ug' => 'Universidad de Guayaquil',
        'uta' => 'Universidad Técnica de Ambato (UTA)',
    ];

    public function extractForInvestigation(Investigation $investigation): int
    {
        $investigation->loadMissing([
            'candidates.entity.attributesList.rawEvidence',
            'candidates.entity.links.rawEvidence',
        ]);

        $created = 0;

        foreach ($investigation->candidates as $candidate) {
            $entity = $candidate->entity;

            $rawEvidenceId = $entity->attributesList->first()->raw_evidence_id
                ?? $entity->links->first()?->raw_evidence_id;

            $text = trim(
                ($entity->summary ?? '').' '
                .$entity->links->pluck('snippet')->implode(' ')
            );

            if ($text === '') {
                continue;
            }

            // 1. Known Ecuadorian universities mentioned in education context
            $lower = mb_strtolower($text);
            if (preg_match('/\b(estudi[aó]|estudiante|graduad[oa]|egresad[oa]|alumni|ingenier[oa]|licenciad[oa]|titulad[oa]|universidad)\b/iu', $text)) {
                foreach (self::KNOWN_UNIVERSITIES as $abbr => $fullName) {
                    if (preg_match('/\b'.preg_quote($abbr, '/').'\b/i', $lower)) {
                        $created += $this->attach($investigation->workspace_id, $entity, $fullName, 'company', 'studied_at', 'Mención académica detectada en texto público', $rawEvidenceId);
                    }
                }
            }

            // 2. Employment / Leadership roles ("Trabaja en X", "gerente de X", "fundador de X", "socio de X")
            $rolePatterns = [
                'works_at' => '/\b(?i:trabaja en|labora en|empleado(?:a)? de|colaborador(?:a)? de)\s+([A-ZÁÉÍÓÚÑ][A-Za-zÁÉÍÓÚÑáéíóúñ0-9&\.\-\s]{2,42}?)(?=[,\.;\n]|$|\s+(?i:en|desde|como|y)\b)/u',
                'leadership' => '/\b(?i:gerente de|director(?:a)? de|ceo de|fundador(?:a)? de|presidente de|dueñ[oa] de)\s+([A-ZÁÉÍÓÚÑ][A-Za-zÁÉÍÓÚÑáéíóúñ0-9&\.\-\s]{2,42}?)(?=[,\.;\n]|$|\s+(?i:en|desde|y)\b)/u',
                'shareholder' => '/\b(?i:socio|socia|accionista)\s+(?i:de)\s+([A-ZÁÉÍÓÚÑ][A-Za-zÁÉÍÓÚÑáéíóúñ0-9&\.\-\s]{2,42}?)(?=[,\.;\n]|$|\s+(?i:en|desde|y)\b)/u',
                'studied_at' => '/\b(?i:estudi[aó] en|graduad[oa] de(?: la)?|egresad[oa] de(?: la)?)\s+(Universidad\s+[A-Za-zÁÉÍÓÚÑáéíóúñ\s]{3,40}?)(?=[,\.;\n]|$|\s+(?i:en|de\s+la|y)\b)/u',
            ];

            foreach ($rolePatterns as $relType => $pattern) {
                if (preg_match_all($pattern, $text, $matches)) {
                    foreach (array_slice(array_unique($matches[1]), 0, 2) as $orgName) {
                        $clean = trim($orgName);
                        if (mb_strlen($clean) >= 3 && mb_strlen($clean) <= 50) {
                            $created += $this->attach($investigation->workspace_id, $entity, $clean, 'company', $relType, 'Extraído automáticamente de texto público (verificar)', $rawEvidenceId);
                        }
                    }
                }
            }

            // 3. Publicly declared family mentions ("Esposa de Juan Perez", "hijo de ...")
            if (preg_match_all('/\b(?i:espos[oa] de|c[oó]nyuge de|hij[oa] de|herman[oa] de|padre de|madre de)\s+([A-ZÁÉÍÓÚÑ][a-záéíóúñ]+(?:\s+[A-ZÁÉÍÓÚÑ][a-záéíóúñ]+){0,2})/u', $text, $fm)) {
                foreach (array_slice(array_unique($fm[1]), 0, 2) as $personName) {
                    $clean = trim($personName);
                    if (mb_strlen($clean) >= 4) {
                        $created += $this->attach($investigation->workspace_id, $entity, $clean, 'person', 'relative_declared', 'Mención textual pública (requiere verificación manual)', $rawEvidenceId);
                    }
                }
            }
        }

        return $created;
    }

    private function attach(
        int $workspaceId,
        Entity $source,
        string $targetName,
        string $targetType,
        string $relationType,
        string $notes,
        ?int $rawEvidenceId,
    ): int {
        $norm = Entity::normalizeName($targetName);
        if ($norm === '' || $norm === $source->normalized_name) {
            return 0;
        }

        $target = Entity::firstOrCreate(
            [
                'workspace_id' => $workspaceId,
                'type' => $targetType,
                'normalized_name' => $norm,
            ],
            [
                'canonical_name' => $targetName,
                'summary' => 'Entidad relacionada extraída automáticamente desde menciones públicas.',
            ]
        );

        $rel = EntityRelationship::firstOrCreate(
            [
                'source_entity_id' => $source->id,
                'target_entity_id' => $target->id,
                'relation_type' => $relationType,
            ],
            [
                'raw_evidence_id' => $rawEvidenceId,
                'confidence' => 0.65,
                'notes' => $notes,
            ]
        );

        return $rel->wasRecentlyCreated ? 1 : 0;
    }
}
