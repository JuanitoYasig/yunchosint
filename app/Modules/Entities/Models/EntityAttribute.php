<?php

declare(strict_types=1);

namespace App\Modules\Entities\Models;

use App\Modules\Investigations\Models\RawEvidence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $entity_id
 * @property int|null $raw_evidence_id
 * @property string $attr_key
 * @property string $attr_value
 * @property float $confidence
 * @property Carbon|null $observed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Entity $entity
 * @property-read RawEvidence|null $rawEvidence
 */
class EntityAttribute extends Model
{
    protected $fillable = [
        'entity_id',
        'raw_evidence_id',
        'attr_key',
        'attr_value',
        'confidence',
        'observed_at',
    ];

    protected function casts(): array
    {
        return [
            'confidence' => 'float',
            'observed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Entity, $this>
     */
    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    /**
     * @return BelongsTo<RawEvidence, $this>
     */
    public function rawEvidence(): BelongsTo
    {
        return $this->belongsTo(RawEvidence::class);
    }
}
