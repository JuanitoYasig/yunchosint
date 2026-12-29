<?php

declare(strict_types=1);

namespace App\Modules\OpenData\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * @property int $id
 * @property string $ruc
 * @property string|null $expediente
 * @property string $legal_name
 * @property string $normalized_name
 * @property string|null $company_type
 * @property string|null $status
 * @property string|null $province
 * @property string|null $city
 * @property string|null $activity_ciiu
 * @property string|null $constitution_date
 * @property string $source_dataset
 * @property bool $is_synthetic
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class OpenCompany extends Model
{
    protected $table = 'open_companies_catalog';

    protected $fillable = [
        'ruc',
        'expediente',
        'legal_name',
        'normalized_name',
        'company_type',
        'status',
        'province',
        'city',
        'activity_ciiu',
        'constitution_date',
        'source_dataset',
        'is_synthetic',
    ];

    protected function casts(): array
    {
        return [
            'is_synthetic' => 'boolean',
        ];
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $clean = trim($term);
        if ($clean === '') {
            return $query;
        }

        if (preg_match('/^\d{6,13}$/', $clean)) {
            return $query->where(function (Builder $q) use ($clean): void {
                $q->where('ruc', 'like', $clean.'%')
                    ->orWhere('expediente', 'like', $clean.'%');
            });
        }

        $driver = Schema::getConnection()->getDriverName();
        $like = '%'.$clean.'%';

        if (in_array($driver, ['mysql', 'mariadb'], true) && strlen($clean) >= 3) {
            return $query->where(function (Builder $q) use ($clean, $like): void {
                $q->whereFullText(['legal_name', 'normalized_name', 'activity_ciiu'], $clean)
                    ->orWhere('legal_name', 'like', $like)
                    ->orWhere('province', 'like', $like)
                    ->orWhere('city', 'like', $like);
            });
        }

        return $query->where(function (Builder $q) use ($like): void {
            $q->where('legal_name', 'like', $like)
                ->orWhere('normalized_name', 'like', $like)
                ->orWhere('ruc', 'like', $like)
                ->orWhere('province', 'like', $like)
                ->orWhere('city', 'like', $like)
                ->orWhere('activity_ciiu', 'like', $like);
        });
    }
}
