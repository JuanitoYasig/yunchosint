<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Investigations\Models\Investigation;
use App\Modules\Reporting\Models\Export;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

class ExportPdfAction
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

        $activeCandidates = $investigation->candidates
            ->reject(fn ($c): bool => $c->analyst_status === 'dismissed')
            ->values();
        $dismissedCount = $investigation->candidates->count() - $activeCandidates->count();

        $generatedAt = now();
        $pdf = Pdf::loadView('reports.investigation-pdf', [
            'investigation' => $investigation,
            'activeCandidates' => $activeCandidates,
            'dismissedCount' => $dismissedCount,
            'generatedAt' => $generatedAt,
            'purposes' => config('yunchosint.purposes', []),
        ])->setPaper('a4', 'portrait');

        $binary = $pdf->output();
        $checksum = hash('sha256', $binary);
        $filePath = "exports/{$investigation->workspace_id}/{$investigation->code}-".$generatedAt->format('YmdHis').'.pdf';

        Storage::disk('local')->put($filePath, $binary);

        $export = Export::create([
            'workspace_id' => $investigation->workspace_id,
            'investigation_id' => $investigation->id,
            'user_id' => $userId,
            'format' => 'pdf',
            'schema_version' => '1.0',
            'file_path' => $filePath,
            'checksum_sha256' => $checksum,
            'file_size_bytes' => strlen($binary),
        ]);

        $this->auditLogger->log('export.pdf', $investigation, [
            'export_id' => $export->id,
            'checksum_sha256' => $checksum,
        ], $investigation->workspace_id, $userId);

        return $export;
    }
}
