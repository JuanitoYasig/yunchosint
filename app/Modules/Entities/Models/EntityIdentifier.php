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
 * @property string $type
 * @property string $value_hash
 * @property string $value_encrypted
 * @property string $value_masked
 * @property bool $is_verified
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Entity $entity
 * @property-read RawEvidence|null $rawEvidence
 */
class EntityIdentifier extends Model
{
    protected $fillable = [
        'entity_id',
        'raw_evidence_id',
        'type',
        'value_hash',
        'value_encrypted',
        'value_masked',
        'is_verified',
    ];

    protected $hidden = [
        'value_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'value_encrypted' => 'encrypted',
            'is_verified' => 'boolean',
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

    public static function hashValue(string $type, string $value): string
    {
        return hash('sha256', strtolower(trim($type)).':'.strtolower(trim($value)));
    }

    public static function maskValue(string $type, string $value): string
    {
        $clean = trim($value);
        if (in_array($type, ['domain', 'username', 'sercop_code', 'scvs_expediente'], true)) {
            return $clean;
        }

        $len = strlen($clean);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return substr($clean, 0, 2).str_repeat('*', max(4, $len - 4)).substr($clean, -2);
    }
}
