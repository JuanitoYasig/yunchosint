<?php

declare(strict_types=1);

namespace App\Modules\Investigations\Models;

use App\Models\User;
use App\Modules\Investigations\Enums\InvestigationStatus;
use App\Modules\Investigations\Enums\InvestigationType;
use App\Modules\Reporting\Models\Export;
use App\Modules\Tenancy\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $workspace_id
 * @property int $user_id
 * @property int|null $parent_investigation_id
 * @property string $code
 * @property string $title
 * @property InvestigationType $target_type
 * @property string $search_mode
 * @property string $raw_input
 * @property string|null $image_path
 * @property string $purpose
 * @property string|null $pivot_clue
 * @property array<string, mixed>|null $parsed_plan
 * @property list<array<string, mixed>>|null $manual_clues
 * @property string|null $ai_provider_used
 * @property string|null $ai_executive_summary
 * @property InvestigationStatus $status
 * @property string|null $batch_id
 * @property int $total_queries
 * @property int $completed_queries
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read Investigation|null $parent
 * @property-read Collection<int, Investigation> $pivots
 * @property-read Collection<int, SearchQuery> $queries
 * @property-read Collection<int, InvestigationCandidate> $candidates
 * @property-read Collection<int, Export> $exports
 */
class Investigation extends Model
{
    use BelongsToWorkspace, SoftDeletes;

    protected $fillable = [
        'workspace_id',
        'user_id',
        'parent_investigation_id',
        'code',
        'title',
        'target_type',
        'search_mode',
        'raw_input',
        'image_path',
        'purpose',
        'pivot_clue',
        'parsed_plan',
        'manual_clues',
        'ai_provider_used',
        'ai_executive_summary',
        'status',
        'batch_id',
        'total_queries',
        'completed_queries',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'target_type' => InvestigationType::class,
            'status' => InvestigationStatus::class,
            'parsed_plan' => 'array',
            'manual_clues' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_investigation_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function pivots(): HasMany
    {
        return $this->hasMany(self::class, 'parent_investigation_id')->latest();
    }

    /**
     * @return HasMany<SearchQuery, $this>
     */
    public function queries(): HasMany
    {
        return $this->hasMany(SearchQuery::class);
    }

    /**
     * @return HasMany<InvestigationCandidate, $this>
     */
    public function candidates(): HasMany
    {
        return $this->hasMany(InvestigationCandidate::class)
            ->orderByDesc('match_score')
            ->orderBy('rank_position');
    }

    /**
     * @return HasMany<Export, $this>
     */
    public function exports(): HasMany
    {
        return $this->hasMany(Export::class)->latest();
    }

    /**
     * Merges the parsed AI plan with analyst-added manual clues for live KPI recalculation.
     *
     * @return array<string, mixed>
     */
    public function effectivePlan(): array
    {
        $plan = (array) ($this->parsed_plan ?? []);
        $manualClues = (array) ($this->manual_clues ?? []);

        if (empty($manualClues)) {
            return $plan;
        }

        $appendUnique = function (string $key, string $value) use (&$plan): void {
            $clean = trim($value);
            if ($clean === '') {
                return;
            }
            $list = (array) ($plan[$key] ?? []);
            if (! in_array($clean, $list, true)) {
                $list[] = $clean;
            }
            $plan[$key] = array_values($list);
        };

        foreach ($manualClues as $clue) {
            $type = (string) ($clue['type'] ?? 'keyword');
            $val = trim((string) ($clue['value'] ?? ''));
            if ($val === '') {
                continue;
            }

            switch ($type) {
                case 'name':
                    $appendUnique('names', $val);
                    break;
                case 'location':
                    $appendUnique('locations', $val);
                    break;
                case 'age':
                    $plan['age'] = is_numeric($val) ? (int) $val : ($plan['age'] ?? null);
                    break;
                case 'phone':
                    $appendUnique('phones', $val);
                    $appendUnique('identifiers', preg_replace('/\D/', '', $val) ?: $val);
                    break;
                case 'email':
                    $appendUnique('emails', strtolower($val));
                    $appendUnique('identifiers', strtolower($val));
                    break;
                case 'placa':
                    $appendUnique('license_plates', strtoupper(str_replace('-', '', $val)));
                    $appendUnique('identifiers', strtoupper(str_replace('-', '', $val)));
                    break;
                case 'username':
                    $appendUnique('usernames', ltrim($val, '@'));
                    break;
                case 'domain':
                    $appendUnique('domains', strtolower($val));
                    break;
                default:
                    $appendUnique('keywords', $val);
                    break;
            }
        }

        return $plan;
    }

    public function searchModeLabel(): string
    {
        return match ($this->search_mode) {
            'quick' => 'Rápida (0 créditos)',
            'deep' => 'Profunda (Todas)',
            default => 'Estándar',
        };
    }

    public function progressPercent(): int
    {
        if ($this->total_queries <= 0) {
            return $this->status === InvestigationStatus::Completed ? 100 : 0;
        }

        return (int) min(100, round(($this->completed_queries / $this->total_queries) * 100));
    }

    public function topMatchScore(): ?float
    {
        $top = $this->candidates()->max('match_score');

        return $top !== null ? (float) $top : null;
    }
}
