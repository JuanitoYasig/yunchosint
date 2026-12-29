<?php

declare(strict_types=1);

namespace App\Modules\Investigations\Models;

use App\Modules\Tenancy\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $workspace_id
 * @property int|null $search_query_id
 * @property string $source_name
 * @property string $source_type
 * @property string $cache_key
 * @property string|null $external_url
 * @property int|null $http_status
 * @property string $payload_hash
 * @property string $raw_payload
 * @property Carbon $retrieved_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SearchQuery|null $searchQuery
 */
class RawEvidence extends Model
{
    use BelongsToWorkspace;

    protected $table = 'raw_evidences';

    protected $fillable = [
        'workspace_id',
        'search_query_id',
        'source_name',
        'source_type',
        'cache_key',
        'external_url',
        'http_status',
        'payload_hash',
        'raw_payload',
        'retrieved_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'retrieved_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SearchQuery, $this>
     */
    public function searchQuery(): BelongsTo
    {
        return $this->belongsTo(SearchQuery::class);
    }

    public static function makeCacheKey(string $providerSlug, string $queryText): string
    {
        return hash('sha256', strtolower(trim($providerSlug)).'|'.strtolower(trim($queryText)));
    }
}
