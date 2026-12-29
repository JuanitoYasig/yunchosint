<?php

declare(strict_types=1);

namespace App\Modules\AI\Models;

use App\Modules\Investigations\Models\Investigation;
use App\Modules\Tenancy\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $workspace_id
 * @property int|null $investigation_id
 * @property string $provider_slug
 * @property string $model
 * @property string $operation
 * @property int $prompt_tokens
 * @property int $completion_tokens
 * @property int $total_tokens
 * @property int $compacted_saved_tokens
 * @property int|null $http_status
 * @property int|null $duration_ms
 * @property Carbon|null $created_at
 * @property-read Workspace|null $workspace
 * @property-read Investigation|null $investigation
 */
class AiUsageLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'workspace_id',
        'investigation_id',
        'provider_slug',
        'model',
        'operation',
        'prompt_tokens',
        'completion_tokens',
        'total_tokens',
        'compacted_saved_tokens',
        'http_status',
        'duration_ms',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<Investigation, $this>
     */
    public function investigation(): BelongsTo
    {
        return $this->belongsTo(Investigation::class);
    }
}
