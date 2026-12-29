<div class="flex flex-col gap-6 p-6">
    <!-- Header -->
    <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Dashboard de <span class="text-cyan-500">Proveedores y APIs</span>
            </h1>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                Agrega, edita, activa o prueba URLs y APIs sin tocar código. Todas las claves se almacenan cifradas (AES-256) y cada revelación queda auditada.
            </p>
        </div>

        <button wire:click="openCreate" type="button" class="inline-flex items-center gap-2 rounded-lg bg-cyan-500 px-4 py-2 text-sm font-semibold text-zinc-950 shadow-sm shadow-cyan-500/20 transition hover:bg-cyan-400">
            <flux:icon.plus class="size-4" />
            Agregar API / Herramienta
        </button>
    </div>

    <!-- Flash & Test Result Alerts -->
    @if ($flashMessage)
        <div class="flex items-center justify-between rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-700 dark:text-emerald-300">
            <span>{{ $flashMessage }}</span>
            <button wire:click="$set('flashMessage', null)" class="text-xs underline">Cerrar</button>
        </div>
    @endif

    @if ($testResult)
        <div class="flex flex-col justify-between gap-2 rounded-xl border px-4 py-3 text-sm sm:flex-row sm:items-center {{ $testResult['status'] === 'ok' ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300' }}">
            <div>
                <span class="font-semibold">{{ $testResult['provider_name'] }}:</span>
                {{ $testResult['message'] }}
                @if ($testResult['latency_ms'] > 0)
                    <span class="ms-2 font-mono text-xs opacity-80">({{ $testResult['latency_ms'] }} ms)</span>
                @endif
            </div>
            <button wire:click="$set('testResult', null)" class="text-xs underline">Cerrar</button>
        </div>
    @endif

    <!-- Stats Strip -->
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-zinc-200 bg-white px-4 py-3 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="text-xs text-zinc-500">Total registradas</div>
            <div class="text-2xl font-bold text-zinc-900 dark:text-white">{{ $counts['total'] }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white px-4 py-3 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="text-xs text-zinc-500">Activas</div>
            <div class="text-2xl font-bold text-emerald-500">{{ $counts['active'] }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white px-4 py-3 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="text-xs text-zinc-500">Claves cifradas guardadas</div>
            <div class="text-2xl font-bold text-cyan-500">{{ $counts['with_key'] }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white px-4 py-3 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="text-xs text-zinc-500">Pendientes de API Key</div>
            <div class="text-2xl font-bold text-amber-500">{{ $counts['missing_key'] }}</div>
        </div>
    </div>

    <!-- Filters -->
    <div class="flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-4 md:flex-row md:items-center dark:border-zinc-800 dark:bg-zinc-900">
        <div class="flex-1">
            <input wire:model.live.debounce.250ms="search" type="text" placeholder="Buscar por nombre, proveedor, slug o descripción..." class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm text-zinc-900 placeholder:text-zinc-500 focus:border-cyan-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" />
        </div>
        <select wire:model.live="categoryFilter" class="rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
            <option value="all">Todas las categorías</option>
            @foreach ($categories as $cat)
                <option value="{{ $cat->value }}">{{ $cat->label() }}</option>
            @endforeach
        </select>
        <select wire:model.live="statusFilter" class="rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
            <option value="all">Todos los estados</option>
            <option value="active">Activos</option>
            <option value="inactive">Inactivos</option>
            <option value="missing_key">Falta API Key</option>
        </select>
    </div>

    <!-- Provider Cards Grid -->
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($providers as $provider)
            <div wire:key="provider-{{ $provider->id }}" class="flex flex-col justify-between rounded-xl border bg-white p-5 transition dark:bg-zinc-900 {{ $provider->is_active ? 'border-zinc-200 dark:border-zinc-800' : 'border-zinc-200/60 opacity-75 dark:border-zinc-800/60' }}">
                <div>
                    <!-- Card Header with Logo/Brand -->
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-3">
                            @if ($provider->logo_url)
                                <img src="{{ $provider->logo_url }}" alt="{{ $provider->name }}" class="size-10 shrink-0 rounded-xl border border-zinc-700/40 bg-zinc-950 object-contain p-1" />
                            @else
                                <div class="flex size-10 shrink-0 items-center justify-center rounded-xl border border-zinc-700/30 font-bold" style="background-color: {{ $provider->brand_color }}20; color: {{ $provider->brand_color }};">
                                    @switch($provider->logo_icon)
                                        @case('sparkles') <flux:icon.sparkles class="size-5" /> @break
                                        @case('shield-check') <flux:icon.shield-check class="size-5" /> @break
                                        @case('globe-alt') <flux:icon.globe-alt class="size-5" /> @break
                                        @case('building-office-2') <flux:icon.building-office-2 class="size-5" /> @break
                                        @case('command-line') <flux:icon.command-line class="size-5" /> @break
                                        @case('magnifying-glass') <flux:icon.magnifying-glass class="size-5" /> @break
                                        @case('map-pin') <flux:icon.map-pin class="size-5" /> @break
                                        @case('identification') <flux:icon.identification class="size-5" /> @break
                                        @case('clock') <flux:icon.clock class="size-5" /> @break
                                        @case('user-circle') <flux:icon.user-circle class="size-5" /> @break
                                        @case('link') <flux:icon.link class="size-5" /> @break
                                        @default <flux:icon.cpu-chip class="size-5" />
                                    @endswitch
                                </div>
                            @endif

                            <div class="min-w-0">
                                <h3 class="truncate text-sm font-bold text-zinc-900 dark:text-white">{{ $provider->name }}</h3>
                                <p class="truncate text-xs text-zinc-500">{{ $provider->vendor ?: $provider->slug }}</p>
                            </div>
                        </div>

                        <!-- Toggle On/Off -->
                        <button wire:click="toggleActive({{ $provider->id }})" type="button" title="Activar / Desactivar" class="relative inline-flex h-5 w-9 shrink-0 cursor-pointer items-center rounded-full transition {{ $provider->is_active ? 'bg-emerald-500' : 'bg-zinc-300 dark:bg-zinc-700' }}">
                            <span class="inline-block size-3.5 transform rounded-full bg-white transition {{ $provider->is_active ? 'translate-x-4.5' : 'translate-x-1' }}"></span>
                        </button>
                    </div>

                    <!-- Tags -->
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        <span class="rounded-md bg-zinc-100 px-2 py-0.5 text-[11px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                            {{ $provider->category->label() }}
                        </span>
                        <span class="rounded-md border border-zinc-200 px-2 py-0.5 text-[11px] text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                            {{ $provider->connector_type->label() }}
                        </span>
                        @if ($provider->requires_key && ! $provider->isConfigured())
                            <span class="rounded-md bg-amber-500/15 px-2 py-0.5 text-[11px] font-semibold text-amber-600 dark:text-amber-400">
                                Requiere Key
                            </span>
                        @elseif ($provider->hasSecret())
                            <span class="rounded-md bg-emerald-500/15 px-2 py-0.5 text-[11px] font-semibold text-emerald-600 dark:text-emerald-400">
                                Key cifrada
                            </span>
                        @endif
                    </div>

                    <p class="mt-3 line-clamp-2 text-xs text-zinc-600 dark:text-zinc-400">{{ $provider->description }}</p>

                    <div class="mt-3 space-y-1 rounded-lg bg-zinc-50 p-2.5 text-[11px] dark:bg-zinc-950">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-zinc-500">URL:</span>
                            <span class="truncate font-mono text-zinc-700 dark:text-zinc-300">{{ $provider->base_url }}</span>
                        </div>
                        @if ($provider->free_tier_notes)
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-zinc-500">Cuota:</span>
                                <span class="truncate text-cyan-600 dark:text-cyan-400">{{ $provider->free_tier_notes }}</span>
                            </div>
                        @endif
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-zinc-500">Estado:</span>
                            <span class="font-mono {{ $provider->last_status === 'ok' ? 'text-emerald-500' : ($provider->last_status === 'error' || $provider->last_status === 'unauthorized' ? 'text-amber-500' : 'text-zinc-400') }}">
                                {{ strtoupper($provider->last_status) }}
                                @if ($provider->last_latency_ms !== null) · {{ $provider->last_latency_ms }}ms @endif
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Actions -->
                <div class="mt-4 flex items-center justify-between gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-800">
                    <div class="flex items-center gap-2">
                        <button wire:click="openEdit({{ $provider->id }})" type="button" class="inline-flex items-center gap-1 rounded-lg border border-zinc-300 px-2.5 py-1.5 text-xs font-medium text-zinc-700 transition hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800">
                            <flux:icon.pencil-square class="size-3.5" />
                            Configurar
                        </button>
                        <button wire:click="testConnection({{ $provider->id }})" wire:loading.attr="disabled" wire:target="testConnection({{ $provider->id }})" type="button" class="inline-flex items-center gap-1 rounded-lg border border-cyan-500/30 bg-cyan-500/10 px-2.5 py-1.5 text-xs font-medium text-cyan-600 transition hover:bg-cyan-500/20 dark:text-cyan-400">
                            <flux:icon.bolt class="size-3.5" />
                            Probar
                        </button>
                    </div>

                    <div class="flex items-center gap-1.5">
                        @if ($provider->docs_url)
                            <a href="{{ $provider->docs_url }}" target="_blank" rel="noopener noreferrer" class="rounded-lg p-1.5 text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 dark:hover:bg-zinc-800 dark:hover:text-white" title="Documentación oficial">
                                <flux:icon.arrow-top-right-on-square class="size-4" />
                            </a>
                        @endif
                        @if ($provider->workspace_id !== null)
                            <button wire:click="deleteCustomProvider({{ $provider->id }})" wire:confirm="¿Eliminar este proveedor personalizado?" type="button" class="rounded-lg p-1.5 text-zinc-500 hover:bg-red-500/10 hover:text-red-500" title="Eliminar">
                                <flux:icon.trash class="size-4" />
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="col-span-full rounded-xl border border-dashed border-zinc-300 p-10 text-center text-sm text-zinc-500 dark:border-zinc-700">
                No se encontraron proveedores con ese filtro.
            </div>
        @endforelse
    </div>

    <!-- Create / Edit Modal -->
    @if ($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-xs">
            <div class="max-h-[90vh] w-full max-w-3xl overflow-y-auto rounded-2xl border border-zinc-200 bg-white shadow-2xl dark:border-zinc-800 dark:bg-zinc-900">
                <div class="sticky top-0 z-10 flex items-center justify-between border-b border-zinc-200 bg-white px-6 py-4 dark:border-zinc-800 dark:bg-zinc-900">
                    <div>
                        <h2 class="text-lg font-bold text-zinc-900 dark:text-white">
                            {{ $editingId ? 'Configurar proveedor / API' : 'Agregar nuevo proveedor / herramienta' }}
                        </h2>
                        <p class="text-xs text-zinc-500">Las claves se guardan cifradas en MySQL y nunca se exportan en PDF/JSON.</p>
                    </div>
                    <button wire:click="$set('showModal', false)" type="button" class="rounded-lg p-1.5 text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800">
                        <flux:icon.x-mark class="size-5" />
                    </button>
                </div>

                <form wire:submit="save" class="space-y-5 p-6">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Nombre visible *</label>
                            <input wire:model="name" type="text" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" placeholder="Ej. Google Gemini AI" />
                            @error('name') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Slug único *</label>
                            <input wire:model="slug" type="text" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 font-mono text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" placeholder="mi_api_custom" />
                            @error('slug') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Proveedor / Marca</label>
                            <input wire:model="vendor" type="text" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" placeholder="Ej. Google, GitHub, SERCOP" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Categoría *</label>
                            <select wire:model="category" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                                @foreach ($categories as $cat)
                                    <option value="{{ $cat->value }}">{{ $cat->label() }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Icono del proveedor</label>
                            <select wire:model="logo_icon" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                                @foreach ($iconOptions as $iconKey => $iconLabel)
                                    <option value="{{ $iconKey }}">{{ $iconLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Color de marca</label>
                            <div class="flex items-center gap-2">
                                <input wire:model="brand_color" type="color" class="h-9 w-12 cursor-pointer rounded border border-zinc-300 bg-transparent dark:border-zinc-700" />
                                <input wire:model="brand_color" type="text" class="flex-1 rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 font-mono text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" />
                            </div>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">URL del logo personalizado (opcional)</label>
                            <input wire:model="logo_url" type="url" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" placeholder="https://.../logo.png" />
                            @error('logo_url') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                        </div>

                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Descripción</label>
                            <textarea wire:model="description" rows="2" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white"></textarea>
                        </div>
                    </div>

                    <!-- Endpoint & Auth -->
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-800 dark:bg-zinc-950/60">
                        <h3 class="mb-3 text-xs font-bold uppercase tracking-wider text-cyan-500">Conexión y Autenticación</h3>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">URL Base *</label>
                                <input wire:model="base_url" type="url" class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-white" placeholder="https://api.ejemplo.com" />
                                @error('base_url') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Plantilla endpoint</label>
                                <input wire:model="endpoint_template" type="text" class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-xs dark:border-zinc-700 dark:bg-zinc-900 dark:text-white" placeholder="/search?q={query}" />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">URL Health Check</label>
                                <input wire:model="health_endpoint" type="url" class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-xs dark:border-zinc-700 dark:bg-zinc-900 dark:text-white" placeholder="https://api.ejemplo.com/health" />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Tipo de conector</label>
                                <select wire:model="connector_type" class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
                                    @foreach ($connectorTypes as $ct)
                                        <option value="{{ $ct->value }}">{{ $ct->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Método HTTP</label>
                                <select wire:model="http_method" class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
                                    <option value="GET">GET</option>
                                    <option value="POST">POST</option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Tipo de autenticación</label>
                                <select wire:model="auth_type" class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
                                    @foreach ($authTypes as $at)
                                        <option value="{{ $at->value }}">{{ $at->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Nombre de cabecera / parámetro</label>
                                <input wire:model="auth_param_name" type="text" class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-xs dark:border-zinc-700 dark:bg-zinc-900 dark:text-white" placeholder="X-API-Key / key" />
                            </div>

                            <!-- Encrypted API Key with Show/Hide Toggle -->
                            <div class="sm:col-span-2">
                                <div class="mb-1 flex items-center justify-between">
                                    <label class="text-xs font-medium text-zinc-600 dark:text-zinc-300">
                                        API Key (cifrada en BD)
                                    </label>
                                    @if ($editingProvider?->hasSecret())
                                        <span class="font-mono text-[11px] text-emerald-500">
                                            Guardada: {{ $editingProvider->maskedApiKey() }}
                                        </span>
                                    @endif
                                </div>
                                <div class="flex gap-2">
                                    <input
                                        wire:model="api_key"
                                        type="{{ $reveal_api_key ? 'text' : 'password' }}"
                                        autocomplete="new-password"
                                        class="flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"
                                        placeholder="{{ $editingProvider?->hasSecret() ? 'Dejar vacío para mantener la clave actual' : 'Pega aquí tu API Key' }}"
                                    />
                                    <button
                                        wire:click="toggleRevealApiKey"
                                        type="button"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700"
                                        title="Mostrar u ocultar clave (acción auditada)"
                                    >
                                        @if ($reveal_api_key)
                                            <flux:icon.eye-slash class="size-4" /> Ocultar
                                        @else
                                            <flux:icon.eye class="size-4" /> Ver
                                        @endif
                                    </button>
                                </div>
                            </div>

                            <!-- Optional API Secret with Show/Hide Toggle -->
                            <div class="sm:col-span-2">
                                <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">API Secret / Token secundario (opcional)</label>
                                <div class="flex gap-2">
                                    <input
                                        wire:model="api_secret"
                                        type="{{ $reveal_api_secret ? 'text' : 'password' }}"
                                        autocomplete="new-password"
                                        class="flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"
                                        placeholder="Opcional"
                                    />
                                    <button wire:click="toggleRevealApiSecret" type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">
                                        @if ($reveal_api_secret)
                                            <flux:icon.eye-slash class="size-4" /> Ocultar
                                        @else
                                            <flux:icon.eye class="size-4" /> Ver
                                        @endif
                                    </button>
                                </div>
                            </div>

                            @if ($editingProvider?->hasSecret())
                                <label class="flex items-center gap-2 text-xs text-red-500 sm:col-span-2">
                                    <input wire:model="clear_existing_key" type="checkbox" class="rounded border-zinc-400" />
                                    Eliminar las claves guardadas al guardar cambios
                                </label>
                            @endif
                        </div>
                    </div>

                    <!-- Advanced JSON & Limits -->
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Cabeceras adicionales (JSON)</label>
                            <textarea wire:model="default_headers_json" rows="2" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 font-mono text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" placeholder='{"Accept-Language": "es-EC"}'></textarea>
                            @error('default_headers_json') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Config extra (JSON, ej. modelo Gemini)</label>
                            <textarea wire:model="config_json" rows="2" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 font-mono text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" placeholder='{"model": "gemini-2.5-flash-lite"}'></textarea>
                            @error('config_json') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-4">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Rate limit (RPM)</label>
                            <input wire:model="rate_limit_rpm" type="number" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Timeout (seg)</label>
                            <input wire:model="timeout_seconds" type="number" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Caché TTL (horas)</label>
                            <input wire:model="cache_ttl_hours" type="number" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Peso confiab. (0.1-1)</label>
                            <input wire:model="reliability_weight" type="number" step="0.05" min="0.1" max="1" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" />
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">URL Documentación</label>
                            <input wire:model="docs_url" type="url" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Notas de cuota gratuita</label>
                            <input wire:model="free_tier_notes" type="text" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" />
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-5 text-xs text-zinc-600 dark:text-zinc-300">
                        <label class="flex items-center gap-2">
                            <input wire:model="is_active" type="checkbox" class="rounded border-zinc-400" />
                            Activo para búsquedas
                        </label>
                        <label class="flex items-center gap-2">
                            <input wire:model="requires_key" type="checkbox" class="rounded border-zinc-400" />
                            Requiere API Key
                        </label>
                        <label class="flex items-center gap-2">
                            <input wire:model="allow_local_host" type="checkbox" class="rounded border-zinc-400" />
                            Permitir host local (solo Docker/SearXNG propio)
                        </label>
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-zinc-200 pt-4 dark:border-zinc-800">
                        <button wire:click="$set('showModal', false)" type="button" class="rounded-lg border border-zinc-300 px-4 py-2 text-sm font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800">
                            Cancelar
                        </button>
                        <button type="submit" class="rounded-lg bg-cyan-500 px-5 py-2 text-sm font-semibold text-zinc-950 hover:bg-cyan-400">
                            {{ $editingId ? 'Guardar cambios' : 'Registrar proveedor' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
