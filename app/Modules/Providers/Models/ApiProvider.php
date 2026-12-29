<?php

declare(strict_types=1);

namespace App\Modules\Providers\Models;

use App\Modules\Providers\Enums\AuthType;
use App\Modules\Providers\Enums\ConnectorType;
use App\Modules\Providers\Enums\ProviderCategory;
use App\Modules\Tenancy\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $workspace_id
 * @property string $name
 * @property string $slug
 * @property string|null $vendor
 * @property ProviderCategory $category
 * @property ConnectorType $connector_type
 * @property string $adapter_key
 * @property string|null $logo_icon
 * @property string|null $logo_url
 * @property string $brand_color
 * @property string|null $description
 * @property string $base_url
 * @property string|null $endpoint_template
 * @property string|null $health_endpoint
 * @property string $http_method
 * @property AuthType $auth_type
 * @property string|null $auth_param_name
 * @property string|null $api_key
 * @property string|null $api_secret
 * @property array<string, mixed>|null $default_headers
 * @property array<string, mixed>|null $config
 * @property string|null $docs_url
 * @property string|null $free_tier_notes
 * @property bool $requires_key
 * @property bool $allow_local_host
 * @property bool $is_active
 * @property int $sort_order
 * @property int $rate_limit_rpm
 * @property int $timeout_seconds
 * @property int $cache_ttl_hours
 * @property float $reliability_weight
 * @property string $last_status
 * @property int|null $last_latency_ms
 * @property string|null $last_error
 * @property Carbon|null $last_checked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Workspace|null $workspace
 */
class ApiProvider extends Model
{
    protected $fillable = [
        'workspace_id',
        'name',
        'slug',
        'vendor',
        'category',
        'connector_type',
        'adapter_key',
        'logo_icon',
        'logo_url',
        'brand_color',
        'description',
        'base_url',
        'endpoint_template',
        'health_endpoint',
        'http_method',
        'auth_type',
        'auth_param_name',
        'api_key',
        'api_secret',
        'default_headers',
        'config',
        'docs_url',
        'free_tier_notes',
        'requires_key',
        'allow_local_host',
        'is_active',
        'sort_order',
        'rate_limit_rpm',
        'timeout_seconds',
        'cache_ttl_hours',
        'reliability_weight',
        'last_status',
        'last_latency_ms',
        'last_error',
        'last_checked_at',
    ];

    protected $hidden = [
        'api_key',
        'api_secret',
    ];

    protected function casts(): array
    {
        return [
            'category' => ProviderCategory::class,
            'connector_type' => ConnectorType::class,
            'auth_type' => AuthType::class,
            'api_key' => 'encrypted',
            'api_secret' => 'encrypted',
            'default_headers' => 'array',
            'config' => 'array',
            'requires_key' => 'boolean',
            'allow_local_host' => 'boolean',
            'is_active' => 'boolean',
            'reliability_weight' => 'float',
            'last_checked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleToWorkspace(Builder $query, ?int $workspaceId): Builder
    {
        return $query->where(function (Builder $q) use ($workspaceId): void {
            $q->whereNull('workspace_id');
            if ($workspaceId !== null) {
                $q->orWhere('workspace_id', $workspaceId);
            }
        });
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function hasSecret(): bool
    {
        return filled($this->api_key) || filled($this->api_secret);
    }

    public function isConfigured(): bool
    {
        if (! $this->requires_key) {
            return true;
        }

        return filled($this->api_key);
    }

    public function maskedApiKey(): ?string
    {
        $key = $this->api_key;
        if (! is_string($key) || $key === '') {
            return null;
        }

        $len = strlen($key);
        if ($len <= 8) {
            return str_repeat('•', $len);
        }

        return substr($key, 0, 4).str_repeat('•', max(6, $len - 8)).substr($key, -4);
    }

    /**
     * Build headers & query params safely without leaking keys to logs.
     *
     * @return array{headers: array<string, string>, query: array<string, string>}
     */
    public function authRequestOptions(): array
    {
        $headers = [
            'User-Agent' => (string) config('yunchosint.http.user_agent', 'yunchosint/1.0'),
            'Accept' => 'application/json',
        ];

        if (is_array($this->default_headers)) {
            foreach ($this->default_headers as $k => $v) {
                if (is_scalar($v)) {
                    $headers[$k] = (string) $v;
                }
            }
        }

        $query = [];
        $key = $this->api_key;

        if (filled($key)) {
            match ($this->auth_type) {
                AuthType::ApiKeyHeader => $headers[$this->auth_param_name ?: 'X-API-Key'] = (string) $key,
                AuthType::BearerToken => $headers['Authorization'] = 'Bearer '.$key,
                AuthType::QueryParam => $query[$this->auth_param_name ?: 'api_key'] = (string) $key,
                default => null,
            };
        }

        return ['headers' => $headers, 'query' => $query];
    }
}
