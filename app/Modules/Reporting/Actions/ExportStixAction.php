<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Investigations\Models\Investigation;
use App\Modules\Reporting\Models\Export;
use Illuminate\Support\Facades\Storage;

/**
 * Exports active (non-dismissed) investigation findings as a valid OASIS STIX 2.1 Bundle
 * for Threat Intelligence platforms (MISP, OpenCTI, SIEM, SOC workflows).
 */
class ExportStixAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function execute(Investigation $investigation, int $userId): Export
    {
        $investigation->load([
            'candidates.entity.identifiers',
            'candidates.entity.attributesList',
            'candidates.entity.links',
            'candidates.entity.outgoingRelationships.target',
        ]);

        $nowIso = now()->utc()->format('Y-m-d\TH:i:s.000\Z');
        $producerId = 'identity--'.$this->deterministicUuid('yunchosint-producer');
        $objects = [
            [
                'type' => 'identity',
                'spec_version' => '2.1',
                'id' => $producerId,
                'created' => $nowIso,
                'modified' => $nowIso,
                'name' => 'yunchosint OSINT Platform',
                'identity_class' => 'system',
            ],
        ];

        $objectRefs = [];
        $activeCandidates = $investigation->candidates
            ->reject(fn ($c): bool => $c->analyst_status === 'dismissed')
            ->values();

        foreach ($activeCandidates as $candidate) {
            $entity = $candidate->entity;

            $sdoType = match ($entity->type) {
                'domain' => 'infrastructure',
                'company' => 'identity',
                default => 'identity',
            };

            $sdoId = $sdoType.'--'.$this->deterministicUuid("entity-{$entity->id}");
            $sdo = [
                'type' => $sdoType,
                'spec_version' => '2.1',
                'id' => $sdoId,
                'created' => $nowIso,
                'modified' => $nowIso,
                'created_by_ref' => $producerId,
                'name' => $entity->canonical_name,
                'description' => (string) ($entity->summary ?? ''),
                'confidence' => (int) round(max(0, min(100, (float) $candidate->match_score))),
                'labels' => array_values(array_filter([
                    'yunchosint',
                    $entity->type,
                    'status:'.$candidate->analyst_status,
                ])),
            ];

            if ($sdoType === 'identity') {
                $sdo['identity_class'] = $entity->type === 'company' ? 'organization' : 'individual';
            } else {
                $sdo['infrastructure_types'] = ['unknown'];
            }

            $externalRefs = [];
            foreach ($entity->links->take(8) as $link) {
                $externalRefs[] = [
                    'source_name' => (string) ($link->platform ?: $link->categoryLabel()),
                    'description' => mb_substr((string) ($link->title ?? ''), 0, 140),
                    'url' => $link->url,
                ];
            }
            if (! empty($externalRefs)) {
                $sdo['external_references'] = $externalRefs;
            }

            $objects[] = $sdo;
            $objectRefs[] = $sdoId;

            // Emit STIX Cyber Observables (SCOs) for domains, emails and IPs
            foreach ($entity->identifiers as $id) {
                if ($id->type === 'domain') {
                    $scoId = 'domain-name--'.$this->deterministicUuid('domain-'.$id->value_hash);
                    $objects[] = ['type' => 'domain-name', 'spec_version' => '2.1', 'id' => $scoId, 'value' => $id->value_masked];
                    $objectRefs[] = $scoId;
                    $objects[] = [
                        'type' => 'relationship',
                        'spec_version' => '2.1',
                        'id' => 'relationship--'.$this->deterministicUuid("rel-{$sdoId}-{$scoId}"),
                        'created' => $nowIso,
                        'modified' => $nowIso,
                        'relationship_type' => 'related-to',
                        'source_ref' => $sdoId,
                        'target_ref' => $scoId,
                    ];
                }
            }

            foreach ($entity->attributesList->where('attr_key', 'ip_address')->take(2) as $ipAttr) {
                $ipVal = trim($ipAttr->attr_value);
                if (filter_var($ipVal, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    $scoId = 'ipv4-addr--'.$this->deterministicUuid('ip-'.$ipVal);
                    $objects[] = ['type' => 'ipv4-addr', 'spec_version' => '2.1', 'id' => $scoId, 'value' => $ipVal];
                    $objectRefs[] = $scoId;
                    $objects[] = [
                        'type' => 'relationship',
                        'spec_version' => '2.1',
                        'id' => 'relationship--'.$this->deterministicUuid("rel-{$sdoId}-{$scoId}"),
                        'created' => $nowIso,
                        'modified' => $nowIso,
                        'relationship_type' => 'resolves-to',
                        'source_ref' => $sdoId,
                        'target_ref' => $scoId,
                    ];
                }
            }
        }

        // Report SDO encapsulating the whole investigation
        $objects[] = [
            'type' => 'report',
            'spec_version' => '2.1',
            'id' => 'report--'.$this->deterministicUuid("investigation-{$investigation->id}"),
            'created' => $nowIso,
            'modified' => $nowIso,
            'created_by_ref' => $producerId,
            'name' => "{$investigation->code}: {$investigation->title}",
            'description' => (string) ($investigation->ai_executive_summary ?: $investigation->raw_input),
            'report_types' => ['threat-report', 'indicator'],
            'published' => $nowIso,
            'object_refs' => array_values(array_unique($objectRefs)),
        ];

        $bundle = [
            'type' => 'bundle',
            'id' => 'bundle--'.$this->deterministicUuid("bundle-{$investigation->id}-{$investigation->code}"),
            'objects' => $objects,
        ];

        $json = json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $checksum = hash('sha256', $json);
        $filePath = "exports/{$investigation->workspace_id}/{$investigation->code}-stix21-".now()->format('YmdHis').'.json';

        Storage::disk('local')->put($filePath, $json);

        $export = Export::create([
            'workspace_id' => $investigation->workspace_id,
            'investigation_id' => $investigation->id,
            'user_id' => $userId,
            'format' => 'stix',
            'schema_version' => '2.1',
            'file_path' => $filePath,
            'checksum_sha256' => $checksum,
            'file_size_bytes' => strlen($json),
        ]);

        $this->auditLogger->log('export.stix', $investigation, [
            'export_id' => $export->id,
            'spec_version' => '2.1',
            'objects_count' => count($objects),
            'checksum_sha256' => $checksum,
        ], $investigation->workspace_id, $userId);

        return $export;
    }

    private function deterministicUuid(string $seed): string
    {
        $hash = md5('yunchosint-stix:'.$seed);

        return sprintf(
            '%s-%s-4%s-a%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 13, 3),
            substr($hash, 17, 3),
            substr($hash, 20, 12),
        );
    }
}
