<?php

declare(strict_types=1);

namespace App\Modules\Entities\Models;

use App\Modules\Investigations\Models\RawEvidence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $source_entity_id
 * @property int $target_entity_id
 * @property int|null $raw_evidence_id
 * @property string $relation_type
 * @property float $confidence
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Entity $source
 * @property-read Entity $target
 * @property-read RawEvidence|null $rawEvidence
 */
class EntityRelationship extends Model
{
    protected $fillable = [
        'source_entity_id',
        'target_entity_id',
        'raw_evidence_id',
        'relation_type',
        'confidence',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'confidence' => 'float',
        ];
    }

    /**
     * @return BelongsTo<Entity, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'source_entity_id');
    }

    /**
     * @return BelongsTo<Entity, $this>
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'target_entity_id');
    }

    /**
     * @return BelongsTo<RawEvidence, $this>
     */
    public function rawEvidence(): BelongsTo
    {
        return $this->belongsTo(RawEvidence::class);
    }
}
