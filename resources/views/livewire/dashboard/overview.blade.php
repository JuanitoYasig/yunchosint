<div class="flex flex-col gap-6 p-6">
    <!-- Top Banner -->
    <div class="flex flex-col gap-4 rounded-2xl border border-zinc-200 bg-white p-6 md:flex-row md:items-center md:justify-between dark:border-zinc-800 dark:bg-zinc-900">
        <div class="space-y-1">
            <div class="inline-flex items-center gap-2 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-0.5 text-xs font-medium text-emerald-600 dark:text-emerald-400">
                <span class="size-1.5 rounded-full bg-emerald-500"></span>
                Sistema operativo · Fuentes abiertas &amp; ciberseguridad
            </div>
            <h1 class="text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Panel de Inteligencia <span class="text-cyan-500">yunchosint</span>
            </h1>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                Correlación multi-fuente, puntuación determinística explicable y gestión cifrada de APIs en un solo workspace.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ route('providers.index') }}" wire:navigate class="inline-flex items-center gap-2 rounded-lg border border-zinc-300 bg-white px-4 py-2 text-sm font-medium text-zinc-700 transition hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700">
                <flux:icon.cpu-chip class="size-4 text-cyan-500" />
                Gestionar APIs
            </a>
            <a href="{{ route('investigations.create') }}" wire:navigate class="inline-flex items-center gap-2 rounded-lg bg-cyan-500 px-4 py-2 text-sm font-semibold text-zinc-950 shadow-sm shadow-cyan-500/20 transition hover:bg-cyan-400">
                <flux:icon.plus class="size-4" />
                Nueva Investigación
            </a>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-center justify-between text-xs font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                <span>Investigaciones</span>
                <flux:icon.magnifying-glass class="size-4 text-cyan-500" />
            </div>
            <div class="mt-2 text-3xl font-bold text-zinc-900 dark:text-white">{{ $stats['total_investigations'] }}</div>
            <div class="mt-1 text-xs text-zinc-500">{{ $stats['running_investigations'] }} en ejecución</div>
        </div>

        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-center justify-between text-xs font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                <span>Mejor KPI promedio</span>
                <flux:icon.chart-bar class="size-4 text-emerald-500" />
            </div>
            <div class="mt-2 text-3xl font-bold text-emerald-600 dark:text-emerald-400">{{ number_format($stats['avg_top_score'], 1) }}%</div>
            <div class="mt-1 text-xs text-zinc-500">Scoring determinístico explicable</div>
        </div>

        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-center justify-between text-xs font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                <span>Proveedores activos</span>
                <flux:icon.cpu-chip class="size-4 text-violet-500" />
            </div>
            <div class="mt-2 text-3xl font-bold text-zinc-900 dark:text-white">
                {{ $stats['active_providers'] }}<span class="text-lg font-normal text-zinc-500">/{{ $stats['total_providers'] }}</span>
            </div>
            <div class="mt-1 text-xs text-zinc-500">{{ $stats['configured_keys'] }} con API key cifrada</div>
        </div>

        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-center justify-between text-xs font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                <span>Entidades &amp; Evidencia</span>
                <flux:icon.shield-check class="size-4 text-amber-500" />
            </div>
            <div class="mt-2 text-3xl font-bold text-zinc-900 dark:text-white">{{ $stats['total_entities'] }}</div>
            <div class="mt-1 text-xs text-zinc-500">{{ $stats['total_evidences'] }} capturas verificables (SHA-256)</div>
        </div>
    </div>

    <!-- AI Consumption & Free-Tier Quota Widget -->
    @php
        $reqBarColor = $aiUsage['request_pct'] >= 85 ? 'bg-red-500' : ($aiUsage['request_pct'] >= 60 ? 'bg-amber-500' : 'bg-emerald-500');
        $tokBarColor = $aiUsage['token_pct'] >= 85 ? 'bg-red-500' : ($aiUsage['token_pct'] >= 60 ? 'bg-amber-500' : 'bg-cyan-500');
    @endphp
    <div class="rounded-2xl border border-violet-500/25 bg-white p-5 dark:bg-zinc-900">
        <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-2.5">
                <div class="flex size-9 items-center justify-center rounded-xl bg-violet-500/15 text-violet-500">
                    <flux:icon.sparkles class="size-5" />
                </div>
                <div>
                    <h2 class="text-sm font-bold text-zinc-900 dark:text-white">Consumo y Tope Diario de IA (Gemini)</h2>
                    <p class="text-xs text-zinc-500">
                        Modelo activo: <span class="font-mono text-violet-500">{{ $aiUsage['model'] }}</span>
                        · Compactador MCP activo (roles anti-alucinación)
                    </p>
                </div>
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $aiUsage['configured'] ? 'bg-emerald-500/15 text-emerald-500' : 'bg-amber-500/15 text-amber-500' }}">
                {{ $aiUsage['configured'] ? 'API Conectada' : 'Sin API Key' }}
            </span>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <!-- Daily Requests % -->
            <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-800 dark:bg-zinc-950">
                <div class="flex items-center justify-between text-xs">
                    <span class="font-medium text-zinc-500">Peticiones hoy (RPD)</span>
                    <span class="font-mono font-bold text-zinc-900 dark:text-white">{{ number_format($aiUsage['request_pct'], 1) }}%</span>
                </div>
                <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-800">
                    <div class="h-full transition-all {{ $reqBarColor }}" style="width: {{ max(1, $aiUsage['request_pct']) }}%"></div>
                </div>
                <div class="mt-2 font-mono text-[11px] text-zinc-500">
                    {{ number_format($aiUsage['requests_today']) }} / {{ number_format($aiUsage['request_limit']) }} peticiones
                </div>
            </div>

            <!-- Daily Tokens % -->
            <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-800 dark:bg-zinc-950">
                <div class="flex items-center justify-between text-xs">
                    <span class="font-medium text-zinc-500">Tokens consumidos hoy</span>
                    <span class="font-mono font-bold text-zinc-900 dark:text-white">{{ number_format($aiUsage['token_pct'], 1) }}%</span>
                </div>
                <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-800">
                    <div class="h-full transition-all {{ $tokBarColor }}" style="width: {{ max(1, $aiUsage['token_pct']) }}%"></div>
                </div>
                <div class="mt-2 font-mono text-[11px] text-zinc-500">
                    {{ number_format($aiUsage['tokens_today']) }} / {{ number_format($aiUsage['token_limit']) }} tokens ref.
                </div>
            </div>

            <!-- MCP Token Savings -->
            <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-800 dark:bg-zinc-950">
                <div class="text-xs font-medium text-zinc-500">Ahorro con compactador MCP</div>
                <div class="mt-1 text-2xl font-bold text-cyan-500">~{{ number_format($aiUsage['saved_total']) }}</div>
                <div class="mt-1 text-[11px] text-zinc-500">
                    tokens ahorrados ({{ number_format($aiUsage['saved_today']) }} hoy) · Editable en Proveedores
                </div>
            </div>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <!-- Recent Investigations -->
        <div class="rounded-xl border border-zinc-200 bg-white lg:col-span-2 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-center justify-between border-b border-zinc-200 px-5 py-4 dark:border-zinc-800">
                <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">Investigaciones recientes</h2>
                <a href="{{ route('investigations.index') }}" wire:navigate class="text-xs font-medium text-cyan-500 hover:text-cyan-400">
                    Ver todas →
                </a>
            </div>

            <div class="divide-y divide-zinc-200 dark:divide-zinc-800">
                @forelse ($recentInvestigations as $inv)
                    @php $top = $inv->candidates->first(); @endphp
                    <a href="{{ route('investigations.show', $inv) }}" wire:navigate class="flex flex-col gap-3 px-5 py-4 transition hover:bg-zinc-50 sm:flex-row sm:items-center sm:justify-between dark:hover:bg-zinc-800/50">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-xs text-cyan-600 dark:text-cyan-400">{{ $inv->code }}</span>
                                <span class="rounded-full border border-zinc-300 px-2 py-0.5 text-[11px] font-medium text-zinc-600 dark:border-zinc-700 dark:text-zinc-300">
                                    {{ $inv->target_type->label() }}
                                </span>
                                <span class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-[11px] font-medium text-emerald-600 dark:text-emerald-400">
                                    {{ $inv->status->label() }}
                                </span>
                            </div>
                            <div class="mt-1 truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $inv->title }}</div>
                            <div class="mt-0.5 truncate text-xs text-zinc-500">{{ $inv->candidates_count }} resultado(s) · {{ $inv->created_at->diffForHumans() }}</div>
                        </div>

                        <div class="flex items-center gap-3">
                            @if ($top)
                                <div class="rounded-lg border px-3 py-1.5 text-center {{ $top->scoreColorClass() }}">
                                    <div class="text-sm font-bold leading-none">{{ number_format($top->match_score, 0) }}%</div>
                                    <div class="mt-0.5 text-[10px] uppercase tracking-wider opacity-80">Top Match</div>
                                </div>
                            @endif
                            <flux:icon.chevron-right class="size-4 text-zinc-400" />
                        </div>
                    </a>
                @empty
                    <div class="p-8 text-center text-sm text-zinc-500">
                        Aún no hay investigaciones. Crea la primera para ver el motor OSINT y el KPI porcentual en acción.
                    </div>
                @endforelse
            </div>
        </div>

        <!-- Provider Health Strip -->
        <div class="rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-center justify-between border-b border-zinc-200 px-5 py-4 dark:border-zinc-800">
                <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">Estado de conectores</h2>
                <a href="{{ route('providers.index') }}" wire:navigate class="text-xs font-medium text-cyan-500 hover:text-cyan-400">
                    Configurar →
                </a>
            </div>
            <div class="divide-y divide-zinc-200 dark:divide-zinc-800">
                @foreach ($providersHealth as $provider)
                    <div class="flex items-center justify-between px-5 py-3">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-lg border border-zinc-700/40 text-xs font-bold" style="background-color: {{ $provider->brand_color }}22; color: {{ $provider->brand_color }};">
                                {{ strtoupper(substr($provider->name, 0, 2)) }}
                            </span>
                            <div class="min-w-0">
                                <div class="truncate text-xs font-semibold text-zinc-900 dark:text-white">{{ $provider->name }}</div>
                                <div class="truncate text-[11px] text-zinc-500">{{ $provider->free_tier_notes ?? $provider->category->label() }}</div>
                            </div>
                        </div>

                        <div class="ms-2 shrink-0">
                            @if (! $provider->is_active)
                                <span class="rounded-full bg-zinc-500/10 px-2 py-0.5 text-[10px] font-medium text-zinc-500">OFF</span>
                            @elseif ($provider->requires_key && ! $provider->isConfigured())
                                <span class="rounded-full bg-amber-500/10 px-2 py-0.5 text-[10px] font-medium text-amber-500">Falta Key</span>
                            @elseif ($provider->last_status === 'ok')
                                <span class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-[10px] font-medium text-emerald-500">OK</span>
                            @else
                                <span class="rounded-full bg-cyan-500/10 px-2 py-0.5 text-[10px] font-medium text-cyan-500">Listo</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
