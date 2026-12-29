<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Investigations\Models\Investigation;
use App\Modules\Reporting\Models\Export;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Exports active (non-dismissed) investigation candidates to UTF-8 BOM-safe CSV (Excel-ready).
 */
class ExportCsvAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function execute(Investigation $investigation, int $userId): Export
    {
        $investigation->load([
            'candidates.entity.identifiers',
            'candidates.entity.links',
        ]);

        $activeCandidates = $investigation->candidates
            ->reject(fn ($c): bool => $c->analyst_status === 'dismissed')
            ->values();

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new RuntimeException('No se pudo inicializar el flujo temporal CSV.');
        }
        // UTF-8 BOM for proper Spanish accents in Microsoft Excel
        fwrite($stream, "\xEF\xBB\xBF");

        fputcsv($stream, [
            'rank',
            'kpi_percent',
            'status',
            'entity_type',
            'name',
            'summary',
            'identifiers_masked',
            'primary_url',
            'links_count',
            'analyst_notes',
        ]);

        foreach ($activeCandidates as $candidate) {
            $entity = $candidate->entity;
            $ids = $entity->identifiers->map(fn ($i): string => strtoupper($i->type).': '.$i->value_masked)->implode(' | ');
            $primaryUrl = (string) ($entity->links->first()->url ?? '');

            fputcsv($stream, [
                $candidate->rank_position,
                number_format((float) $candidate->match_score, 1, '.', ''),
                $this->sanitizeCsvCell($candidate->analyst_status),
                $this->sanitizeCsvCell($entity->type),
                $this->sanitizeCsvCell($entity->canonical_name),
                $this->sanitizeCsvCell($entity->summary ?? ''),
                $this->sanitizeCsvCell($ids),
                $this->sanitizeCsvCell($primaryUrl),
                $entity->links->count(),
                $this->sanitizeCsvCell((string) ($candidate->analyst_notes ?? '')),
            ]);
        }

        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        $checksum = hash('sha256', $csv);
        $filePath = "exports/{$investigation->workspace_id}/{$investigation->code}-".now()->format('YmdHis').'.csv';

        Storage::disk('local')->put($filePath, $csv);

        $export = Export::create([
            'workspace_id' => $investigation->workspace_id,
            'investigation_id' => $investigation->id,
            'user_id' => $userId,
            'format' => 'csv',
            'schema_version' => '1.0',
            'file_path' => $filePath,
            'checksum_sha256' => $checksum,
            'file_size_bytes' => strlen($csv),
        ]);

        $this->auditLogger->log('export.csv', $investigation, [
            'export_id' => $export->id,
            'rows_count' => $activeCandidates->count(),
            'checksum_sha256' => $checksum,
        ], $investigation->workspace_id, $userId);

        return $export;
    }

    /**
     * Neutralizes spreadsheet formula injection (CWE-1236) on untrusted strings.
     */
    private function sanitizeCsvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
