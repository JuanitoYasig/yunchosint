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
 * @property string $category
 * @property string|null $platform
 * @property string $url
 * @property string $url_hash
 * @property string|null $title
 * @property string|null $snippet
 * @property int|null $http_status
 * @property bool $is_manual_verification
 * @property Carbon|null $last_checked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Entity $entity
 * @property-read RawEvidence|null $rawEvidence
 */
class EntityLink extends Model
{
    protected $fillable = [
        'entity_id',
        'raw_evidence_id',
        'category',
        'platform',
        'url',
        'url_hash',
        'title',
        'snippet',
        'http_status',
        'is_manual_verification',
        'last_checked_at',
    ];

    protected function casts(): array
    {
        return [
            'is_manual_verification' => 'boolean',
            'last_checked_at' => 'datetime',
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

    public function safeUrl(): string
    {
        $scheme = strtolower((string) parse_url($this->url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $this->url : '#';
    }

    public function categoryLabel(): string
    {
        return match ($this->category) {
            'social_profile' => 'Perfil Social',
            'document_pdf' => 'Documento / PDF',
            'video' => 'Video',
            'image' => 'Imagen',
            'news' => 'Noticia / Prensa',
            'official_record' => 'Registro Oficial',
            'assisted_portal' => 'Verificación Manual Oficial',
            'code_repo' => 'Repositorio / Código',
            'domain_asset' => 'Activo de Dominio',
            default => ucfirst(str_replace('_', ' ', $this->category)),
        };
    }
}
