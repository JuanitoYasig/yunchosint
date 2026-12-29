<div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
            Nueva <span class="text-cyan-500">Investigación OSINT</span>
        </h1>
        <p class="text-sm text-zinc-600 dark:text-zinc-400">
            Ingresa texto libre, nombre, RUC, cédula sintética demo, dominio, username o una imagen. El planificador estructurado despacha los conectores activos y calcula el KPI de probabilidad explicable.
        </p>
    </div>

    <!-- Quick Examples -->
    <div class="flex flex-wrap items-center gap-2">
        <span class="text-xs font-medium text-zinc-500">Ejemplos rápidos:</span>
        <button wire:click="applyExample('person')" type="button" class="rounded-full border border-cyan-500/30 bg-cyan-500/10 px-3 py-1 text-xs font-medium text-cyan-600 transition hover:bg-cyan-500/20 dark:text-cyan-400">
            Persona (Santo Domingo · moto · demo)
        </button>
        <button wire:click="applyExample('company')" type="button" class="rounded-full border border-emerald-500/30 bg-emerald-500/10 px-3 py-1 text-xs font-medium text-emerald-600 transition hover:bg-emerald-500/20 dark:text-emerald-400">
            Empresa / SERCOP / SCVS
        </button>
        <button wire:click="applyExample('domain')" type="button" class="rounded-full border border-violet-500/30 bg-violet-500/10 px-3 py-1 text-xs font-medium text-violet-600 transition hover:bg-violet-500/20 dark:text-violet-400">
            Dominio Ciberseguridad (github.com)
        </button>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <!-- Main Form -->
        <form wire:submit="launch" class="space-y-5 rounded-2xl border border-zinc-200 bg-white p-6 lg:col-span-2 dark:border-zinc-800 dark:bg-zinc-900">
            <div>
                <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Título del caso (opcional)</label>
                <input wire:model="title" type="text" placeholder="Ej. Verificación de proveedor o análisis de dominio" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" />
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Consulta o información disponible *</label>
                <textarea wire:model="raw_input" rows="4" placeholder='Ejemplo: "Juan, 22 años, vive en Santo Domingo, tiene una moto" o "ejemplo.ec" o "Constructora Andina Quito"' class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2.5 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white"></textarea>
                @error('raw_input') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
            </div>

            <!-- Search Mode Selector (Credit Control) -->
            <div>
                <label class="mb-2 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Modo de búsqueda y control de créditos</label>
                <div class="grid gap-2.5 sm:grid-cols-3">
                    <button
                        wire:click="$set('search_mode', 'quick')"
                        type="button"
                        class="rounded-xl border p-3 text-left transition {{ $search_mode === 'quick' ? 'border-emerald-500 bg-emerald-500/10' : 'border-zinc-200 bg-zinc-50 hover:border-emerald-500/40 dark:border-zinc-800 dark:bg-zinc-950' }}"
                    >
                        <div class="flex items-center justify-between text-xs font-bold {{ $search_mode === 'quick' ? 'text-emerald-500' : 'text-zinc-700 dark:text-zinc-200' }}">
                            <span>Rápida</span>
                            <span class="rounded bg-emerald-500/15 px-1.5 py-0.5 text-[10px]">0 créditos</span>
                        </div>
                        <p class="mt-1 text-[11px] text-zinc-500">Solo APIs gratis ilimitadas (Wiki, GitHub, crt.sh, DNS, SCVS, SearXNG).</p>
                    </button>

                    <button
                        wire:click="$set('search_mode', 'standard')"
                        type="button"
                        class="rounded-xl border p-3 text-left transition {{ $search_mode === 'standard' ? 'border-cyan-500 bg-cyan-500/10' : 'border-zinc-200 bg-zinc-50 hover:border-cyan-500/40 dark:border-zinc-800 dark:bg-zinc-950' }}"
                    >
                        <div class="flex items-center justify-between text-xs font-bold {{ $search_mode === 'standard' ? 'text-cyan-500' : 'text-zinc-700 dark:text-zinc-200' }}">
                            <span>Estándar</span>
                            <span class="rounded bg-cyan-500/15 px-1.5 py-0.5 text-[10px]">Balanceada</span>
                        </div>
                        <p class="mt-1 text-[11px] text-zinc-500">Gratis + <strong>Serper.dev</strong> + <strong>Exa Neural</strong> (recomendada).</p>
                    </button>

                    <button
                        wire:click="$set('search_mode', 'deep')"
                        type="button"
                        class="rounded-xl border p-3 text-left transition {{ $search_mode === 'deep' ? 'border-violet-500 bg-violet-500/10' : 'border-zinc-200 bg-zinc-50 hover:border-violet-500/40 dark:border-zinc-800 dark:bg-zinc-950' }}"
                    >
                        <div class="flex items-center justify-between text-xs font-bold {{ $search_mode === 'deep' ? 'text-violet-500' : 'text-zinc-700 dark:text-zinc-200' }}">
                            <span>Profunda</span>
                            <span class="rounded bg-violet-500/15 px-1.5 py-0.5 text-[10px]">Todas</span>
                        </div>
                        <p class="mt-1 text-[11px] text-zinc-500">Suma <strong>Firecrawl v2</strong> + <strong>Tavily</strong> + imágenes y dorks sociales.</p>
                    </button>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Tipo de objetivo</label>
                    <select wire:model="target_type" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                        <option value="auto">Auto-detectar</option>
                        <option value="person">Persona (texto libre / username / demo)</option>
                        <option value="company">Empresa / RUC (SCVS + SERCOP)</option>
                        <option value="domain_username">Dominio / Username (Ciberseguridad)</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Finalidad del caso (LOPDP) *</label>
                    <select wire:model="purpose" class="w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                        @foreach ($purposes as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-300">Imagen opcional (análisis contextual con Gemini multimodal)</label>
                <input wire:model="evidence_image" type="file" accept="image/*" class="w-full rounded-lg border border-dashed border-zinc-300 bg-zinc-50 px-3 py-2 text-xs text-zinc-500 dark:border-zinc-700 dark:bg-zinc-950" />
                @error('evidence_image') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
            </div>

            <div class="flex items-center justify-between border-t border-zinc-200 pt-4 dark:border-zinc-800">
                <label class="flex items-center gap-2 text-xs text-zinc-600 dark:text-zinc-400">
                    <input wire:model="run_immediately" type="checkbox" class="rounded border-zinc-400" />
                    Ejecutar inmediatamente (ideal en local sin queue worker activo)
                </label>

                <button type="submit" wire:loading.attr="disabled" class="inline-flex items-center gap-2 rounded-lg bg-cyan-500 px-5 py-2.5 text-sm font-semibold text-zinc-950 shadow-sm shadow-cyan-500/20 transition hover:bg-cyan-400 disabled:opacity-60">
                    <span wire:loading.remove wire:target="launch">Ejecutar investigación</span>
                    <span wire:loading.flex wire:target="launch" class="items-center gap-2">
                        <svg class="size-4 animate-spin" viewBox="0 0 24 24" fill="none">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                        </svg>
                        Consultando fuentes reales...
                    </span>
                </button>
            </div>
        </form>

        <!-- Full-screen Tactical Loading Overlay with Circular Spinner & Skeleton Preview -->
        <div wire:loading.flex wire:target="launch" class="fixed inset-0 z-50 items-center justify-center bg-zinc-950/85 p-6 backdrop-blur-sm">
            <div class="w-full max-w-lg rounded-2xl border border-cyan-500/30 bg-zinc-900 p-6 shadow-2xl shadow-cyan-500/10">
                <div class="flex items-center gap-4">
                    <div class="relative flex size-14 shrink-0 items-center justify-center">
                        <div class="absolute inset-0 animate-spin rounded-full border-2 border-cyan-500/20 border-t-cyan-400"></div>
                        <div class="absolute inset-2 animate-spin rounded-full border-2 border-emerald-500/20 border-b-emerald-400" style="animation-direction: reverse; animation-duration: 1.4s;"></div>
                        <flux:icon.magnifying-glass class="size-5 text-cyan-400" />
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-white">Ejecutando investigación OSINT...</h3>
                        <p class="text-xs text-zinc-400">Planificando con IA (Gemini), consultando APIs públicas, redes, medios y correlacionando coincidencias.</p>
                    </div>
                </div>

                <!-- Skeleton preview rows -->
                <div class="mt-5 space-y-2.5">
                    @for ($sk = 0; $sk < 3; $sk++)
                        <div class="flex animate-pulse items-center gap-3 rounded-xl border border-zinc-800 bg-zinc-950/70 p-3">
                            <div class="size-10 rounded-lg bg-zinc-800"></div>
                            <div class="flex-1 space-y-2">
                                <div class="h-3 w-3/5 rounded bg-zinc-800"></div>
                                <div class="h-2 w-4/5 rounded bg-zinc-800/70"></div>
                            </div>
                            <div class="h-6 w-12 rounded-md bg-cyan-500/10"></div>
                        </div>
                    @endfor
                </div>
            </div>
        </div>

        <!-- Sidebar Preview of Active Pipeline -->
        <div class="space-y-4 rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
            <h2 class="text-sm font-bold text-zinc-900 dark:text-white">Pipeline activo</h2>

            <div class="rounded-xl border p-3 {{ $geminiReady ? 'border-violet-500/30 bg-violet-500/10' : 'border-zinc-200 bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-950' }}">
                <div class="flex items-center gap-2 text-xs font-semibold {{ $geminiReady ? 'text-violet-500' : 'text-zinc-600 dark:text-zinc-300' }}">
                    <flux:icon.sparkles class="size-4" />
                    {{ $geminiReady ? 'Google Gemini activo' : 'Planificador determinístico local' }}
                </div>
                <p class="mt-1 text-[11px] text-zinc-500">
                    {{ $geminiReady ? 'Se usarán máximo 2 llamadas (JSON plan + resumen ejecutivo).' : 'Configura tu API Key de Gemini en Proveedores y APIs para potenciar el análisis semántico e imágenes.' }}
                </p>
            </div>

            <div>
                <div class="mb-2 text-xs font-semibold text-zinc-600 dark:text-zinc-400">
                    Conectores listos ({{ $activeProviders->count() }})
                </div>
                <div class="space-y-1.5">
                    @foreach ($activeProviders as $provider)
                        <div class="flex items-center justify-between rounded-lg bg-zinc-50 px-2.5 py-1.5 text-xs dark:bg-zinc-950">
                            <span class="truncate font-medium text-zinc-700 dark:text-zinc-300">{{ $provider->name }}</span>
                            <span class="ms-2 shrink-0 text-[10px] text-zinc-500">{{ $provider->connector_type->label() }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
