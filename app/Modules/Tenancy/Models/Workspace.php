<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Models\User;
use App\Modules\Investigations\Models\Investigation;
use App\Modules\Providers\Models\ApiProvider;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property int $owner_id
 * @property bool $is_personal
 * @property string $plan
 * @property int|null $monthly_query_limit
 * @property array<string, mixed>|null $settings
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $owner
 * @property-read Collection<int, User> $members
 * @property-read Collection<int, ApiProvider> $providers
 * @property-read Collection<int, Investigation> $investigations
 */
class Workspace extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'owner_id',
        'is_personal',
        'plan',
        'monthly_query_limit',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'is_personal' => 'boolean',
            'settings' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_user')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * @return HasMany<ApiProvider, $this>
     */
    public function providers(): HasMany
    {
        return $this->hasMany(ApiProvider::class);
    }

    /**
     * @return HasMany<Investigation, $this>
     */
    public function investigations(): HasMany
    {
        return $this->hasMany(Investigation::class);
    }

    public static function createPersonalFor(User $user): self
    {
        $slugBase = Str::slug($user->name) ?: 'workspace';
        $slug = $slugBase.'-'.$user->id.'-'.Str::lower(Str::random(4));

        $workspace = self::create([
            'name' => 'Workspace de '.$user->name,
            'slug' => $slug,
            'owner_id' => $user->id,
            'is_personal' => true,
            'plan' => 'portfolio',
        ]);

        $workspace->members()->attach($user->id, ['role' => 'owner']);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();

        return $workspace;
    }
}
