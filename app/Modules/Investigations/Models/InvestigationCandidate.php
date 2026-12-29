<?php

declare(strict_types=1);

namespace App\Modules\Investigations\Models;

use App\Modules\Entities\Models\Entity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $investigation_id
 * @property int $entity_id
 * @property float $match_score
 * @property int $rank_position
 * @property array<string, mixed>|null $score_breakdown
 * @property string|null $ai_explanation
 * @property string $analyst_status
 * @property string|null $analyst_notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Investigation $investigation
 * @property-read Entity $entity
 */
class InvestigationCandidate extends Model
{
    protected $fillable = [
        'investigation_id',
        'entity_id',
        'match_score',
        'rank_position',
        'score_breakdown',
        'ai_explanation',
        'analyst_status',
        'analyst_notes',
    ];

    protected function casts(): array
    {
        return [
            'match_score' => 'float',
            'score_breakdown' => 'array',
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
     * @return BelongsTo<Entity, $this>
     */
    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function scoreColorClass(): string
    {
        return match (true) {
            $this->match_score >= 75 => 'text-emerald-400 border-emerald-500/40 bg-emerald-500/10',
            $this->match_score >= 50 => 'text-cyan-400 border-cyan-500/40 bg-cyan-500/10',
            $this->match_score >= 30 => 'text-amber-400 border-amber-500/40 bg-amber-500/10',
            default => 'text-zinc-400 border-zinc-600/40 bg-zinc-500/10',
        };
    }

    public function barColorClass(): string
    {
        return match (true) {
            $this->match_score >= 75 => 'bg-emerald-500',
            $this->match_score >= 50 => 'bg-cyan-500',
            $this->match_score >= 30 => 'bg-amber-500',
            default => 'bg-zinc-500',
        };
    }
}
