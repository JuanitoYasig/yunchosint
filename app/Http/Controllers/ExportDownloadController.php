<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Reporting\Models\Export;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportDownloadController extends Controller
{
    public function __invoke(Export $export, AuditLogger $auditLogger): StreamedResponse
    {
        $user = Auth::user();
        abort_if(! $user || $export->workspace_id !== $user->current_workspace_id, 403);
        abort_if(! Storage::disk('local')->exists($export->file_path), 404);

        $auditLogger->log('export.downloaded', $export, [
            'format' => $export->format,
            'checksum_sha256' => $export->checksum_sha256,
        ], $export->workspace_id, $user->id);

        $filename = basename($export->file_path);

        return Storage::disk('local')->download($export->file_path, $filename);
    }
}
