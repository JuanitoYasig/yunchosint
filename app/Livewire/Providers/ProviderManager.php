<?php

declare(strict_types=1);

namespace App\Livewire\Providers;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Providers\Actions\TestProviderConnectionAction;
use App\Modules\Providers\Enums\AuthType;
use App\Modules\Providers\Enums\ConnectorType;
use App\Modules\Providers\Enums\ProviderCategory;
use App\Modules\Providers\Models\ApiProvider;
use App\Modules\Providers\Services\ProviderIconRegistry;
use App\Modules\Providers\Services\UrlSafetyValidator;
use App\Modules\Tenancy\Models\Workspace;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Proveedores y APIs — yunchosint')]
class ProviderManager extends Component
{
    public string $search = '';

    public string $categoryFilter = 'all';

    public string $statusFilter = 'all';

    // Modal state
    public bool $showModal = false;

    public ?int $editingId = null;

    // Form fields
    public string $name = '';

    public string $slug = '';

    public string $vendor = '';

    public string $category = 'cyber_osint';

    public string $connector_type = 'api_rest';

    public string $adapter_key = 'generic_rest';

    public string $logo_icon = 'cpu-chip';

    public string $logo_url = '';

    public string $brand_color = '#06b6d4';

    public string $description = '';

    public string $base_url = '';

    public string $endpoint_template = '';

    public string $health_endpoint = '';

    public string $http_method = 'GET';

    public string $auth_type = 'none';

    public string $auth_param_name = '';

    public string $api_key = '';

    public string $api_secret = '';

    public bool $clear_existing_key = false;

    public bool $reveal_api_key = false;

    public bool $reveal_api_secret = false;

    public string $default_headers_json = '';

    public string $config_json = '';

    public string $docs_url = '';

    public string $free_tier_notes = '';

    public bool $requires_key = false;

    public bool $allow_local_host = false;

    public bool $is_active = true;

    public int $rate_limit_rpm = 30;

    public int $timeout_seconds = 15;

    public int $cache_ttl_hours = 24;

    public float $reliability_weight = 0.75;

    /** @var array<string, mixed>|null */
    public ?array $testResult = null;

    public ?string $flashMessage = null;

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showModal = true;
    }

    public function openEdit(int $providerId): void
    {
        $workspaceId = Auth::user()->ensureWorkspace()->id;
        $provider = ApiProvider::visibleToWorkspace($workspaceId)->findOrFail($providerId);
        $this->authorizeProviderMutation($provider, $workspaceId);

        $this->resetForm();
        $this->editingId = $provider->id;
        $this->name = $provider->name;
        $this->slug = $provider->slug;
        $this->vendor = (string) ($provider->vendor ?? '');
        $this->category = $provider->category->value;
        $this->connector_type = $provider->connector_type->value;
        $this->adapter_key = $provider->adapter_key;
        $this->logo_icon = (string) ($provider->logo_icon ?: ProviderIconRegistry::defaultForSlug($provider->slug));
        $this->logo_url = (string) ($provider->logo_url ?? '');
        $this->brand_color = (string) ($provider->brand_color ?: '#06b6d4');
        $this->description = (string) ($provider->description ?? '');
        $this->base_url = $provider->base_url;
        $this->endpoint_template = (string) ($provider->endpoint_template ?? '');
        $this->health_endpoint = (string) ($provider->health_endpoint ?? '');
        $this->http_method = $provider->http_method;
        $this->auth_type = $provider->auth_type->value;
        $this->auth_param_name = (string) ($provider->auth_param_name ?? '');
        // Keep inputs blank by default unless user clicks "Mostrar"
        $this->api_key = '';
        $this->api_secret = '';
        $this->default_headers_json = $provider->default_headers ? (json_encode($provider->default_headers, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '') : '';
        $this->config_json = $provider->config ? (json_encode($provider->config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '') : '';
        $this->docs_url = (string) ($provider->docs_url ?? '');
        $this->free_tier_notes = (string) ($provider->free_tier_notes ?? '');
        $this->requires_key = $provider->requires_key;
        $this->allow_local_host = $provider->allow_local_host;
        $this->is_active = $provider->is_active;
        $this->rate_limit_rpm = $provider->rate_limit_rpm;
        $this->timeout_seconds = $provider->timeout_seconds;
        $this->cache_ttl_hours = $provider->cache_ttl_hours;
        $this->reliability_weight = $provider->reliability_weight;

        $this->showModal = true;
    }

    public function toggleRevealApiKey(AuditLogger $auditLogger): void
    {
        $this->reveal_api_key = ! $this->reveal_api_key;

        if ($this->reveal_api_key && $this->editingId && $this->api_key === '') {
            $workspaceId = Auth::user()->ensureWorkspace()->id;
            $provider = ApiProvider::visibleToWorkspace($workspaceId)->find($this->editingId);
            if ($provider && filled($provider->api_key)) {
                $this->authorizeProviderMutation($provider, $workspaceId);
                $this->api_key = (string) $provider->api_key;
                $auditLogger->log('provider.secret_revealed', $provider, ['field' => 'api_key', 'provider_slug' => $provider->slug]);
            }
        }
    }

    public function toggleRevealApiSecret(AuditLogger $auditLogger): void
    {
        $this->reveal_api_secret = ! $this->reveal_api_secret;

        if ($this->reveal_api_secret && $this->editingId && $this->api_secret === '') {
            $workspaceId = Auth::user()->ensureWorkspace()->id;
            $provider = ApiProvider::visibleToWorkspace($workspaceId)->find($this->editingId);
            if ($provider && filled($provider->api_secret)) {
                $this->authorizeProviderMutation($provider, $workspaceId);
                $this->api_secret = (string) $provider->api_secret;
                $auditLogger->log('provider.secret_revealed', $provider, ['field' => 'api_secret', 'provider_slug' => $provider->slug]);
            }
        }
    }

    public function save(UrlSafetyValidator $urlValidator, AuditLogger $auditLogger): void
    {
        $workspaceId = Auth::user()->ensureWorkspace()->id;

        if ($this->slug === '' && $this->name !== '') {
            $this->slug = Str::slug($this->name, '_');
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'max:100',
                'regex:/^[a-z0-9_\-]+$/',
                Rule::unique('api_providers', 'slug')
                    ->ignore($this->editingId)
                    ->where(fn ($q) => $this->editingId === null ? $q->where('workspace_id', $workspaceId) : $q),
            ],
            'vendor' => ['nullable', 'string', 'max:100'],
            'category' => ['required', Rule::enum(ProviderCategory::class)],
            'connector_type' => ['required', Rule::enum(ConnectorType::class)],
            'adapter_key' => ['required', 'string', 'max:80'],
            'logo_icon' => ['nullable', 'string', 'max:80'],
            'logo_url' => ['nullable', 'url', 'max:500'],
            'brand_color' => ['required', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:1000'],
            'base_url' => ['required', 'url', 'max:500'],
            'endpoint_template' => ['nullable', 'string', 'max:600'],
            'health_endpoint' => ['nullable', 'url', 'max:500'],
            'http_method' => ['required', Rule::in(['GET', 'POST'])],
            'auth_type' => ['required', Rule::enum(AuthType::class)],
            'auth_param_name' => ['nullable', 'string', 'max:100'],
            'docs_url' => ['nullable', 'url', 'max:500'],
            'free_tier_notes' => ['nullable', 'string', 'max:255'],
            'rate_limit_rpm' => ['required', 'integer', 'min:1', 'max:600'],
            'timeout_seconds' => ['required', 'integer', 'min:2', 'max:60'],
            'cache_ttl_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'reliability_weight' => ['required', 'numeric', 'min:0.1', 'max:1.0'],
        ]);

        if (! $urlValidator->isSafe($this->base_url, $this->allow_local_host)) {
            $this->addError('base_url', 'URL bloqueada por protección SSRF. Usa HTTP/HTTPS público o activa "Permitir host local" solo para SearXNG.');

            return;
        }

        if ($this->health_endpoint !== '' && ! $urlValidator->isSafe($this->health_endpoint, $this->allow_local_host)) {
            $this->addError('health_endpoint', 'Health URL bloqueada por protección SSRF.');

            return;
        }

        $headers = null;
        if (trim($this->default_headers_json) !== '') {
            $decoded = json_decode($this->default_headers_json, true);
            if (! is_array($decoded)) {
                $this->addError('default_headers_json', 'Cabeceras JSON inválidas.');

                return;
            }
            $headers = $decoded;
        }

        $config = null;
        if (trim($this->config_json) !== '') {
            $decoded = json_decode($this->config_json, true);
            if (! is_array($decoded)) {
                $this->addError('config_json', 'Configuración JSON inválida.');

                return;
            }
            $config = $decoded;
        }

        $data = [
            ...$validated,
            'default_headers' => $headers,
            'config' => $config,
            'requires_key' => $this->requires_key,
            'allow_local_host' => $this->allow_local_host,
            'is_active' => $this->is_active,
        ];

        if ($this->allow_local_host && ! $this->isPrimaryWorkspaceOwner($workspaceId)) {
            $this->addError('allow_local_host', 'Solo el administrador principal puede habilitar hosts locales.');

            return;
        }

        if ($this->editingId) {
            $provider = ApiProvider::visibleToWorkspace($workspaceId)->findOrFail($this->editingId);
            $this->authorizeProviderMutation($provider, $workspaceId);
            if ($this->clear_existing_key) {
                $data['api_key'] = null;
                $data['api_secret'] = null;
            } else {
                if (trim($this->api_key) !== '') {
                    $data['api_key'] = trim($this->api_key);
                }
                if (trim($this->api_secret) !== '') {
                    $data['api_secret'] = trim($this->api_secret);
                }
            }
            $provider->update($data);
            $auditLogger->log('provider.updated', $provider, ['slug' => $provider->slug, 'key_changed' => trim($this->api_key) !== '']);
            $this->flashMessage = "Proveedor \"{$provider->name}\" actualizado correctamente.";
        } else {
            $data['workspace_id'] = $workspaceId;
            if (trim($this->api_key) !== '') {
                $data['api_key'] = trim($this->api_key);
            }
            if (trim($this->api_secret) !== '') {
                $data['api_secret'] = trim($this->api_secret);
            }
            $provider = ApiProvider::create($data);
            $auditLogger->log('provider.created', $provider, ['slug' => $provider->slug]);
            $this->flashMessage = "Proveedor \"{$provider->name}\" agregado al catálogo.";
        }

        $this->showModal = false;
        $this->resetForm();
    }

    public function toggleActive(int $providerId, AuditLogger $auditLogger): void
    {
        $workspaceId = Auth::user()->ensureWorkspace()->id;
        $provider = ApiProvider::visibleToWorkspace($workspaceId)->findOrFail($providerId);
        $this->authorizeProviderMutation($provider, $workspaceId);
        $provider->update(['is_active' => ! $provider->is_active]);

        $auditLogger->log('provider.toggled', $provider, [
            'slug' => $provider->slug,
            'is_active' => $provider->is_active,
        ]);
    }

    public function testConnection(int $providerId, TestProviderConnectionAction $tester): void
    {
        $workspaceId = Auth::user()->ensureWorkspace()->id;
        $provider = ApiProvider::visibleToWorkspace($workspaceId)->findOrFail($providerId);
        $this->authorizeProviderMutation($provider, $workspaceId);
        $result = $tester->execute($provider);

        $this->testResult = [
            'provider_id' => $provider->id,
            'provider_name' => $provider->name,
            ...$result,
        ];
    }

    public function deleteCustomProvider(int $providerId, AuditLogger $auditLogger): void
    {
        $workspaceId = Auth::user()->ensureWorkspace()->id;
        $provider = ApiProvider::where('workspace_id', $workspaceId)->findOrFail($providerId);
        $name = $provider->name;
        $auditLogger->log('provider.deleted', $provider, ['slug' => $provider->slug]);
        $provider->delete();
        $this->flashMessage = "Proveedor personalizado \"{$name}\" eliminado.";
    }

    private function authorizeProviderMutation(ApiProvider $provider, int $workspaceId): void
    {
        if ($provider->workspace_id === null) {
            abort_unless($this->isPrimaryWorkspaceOwner($workspaceId), 403, 'Solo el administrador principal puede modificar o ver claves de proveedores globales.');

            return;
        }

        abort_unless($provider->workspace_id === $workspaceId, 403);
    }

    private function isPrimaryWorkspaceOwner(int $workspaceId): bool
    {
        $primaryWorkspace = Workspace::orderBy('id')->first();

        return $primaryWorkspace !== null
            && $primaryWorkspace->id === $workspaceId
            && $primaryWorkspace->owner_id === Auth::id();
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->name = '';
        $this->slug = '';
        $this->vendor = '';
        $this->category = 'cyber_osint';
        $this->connector_type = 'api_rest';
        $this->adapter_key = 'generic_rest';
        $this->logo_icon = 'cpu-chip';
        $this->logo_url = '';
        $this->brand_color = '#06b6d4';
        $this->description = '';
        $this->base_url = '';
        $this->endpoint_template = '';
        $this->health_endpoint = '';
        $this->http_method = 'GET';
        $this->auth_type = 'none';
        $this->auth_param_name = '';
        $this->api_key = '';
        $this->api_secret = '';
        $this->clear_existing_key = false;
        $this->reveal_api_key = false;
        $this->reveal_api_secret = false;
        $this->default_headers_json = '';
        $this->config_json = '';
        $this->docs_url = '';
        $this->free_tier_notes = '';
        $this->requires_key = false;
        $this->allow_local_host = false;
        $this->is_active = true;
        $this->rate_limit_rpm = 30;
        $this->timeout_seconds = 15;
        $this->cache_ttl_hours = 24;
        $this->reliability_weight = 0.75;
    }

    public function render(): View
    {
        $workspaceId = Auth::user()->ensureWorkspace()->id;

        $query = ApiProvider::visibleToWorkspace($workspaceId)->orderBy('sort_order')->orderBy('name');

        if ($this->search !== '') {
            $term = '%'.$this->search.'%';
            $query->where(function ($q) use ($term): void {
                $q->where('name', 'like', $term)
                    ->orWhere('vendor', 'like', $term)
                    ->orWhere('slug', 'like', $term)
                    ->orWhere('description', 'like', $term);
            });
        }

        if ($this->categoryFilter !== 'all') {
            $query->where('category', $this->categoryFilter);
        }

        if ($this->statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($this->statusFilter === 'inactive') {
            $query->where('is_active', false);
        } elseif ($this->statusFilter === 'missing_key') {
            $query->where('requires_key', true)->whereNull('api_key');
        }

        $providers = $query->get();

        $allProviders = ApiProvider::visibleToWorkspace($workspaceId)->get();
        $editingProvider = $this->editingId ? ApiProvider::visibleToWorkspace($workspaceId)->find($this->editingId) : null;

        return view('livewire.providers.provider-manager', [
            'providers' => $providers,
            'editingProvider' => $editingProvider,
            'categories' => ProviderCategory::cases(),
            'connectorTypes' => ConnectorType::cases(),
            'authTypes' => AuthType::cases(),
            'iconOptions' => ProviderIconRegistry::options(),
            'counts' => [
                'total' => $allProviders->count(),
                'active' => $allProviders->where('is_active', true)->count(),
                'with_key' => $allProviders->filter(fn (ApiProvider $p): bool => $p->hasSecret())->count(),
                'missing_key' => $allProviders->filter(fn (ApiProvider $p): bool => $p->requires_key && ! $p->isConfigured())->count(),
            ],
        ]);
    }
}
