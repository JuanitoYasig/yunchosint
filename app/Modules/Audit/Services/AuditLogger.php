<?php

declare(strict_types=1);

namespace App\Modules\Audit\Services;

use App\Modules\Audit\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        string $action,
        ?Model $auditable = null,
        array $metadata = [],
        ?int $workspaceId = null,
        ?int $userId = null,
    ): AuditLog {
        $user = Auth::user();
        $resolvedUserId = $userId ?? $user?->id;
        $resolvedWorkspaceId = $workspaceId
            ?? ($auditable?->getAttribute('workspace_id') ?: null)
            ?? $user?->current_workspace_id;

        $request = app()->bound('request') ? request() : null;

        return AuditLog::create([
            'workspace_id' => $resolvedWorkspaceId,
            'user_id' => $resolvedUserId,
            'action' => $action,
            'auditable_type' => $auditable ? $auditable::class : null,
            'auditable_id' => $auditable?->getKey(),
            'metadata' => $this->sanitizeMetadata($metadata),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 250) : null,
            'created_at' => now(),
        ]);
    }

    /**
     * Never persist secrets inside audit metadata.
     *
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function sanitizeMetadata(array $metadata): array
    {
        $forbidden = ['api_key', 'api_secret', 'password', 'token', 'secret', 'authorization'];

        $clean = [];
        foreach ($metadata as $key => $value) {
            if (in_array(strtolower((string) $key), $forbidden, true)) {
                $clean[$key] = '[REDACTED]';

                continue;
            }

            $clean[$key] = is_array($value) ? $this->sanitizeMetadata($value) : $value;
        }

        return $clean;
    }
}
