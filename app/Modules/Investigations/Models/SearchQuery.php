<?php

declare(strict_types=1);

namespace App\Modules\Investigations\Models;

use App\Modules\Providers\Models\ApiProvider;
use App\Modules\Tenancy\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $workspace_id
 * @property int $investigation_id
 * @property int|null $api_provider_id
 * @property string $provider_slug
 * @property string $provider_name
 * @property string $query_text
 * @property array<string, mixed>|null $request_params
 * @property string $status
 * @property int|null $http_status
 * @property int|null $duration_ms
 * @property int $results_count
 * @property string|null $error_message
 * @property Carbon|null $executed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Investigation $investigation
 * @property-read ApiProvider|null $provider
 * @property-read Collection<int, RawEvidence> $evidences
 */
class SearchQuery extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id',
        'investigation_id',
        'api_provider_id',
        'provider_slug',
        'provider_name',
        'query_text',
        'request_params',
        'status',
        'http_status',
        'duration_ms',
        'results_count',
        'error_message',
        'executed_at',
    ];

    protected function casts(): array
    {
        return [
            'request_params' => 'array',
            'executed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Investigation, $this>
     */
    public function investigation(): BelongsTo
    {
        return $this->belongsTo(Investigation::class);
    }

    /**
     * @return BelongsTo<ApiProvider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(ApiProvider::class, 'api_provider_id');
    }

    /**
     * @return HasMany<RawEvidence, $this>
     */
    public function evidences(): HasMany
    {
        return $this->hasMany(RawEvidence::class);
    }
}
