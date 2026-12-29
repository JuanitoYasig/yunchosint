<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Models;

use App\Models\User;
use App\Modules\Investigations\Models\Investigation;
use App\Modules\Tenancy\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $workspace_id
 * @property int $investigation_id
 * @property int $user_id
 * @property string $format
 * @property string $schema_version
 * @property string $file_path
 * @property string $checksum_sha256
 * @property int $file_size_bytes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Investigation $investigation
 * @property-read User $user
 */
class Export extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id',
        'investigation_id',
        'user_id',
        'format',
        'schema_version',
        'file_path',
        'checksum_sha256',
        'file_size_bytes',
    ];

    /**
     * @return BelongsTo<Investigation, $this>
     */
    public function investigation(): BelongsTo
    {
        return $this->belongsTo(Investigation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function humanFileSize(): string
    {
        $bytes = $this->file_size_bytes;
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1).' KB';
        }

        return round($bytes / 1048576, 2).' MB';
    }
}
