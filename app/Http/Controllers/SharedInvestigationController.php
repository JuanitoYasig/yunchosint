<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Investigations\Models\Investigation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class SharedInvestigationController extends Controller
{
    public function __invoke(Request $request, Investigation $investigation, AuditLogger $auditLogger): View
    {
        $investigation->load([
            'user',
            'candidates.entity.identifiers',
            'candidates.entity.attributesList.rawEvidence',
            'candidates.entity.links',
        ]);

        // Never expose dismissed candidates or decrypted secrets on shared links
        $activeCandidates = $investigation->candidates
            ->reject(fn ($c): bool => $c->analyst_status === 'dismissed')
            ->values();

        $dismissedCount = $investigation->candidates->count() - $activeCandidates->count();

        $auditLogger->log('investigation.shared_link_viewed', $investigation, [
            'code' => $investigation->code,
            'expires' => $request->query('expires'),
        ], $investigation->workspace_id, null);

        return view('reports.shared-investigation', [
            'investigation' => $investigation,
            'activeCandidates' => $activeCandidates,
            'dismissedCount' => $dismissedCount,
            'purposes' => config('yunchosint.purposes', []),
            'expiresAt' => $request->query('expires')
                ? CarbonImmutable::createFromTimestamp((int) $request->query('expires'))
                : null,
        ]);
    }
}
