<?php

declare(strict_types=1);

namespace App\Modules\Entities\Models;

use App\Modules\Investigations\Models\InvestigationCandidate;
use App\Modules\Tenancy\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $workspace_id
 * @property string $type
 * @property string $canonical_name
 * @property string $normalized_name
 * @property string|null $summary
 * @property bool $is_synthetic
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, EntityIdentifier> $identifiers
 * @property-read Collection<int, EntityAttribute> $attributesList
 * @property-read Collection<int, EntityLink> $links
 * @property-read Collection<int, EntityRelationship> $outgoingRelationships
 * @property-read Collection<int, EntityRelationship> $incomingRelationships
 * @property-read Collection<int, InvestigationCandidate> $candidates
 */
class Entity extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id',
        'type',
        'canonical_name',
        'normalized_name',
        'summary',
        'is_synthetic',
    ];

    protected function casts(): array
    {
        return [
            'is_synthetic' => 'boolean',
        ];
    }

    public static function normalizeName(string $name): string
    {
        return Str::of($name)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9\s\.\-_]/', ' ')
            ->squish()
            ->toString();
    }

    /**
     * @return HasMany<EntityIdentifier, $this>
     */
    public function identifiers(): HasMany
    {
        return $this->hasMany(EntityIdentifier::class);
    }

    /**
     * @return HasMany<EntityAttribute, $this>
     */
    public function attributesList(): HasMany
    {
        return $this->hasMany(EntityAttribute::class);
    }

    /**
     * @return HasMany<EntityLink, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(EntityLink::class);
    }

    /**
     * @return HasMany<EntityRelationship, $this>
     */
    public function outgoingRelationships(): HasMany
    {
        return $this->hasMany(EntityRelationship::class, 'source_entity_id');
    }

    /**
     * @return HasMany<EntityRelationship, $this>
     */
    public function incomingRelationships(): HasMany
    {
        return $this->hasMany(EntityRelationship::class, 'target_entity_id');
    }

    /**
     * @return HasMany<InvestigationCandidate, $this>
     */
    public function candidates(): HasMany
    {
        return $this->hasMany(InvestigationCandidate::class);
    }
}
