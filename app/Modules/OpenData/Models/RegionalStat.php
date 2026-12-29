<?php

declare(strict_types=1);

namespace App\Modules\OpenData\Models;

use App\Modules\Entities\Models\Entity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $dataset
 * @property int|null $year
 * @property string $province
 * @property string $canton
 * @property string $category
 * @property string $metric_label
 * @property int $metric_count
 * @property string|null $source_file
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class RegionalStat extends Model
{
    protected $fillable = [
        'dataset',
        'year',
        'province',
        'canton',
        'category',
        'metric_label',
        'metric_count',
        'source_file',
    ];

    /**
     * @param  Builder<static>  $query
     * @param  list<string>  $locations
     * @return Builder<static>
     */
    public function scopeForLocations(Builder $query, array $locations): Builder
    {
        $normalized = array_values(array_filter(array_map(
            fn (string $l): string => Entity::normalizeName($l),
            $locations
        )));

        if (empty($normalized)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($normalized): void {
            foreach ($normalized as $loc) {
                $like = '%'.$loc.'%';
                $q->orWhereRaw('LOWER(canton) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(province) LIKE ?', [$like]);
            }
        });
    }
}
