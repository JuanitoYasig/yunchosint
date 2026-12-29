<div class="flex flex-col gap-6 p-6" @if ($isRunning) wire:poll.2s @endif>
    <!-- Header -->
    <div class="flex flex-col gap-4 rounded-2xl border border-zinc-200 bg-white p-6 lg:flex-row lg:items-start lg:justify-between dark:border-zinc-800 dark:bg-zinc-900">
        <div class="flex min-w-0 flex-1 flex-col gap-4 sm:flex-row sm:items-start">
            @if ($investigation->image_path)
                <a href="{{ route('investigations.image', $investigation) }}" target="_blank" class="shrink-0 overflow-hidden rounded-xl border border-cyan-500/30 bg-zinc-950" title="Imagen adjunta escaneada por Gemini">
                    <img src="{{ route('investigations.image', $investigation) }}" alt="Evidencia visual" class="size-24 object-cover transition hover:scale-105" />
                </a>
            @endif

            <div class="min-w-0 flex-1 space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('investigations.index') }}" wire:navigate class="text-xs text-zinc-500 hover:text-cyan-500">← Investigaciones</a>
                    @if ($investigation->parent)
                        <span class="text-zinc-600">/</span>
                        <a href="{{ route('investigations.show', $investigation->parent) }}" wire:navigate class="rounded-full border border-violet-500/30 bg-violet-500/10 px-2 py-0.5 font-mono text-[10px] font-semibold text-violet-400 hover:bg-violet-500/20">
                            ↖ Caso padre: {{ $investigation->parent->code }}
                        </a>
                    @endif
                    <span class="text-zinc-600">/</span>
                    <span class="font-mono text-xs font-semibold text-cyan-500">{{ $investigation->code }}</span>
                    <span class="rounded-full bg-zinc-100 px-2.5 py-0.5 text-[11px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                        {{ $investigation->target_type->label() }}
                    </span>
                    <span class="rounded-full bg-violet-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-violet-500">
                        {{ $investigation->searchModeLabel() }}
                    </span>
                    <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $isRunning ? 'bg-cyan-500/15 text-cyan-500' : 'bg-emerald-500/15 text-emerald-500' }}">
                        {{ $investigation->status->label() }}
                    </span>
                </div>
                @if ($investigation->pivot_clue)
                    <div class="inline-flex items-center gap-1.5 rounded-md bg-violet-500/10 px-2.5 py-1 font-mono text-[11px] text-violet-400">
                        Pivote desde: {{ $investigation->pivot_clue }}
                    </div>
                @endif

                <h1 class="text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">{{ $investigation->title }}</h1>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">
                    <span class="font-medium text-zinc-500">Consulta:</span> "{{ $investigation->raw_input }}"
                </p>
                <div class="flex flex-wrap gap-3 text-[11px] text-zinc-500">
                    <span>Finalidad: <strong class="text-zinc-700 dark:text-zinc-300">{{ $purposes[$investigation->purpose] ?? $investigation->purpose }}</strong></span>
                    <span>Planificador: <strong class="font-mono text-violet-500">{{ $investigation->ai_provider_used ?: 'local' }}</strong></span>
                    <span>Consultas: <strong>{{ $investigation->completed_queries }}/{{ $investigation->total_queries }}</strong></span>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button wire:click="detectHomonyms" wire:loading.attr="disabled" type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-xs font-semibold text-amber-500 hover:bg-amber-500/20" title="Clasificar candidatos con Gemini (compactado MCP): Alta afinidad / Homónimo / Ruido">
                <flux:icon.sparkles class="size-4" />
                Anti-homónimos
            </button>
            <button wire:click="extractRelations" wire:loading.attr="disabled" type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-sky-500/40 bg-sky-500/10 px-3 py-2 text-xs font-semibold text-sky-400 hover:bg-sky-500/20" title="Detectar universidades, empresas y menciones en el texto para el Grafo">
                <flux:icon.share class="size-4" />
                Extraer relaciones
            </button>
            <button wire:click="mergeDuplicates" wire:loading.attr="disabled" type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-violet-500/40 bg-violet-500/10 px-3 py-2 text-xs font-semibold text-violet-500 hover:bg-violet-500/20" title="Consolidar candidatos duplicados entre múltiples buscadores">
                <flux:icon.link class="size-4" />
                Fusionar
            </button>
            <button wire:click="rerun" wire:loading.attr="disabled" type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-300 px-3 py-2 text-xs font-medium text-zinc-700 hover:bg-zinc-100 disabled:opacity-60 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800">
                <flux:icon.arrow-path class="size-4" wire:loading.class="animate-spin" wire:target="rerun" />
                <span wire:loading.remove wire:target="rerun">Re-ejecutar</span>
                <span wire:loading wire:target="rerun">Actualizando...</span>
            </button>
            <button wire:click="exportJson" type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-cyan-500/40 bg-cyan-500/10 px-3 py-2 text-xs font-semibold text-cyan-600 hover:bg-cyan-500/20 dark:text-cyan-400">
                <flux:icon.code-bracket class="size-4" />
                JSON
            </button>
            <button wire:click="exportStix" type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-3 py-2 text-xs font-semibold text-emerald-600 hover:bg-emerald-500/20 dark:text-emerald-400" title="Exportar como STIX 2.1 Bundle (OpenCTI / MISP / SOC)">
                <flux:icon.shield-check class="size-4" />
                STIX 2.1
            </button>
            <button wire:click="exportCsv" type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-300 px-3 py-2 text-xs font-semibold text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800">
                CSV
            </button>
            <button wire:click="generateShareLink" type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-sky-500/40 bg-sky-500/10 px-3 py-2 text-xs font-semibold text-sky-400 hover:bg-sky-500/20" title="Generar enlace temporal de solo lectura (24h)">
                <flux:icon.share class="size-4" />
                Compartir 24h
            </button>
            <button wire:click="exportPdf" type="button" class="inline-flex items-center gap-1.5 rounded-lg bg-cyan-500 px-3.5 py-2 text-xs font-semibold text-zinc-950 hover:bg-cyan-400">
                <flux:icon.document-arrow-down class="size-4" />
                PDF
            </button>
        </div>
    </div>

    @if ($shareUrl)
        <div x-data="{ copied: false }" class="flex flex-col gap-2 rounded-xl border border-sky-500/35 bg-sky-500/10 px-4 py-3 text-xs sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0 flex-1">
                <div class="font-bold text-sky-400">Enlace temporal de solo lectura (expira en 24h):</div>
                <input type="text" readonly value="{{ $shareUrl }}" class="mt-1 w-full rounded border border-sky-500/30 bg-zinc-950 px-2.5 py-1.5 font-mono text-[11px] text-zinc-200" />
            </div>
            <div class="flex shrink-0 items-center gap-2">
                <button
                    type="button"
                    x-on:click="navigator.clipboard.writeText('{{ $shareUrl }}'); copied = true; setTimeout(() => copied = false, 2000)"
                    class="rounded-lg bg-sky-500 px-3 py-1.5 font-semibold text-zinc-950 hover:bg-sky-400"
                >
                    <span x-show="!copied">Copiar enlace</span>
                    <span x-show="copied" x-cloak>¡Copiado!</span>
                </button>
                <a href="{{ $shareUrl }}" target="_blank" rel="noopener noreferrer" class="rounded-lg border border-sky-500/40 px-3 py-1.5 font-medium text-sky-300 hover:bg-sky-500/20">Abrir ↗</a>
                <button wire:click="$set('shareUrl', null)" type="button" class="text-zinc-400 hover:text-white">×</button>
            </div>
        </div>
    @endif

    @if ($actionNotice)
        <div class="flex items-center justify-between rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-2.5 text-sm text-emerald-700 dark:text-emerald-300">
            <span>{{ $actionNotice }}</span>
            <button wire:click="$set('actionNotice', null)" class="text-xs underline">Cerrar</button>
        </div>
    @endif

    <!-- Live Spinner + Skeleton when Running or Re-running -->
    @if ($isRunning)
        <div class="rounded-2xl border border-cyan-500/30 bg-cyan-500/5 p-5">
            <div class="mb-3 flex items-center gap-3">
                <div class="relative flex size-9 shrink-0 items-center justify-center">
                    <div class="absolute inset-0 animate-spin rounded-full border-2 border-cyan-500/20 border-t-cyan-400"></div>
                    <div class="size-2 rounded-full bg-cyan-400"></div>
                </div>
                <div class="flex-1">
                    <div class="flex items-center justify-between text-xs font-semibold text-cyan-500">
                        <span>Ejecutando conectores OSINT reales...</span>
                        <span>{{ $investigation->progressPercent() }}%</span>
                    </div>
                    <div class="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-800">
                        <div class="h-full bg-cyan-500 transition-all duration-300" style="width: {{ $investigation->progressPercent() }}%"></div>
                    </div>
                </div>
            </div>
            <div class="grid gap-3 md:grid-cols-2">
                @for ($i = 0; $i < 2; $i++)
                    <div class="flex animate-pulse items-center gap-3 rounded-xl border border-zinc-200 bg-white/70 p-4 dark:border-zinc-800 dark:bg-zinc-900/70">
                        <div class="size-12 rounded-xl bg-zinc-200 dark:bg-zinc-800"></div>
                        <div class="flex-1 space-y-2">
                            <div class="h-3 w-1/2 rounded bg-zinc-200 dark:bg-zinc-800"></div>
                            <div class="h-2.5 w-3/4 rounded bg-zinc-200 dark:bg-zinc-800/70"></div>
                        </div>
                    </div>
                @endfor
            </div>
        </div>
    @endif

    <!-- Rerun Full-screen Loading Skeleton -->
    <div wire:loading.flex wire:target="rerun" class="fixed inset-0 z-50 items-center justify-center bg-zinc-950/80 p-6 backdrop-blur-sm">
        <div class="flex w-full max-w-md flex-col items-center gap-4 rounded-2xl border border-cyan-500/30 bg-zinc-900 p-6 text-center shadow-2xl">
            <div class="relative flex size-14 items-center justify-center">
                <div class="absolute inset-0 animate-spin rounded-full border-2 border-cyan-500/20 border-t-cyan-400"></div>
                <div class="absolute inset-2 animate-spin rounded-full border-2 border-emerald-500/20 border-b-emerald-400" style="animation-direction: reverse;"></div>
            </div>
            <div>
                <h3 class="text-sm font-bold text-white">Re-consultando todas las fuentes activas...</h3>
                <p class="mt-1 text-xs text-zinc-400">Recalculando coincidencias, enlaces y KPI de probabilidad.</p>
            </div>
        </div>
    </div>

    <!-- Native EXIF Metadata Card (when uploaded image contains camera/GPS metadata) -->
    @if (! empty($investigation->parsed_plan['exif']['available']))
        @php $exif = (array) $investigation->parsed_plan['exif']; @endphp
        <div class="rounded-xl border border-teal-500/30 bg-teal-500/5 p-4">
            <div class="mb-2 flex items-center justify-between text-xs font-bold uppercase tracking-wider text-teal-500">
                <span>Metadatos EXIF extraídos nativamente (PHP)</span>
                @if (! empty($exif['coordinates']))
                    <a href="https://www.openstreetmap.org/?mlat={{ $exif['latitude'] }}&mlon={{ $exif['longitude'] }}#map=15/{{ $exif['latitude'] }}/{{ $exif['longitude'] }}" target="_blank" rel="noopener noreferrer" class="font-mono text-[11px] hover:underline">
                        GPS: {{ $exif['coordinates'] }} ↗
                    </a>
                @endif
            </div>
            <div class="flex flex-wrap gap-3 text-xs text-zinc-700 dark:text-zinc-300">
                @if (! empty($exif['make']) || ! empty($exif['model']))
                    <span><strong>Cámara:</strong> {{ trim(($exif['make'] ?? '').' '.($exif['model'] ?? '')) }}</span>
                @endif
                @if (! empty($exif['taken_at']))
                    <span><strong>Fecha captura:</strong> {{ $exif['taken_at'] }}</span>
                @endif
                @if (! empty($exif['software']))
                    <span><strong>Software:</strong> {{ $exif['software'] }}</span>
                @endif
                @if (! empty($exif['width']) && ! empty($exif['height']))
                    <span><strong>Resolución:</strong> {{ $exif['width'] }}×{{ $exif['height'] }}</span>
                @endif
            </div>
        </div>
    @endif

    <!-- Regional Statistical Context (MDI / INEC / MSP imported via CLI) -->
    @if ($regionalStats->isNotEmpty())
        <div class="rounded-xl border border-amber-500/25 bg-amber-500/5 p-4">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs font-bold uppercase tracking-wider text-amber-500">Contexto estadístico cantonal (Datasets públicos EC)</span>
                <span class="text-[10px] text-zinc-500">Datos agregados anónimos — no corresponden a una persona individual</span>
            </div>
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($regionalStats as $stat)
                    <div class="rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs dark:border-zinc-800 dark:bg-zinc-900">
                        <div class="flex items-center justify-between text-[10px] text-zinc-500">
                            <span class="font-mono uppercase text-amber-500">{{ $stat->dataset }}</span>
                            <span>{{ $stat->year ?? 'N/D' }}</span>
                        </div>
                        <div class="mt-0.5 font-bold text-zinc-900 dark:text-white">{{ number_format($stat->metric_count) }}</div>
                        <div class="truncate text-[10px] text-zinc-500">{{ ucfirst($stat->canton ?: $stat->province) }} · {{ $stat->metric_label }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Executive Summary -->
    @if ($investigation->ai_executive_summary)
        <div class="rounded-xl border border-violet-500/25 bg-violet-500/5 p-5">
            <div class="mb-1.5 flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-violet-500">
                <flux:icon.sparkles class="size-4" />
                Resumen ejecutivo
            </div>
            <p class="text-sm leading-relaxed text-zinc-700 dark:text-zinc-200">
                {{ $investigation->ai_executive_summary }}
            </p>
        </div>
    @endif

    <!-- Parsed AI Plan & Multimodal Image Clues -->
    @if (! empty($investigation->parsed_plan))
        @php $plan = (array) $investigation->parsed_plan; @endphp
        <div x-data="{ openPlan: {{ ! empty($plan['image_notes']) ? 'true' : 'false' }} }" class="rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <button @click="openPlan = !openPlan" type="button" class="flex w-full items-center justify-between px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
                <span class="flex items-center gap-2">
                    <flux:icon.cpu-chip class="size-4 text-cyan-500" />
                    Plan de búsqueda estructurado ({{ $plan['planner'] ?? 'local' }})
                </span>
                <span x-text="openPlan ? 'Ocultar ▲' : 'Ver detalles ▼'" class="text-[11px] font-normal text-cyan-500"></span>
            </button>
            <div x-show="openPlan" x-cloak class="grid gap-4 border-t border-zinc-200 p-5 text-xs md:grid-cols-2 dark:border-zinc-800">
                <div class="space-y-2">
                    @if (! empty($plan['names']))
                        <div><span class="text-zinc-500">Nombres / alias:</span> <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ implode(', ', (array) $plan['names']) }}</span></div>
                    @endif
                    @if (! empty($plan['locations']))
                        <div><span class="text-zinc-500">Ubicaciones:</span> <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ implode(', ', (array) $plan['locations']) }}</span></div>
                    @endif
                    @if (! empty($plan['age']))
                        <div><span class="text-zinc-500">Edad aproximada:</span> <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $plan['age'] }} años</span></div>
                    @endif
                    @if (! empty($plan['phones']))
                        <div><span class="text-zinc-500">Teléfonos detectados:</span> <span class="font-mono font-medium text-cyan-500">{{ implode(', ', (array) $plan['phones']) }}</span></div>
                    @endif
                    @if (! empty($plan['license_plates']))
                        <div><span class="text-zinc-500">Placas detectadas:</span> <span class="font-mono font-bold text-amber-500">{{ implode(', ', (array) $plan['license_plates']) }}</span></div>
                    @endif
                    @if (! empty($plan['keywords']))
                        <div class="flex flex-wrap items-center gap-1">
                            <span class="text-zinc-500">Palabras clave:</span>
                            @foreach ((array) $plan['keywords'] as $kw)
                                <span class="rounded bg-cyan-500/10 px-1.5 py-0.5 font-mono text-[10px] text-cyan-600 dark:text-cyan-400">{{ $kw }}</span>
                            @endforeach
                        </div>
                    @endif
                    @if (! empty($plan['image_notes']))
                        <div class="rounded-lg border border-violet-500/25 bg-violet-500/10 p-3 text-zinc-700 dark:text-zinc-200">
                            <strong class="text-violet-500">Escaneo visual IA (Gemini):</strong> {{ $plan['image_notes'] }}
                        </div>
                    @endif
                </div>
                <div>
                    <div class="mb-1.5 text-zinc-500">Dorks sugeridos para búsqueda pública:</div>
                    <div class="space-y-1.5">
                        @foreach ((array) ($plan['dorks'] ?? []) as $dork)
                            <div class="flex items-center justify-between gap-2 rounded-lg bg-zinc-50 px-2.5 py-1.5 font-mono text-[11px] text-zinc-700 dark:bg-zinc-950 dark:text-zinc-300">
                                <span class="truncate">{{ $dork }}</span>
                                <div class="flex shrink-0 items-center gap-2">
                                    <a href="https://yandex.com/search/?text={{ urlencode($dork) }}" target="_blank" rel="noopener noreferrer" class="text-[10px] text-amber-500 hover:underline">Yandex ↗</a>
                                    <a href="https://www.google.com/search?q={{ urlencode($dork) }}" target="_blank" rel="noopener noreferrer" class="text-[10px] text-cyan-500 hover:underline">Google ↗</a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Child Pivots Strip (Maltego-style sub-investigations) -->
    @if ($investigation->pivots->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2 rounded-xl border border-violet-500/25 bg-violet-500/5 px-4 py-3 text-xs">
            <span class="font-bold text-violet-400">Sub-investigaciones / Pivotes ({{ $investigation->pivots->count() }}):</span>
            @foreach ($investigation->pivots as $pivot)
                <a href="{{ route('investigations.show', $pivot) }}" wire:navigate class="inline-flex items-center gap-1 rounded-full border border-violet-500/30 bg-zinc-900 px-2.5 py-1 font-mono text-[11px] text-violet-300 hover:border-violet-400">
                    {{ $pivot->code }} · {{ Str::limit($pivot->pivot_clue ?: $pivot->title, 28) }} →
                </a>
            @endforeach
        </div>
    @endif

    <!-- Manual Clues Panel (Live KPI Recalculation) -->
    <div x-data="{ openClues: {{ ! empty($investigation->manual_clues) ? 'true' : 'false' }} }" class="rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <button @click="openClues = !openClues" type="button" class="flex w-full items-center justify-between px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
            <span class="flex items-center gap-2">
                <flux:icon.plus-circle class="size-4 text-emerald-500" />
                Pistas manuales y recálculo de KPI ({{ count((array) ($investigation->manual_clues ?? [])) }})
            </span>
            <span x-text="openClues ? 'Ocultar ▲' : 'Agregar pista ▼'" class="text-[11px] font-normal text-emerald-500"></span>
        </button>
        <div x-show="openClues" x-cloak class="space-y-3 border-t border-zinc-200 p-4 dark:border-zinc-800">
            <form wire:submit="addManualClue" class="grid gap-2 md:grid-cols-4">
                <select wire:model="newClueType" class="rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                    <option value="keyword">Palabra clave / profesión / familia</option>
                    <option value="name">Nombre o apodo</option>
                    <option value="location">Ciudad / sector</option>
                    <option value="age">Edad exacta</option>
                    <option value="phone">Teléfono</option>
                    <option value="email">Correo electrónico</option>
                    <option value="placa">Placa vehicular</option>
                    <option value="username">Username</option>
                    <option value="domain">Dominio web</option>
                </select>
                <input wire:model="newClueValue" type="text" placeholder="Dato encontrado (ej. ESPE, 0991234567)" class="rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" />
                <input wire:model="newClueNote" type="text" placeholder="Fuente/nota (opcional: Truecaller, IG)" class="rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" />
                <button type="submit" class="rounded-lg bg-emerald-500 px-3 py-2 text-xs font-semibold text-zinc-950 hover:bg-emerald-400">
                    Agregar y recalcular KPI
                </button>
            </form>
            @error('newClueValue') <p class="text-xs text-red-500">{{ $message }}</p> @enderror

            @if (! empty($investigation->manual_clues))
                <div class="flex flex-wrap gap-2">
                    @foreach ((array) $investigation->manual_clues as $idx => $clue)
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-3 py-1 text-[11px] text-emerald-600 dark:text-emerald-300">
                            <strong class="uppercase">{{ $clue['type'] }}:</strong> {{ $clue['value'] }}
                            @if (! empty($clue['note']))
                                <span class="opacity-70">({{ $clue['note'] }})</span>
                            @endif
                            <button wire:click="removeManualClue({{ $idx }})" type="button" class="ms-1 text-red-400 hover:text-red-300" title="Quitar y recalcular">×</button>
                        </span>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <!-- Tabs -->
    <div class="flex flex-wrap gap-2 border-b border-zinc-200 dark:border-zinc-800">
        @foreach ([
            'candidates' => 'Resultados y KPI ('.$investigation->candidates->count().')',
            'timeline' => 'Línea de Tiempo ('.count($timelineEvents).')',
            'graph' => 'Grafo de Relaciones ('.count($graphData['nodes']).')',
            'links' => 'URLs, Redes e Imágenes ('.$allLinks->count().')',
            'queries' => 'Consultas ejecutadas ('.$investigation->queries->count().')',
            'exports' => 'Exportaciones ('.$investigation->exports->count().')',
        ] as $tabKey => $tabLabel)
            <button
                wire:click="$set('activeTab', '{{ $tabKey }}')"
                type="button"
                class="border-b-2 px-4 py-2.5 text-sm font-medium transition {{ $activeTab === $tabKey ? 'border-cyan-500 text-cyan-500' : 'border-transparent text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' }}"
            >
                {{ $tabLabel }}
            </button>
        @endforeach
    </div>

    <!-- TAB 1: Ranked Candidates & KPI -->
    @if ($activeTab === 'candidates')
        <div class="space-y-4">
            @forelse ($orderedCandidates as $candidate)
                @php
                    $entity = $candidate->entity;
                    $factors = (array) ($candidate->score_breakdown['factors'] ?? []);
                    $candLinksCount = $entity?->links->count() ?? 0;
                    $candImages = ($entity?->links ?? collect())->where('category', 'image')->count();
                    $cardTintClass = match ($candidate->analyst_status) {
                        'confirmed' => 'border-emerald-500/60 bg-emerald-500/10 dark:border-emerald-500/50 dark:bg-emerald-950/35',
                        'needs_review' => 'border-amber-500/60 bg-amber-500/10 dark:border-amber-500/50 dark:bg-amber-950/30',
                        'dismissed' => 'border-red-500/40 bg-red-500/5 opacity-65 dark:border-red-500/35 dark:bg-red-950/25',
                        default => 'border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900',
                    };
                @endphp
                <div
                    wire:key="cand-{{ $candidate->id }}"
                    class="rounded-2xl border p-5 transition hover:border-cyan-500/60 {{ $cardTintClass }}"
                >
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                        <!-- Clickable Area to Open Deep-Dive Modal -->
                        <button wire:click="openCandidateModal({{ $candidate->id }})" type="button" class="flex min-w-0 flex-1 items-start gap-4 text-left">
                            <div class="flex size-20 shrink-0 flex-col items-center justify-center rounded-2xl border-2 {{ $candidate->scoreColorClass() }}">
                                <span class="text-2xl font-extrabold leading-none">{{ number_format($candidate->match_score, 0) }}%</span>
                                <span class="mt-1 text-[10px] font-semibold uppercase tracking-wider opacity-80">Match #{{ $candidate->rank_position }}</span>
                            </div>

                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-lg font-bold text-zinc-900 hover:text-cyan-500 dark:text-white">{{ $entity?->canonical_name }}</h3>
                                    <span class="rounded-md bg-zinc-100 px-2 py-0.5 text-[11px] uppercase text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                                        {{ $entity?->type }}
                                    </span>
                                    @if (! empty($candidate->score_breakdown['relevance_tag']))
                                        @php
                                            $relTag = $candidate->score_breakdown['relevance_tag'];
                                            $relReason = $candidate->score_breakdown['relevance_reason'] ?? '';
                                            $relMeta = match ($relTag) {
                                                'high' => ['Alta afinidad IA', 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30'],
                                                'homonym' => ['Posible homónimo', 'bg-amber-500/15 text-amber-400 border-amber-500/30'],
                                                default => ['Ruido IA', 'bg-red-500/15 text-red-400 border-red-500/30'],
                                            };
                                        @endphp
                                        <span class="rounded-md border px-2 py-0.5 text-[11px] font-semibold {{ $relMeta[1] }}" title="{{ $relReason }}">
                                            {{ $relMeta[0] }}
                                        </span>
                                    @endif
                                    @if (! empty($candidate->score_breakdown['merged_count']))
                                        <span class="rounded-md bg-violet-500/15 px-2 py-0.5 text-[11px] font-semibold text-violet-500" title="Consolidado automáticamente entre múltiples fuentes">
                                            🔗 Consolidado (+{{ $candidate->score_breakdown['merged_count'] }})
                                        </span>
                                    @endif
                                    @if ($entity && $entity->attributesList->firstWhere('attr_key', 'security_grade'))
                                        @php
                                            $secGrade = $entity->attributesList->firstWhere('attr_key', 'security_grade')->attr_value;
                                            $secScore = $entity->attributesList->firstWhere('attr_key', 'security_score')?->attr_value;
                                            $gradeColor = match ($secGrade) {
                                                'A', 'B' => 'bg-emerald-500/15 text-emerald-500 border-emerald-500/40',
                                                'C' => 'bg-amber-500/15 text-amber-500 border-amber-500/40',
                                                default => 'bg-red-500/15 text-red-500 border-red-500/40',
                                            };
                                        @endphp
                                        <span class="rounded-md border px-2 py-0.5 font-mono text-[11px] font-bold {{ $gradeColor }}">
                                            SEC {{ $secGrade }} @if ($secScore) ({{ $secScore }}) @endif
                                        </span>
                                    @endif
                                    @if ($entity?->is_synthetic)
                                        <span class="rounded-md bg-lime-500/15 px-2 py-0.5 text-[11px] font-semibold text-lime-600 dark:text-lime-400">
                                            SINTÉTICO / DEMO
                                        </span>
                                    @endif
                                </div>
                                <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $entity?->summary }}</p>

                                <div class="mt-2 h-1.5 w-full max-w-md overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-800">
                                    <div class="h-full {{ $candidate->barColorClass() }}" style="width: {{ $candidate->match_score }}%"></div>
                                </div>

                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                    <span class="rounded-md bg-cyan-500/10 px-2 py-0.5 text-[11px] font-medium text-cyan-600 dark:text-cyan-400">
                                        {{ $candLinksCount }} enlace(s)
                                    </span>
                                    @if ($candImages > 0)
                                        <span class="rounded-md bg-violet-500/10 px-2 py-0.5 text-[11px] font-medium text-violet-500">
                                            {{ $candImages }} imagen(es)
                                        </span>
                                    @endif
                                    @if ($entity && $entity->identifiers->isNotEmpty())
                                        @foreach ($entity->identifiers->take(3) as $identifier)
                                            <span class="rounded-md border border-zinc-200 bg-zinc-50 px-2 py-0.5 font-mono text-[11px] text-zinc-700 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-300">
                                                {{ strtoupper($identifier->type) }}: {{ $identifier->value_masked }}
                                            </span>
                                        @endforeach
                                    @endif
                                </div>
                            </div>
                        </button>

                        <!-- One-Click Colored Status Buttons + Deep-Dive Button -->
                        <div class="flex shrink-0 flex-col items-start gap-2 lg:items-end">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <button
                                    wire:click="updateCandidateStatus({{ $candidate->id }}, 'confirmed')"
                                    type="button"
                                    class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition {{ $candidate->analyst_status === 'confirmed' ? 'border-emerald-500 bg-emerald-500 text-zinc-950 shadow-sm shadow-emerald-500/30' : 'border-emerald-500/30 bg-emerald-500/10 text-emerald-600 hover:bg-emerald-500/20 dark:text-emerald-400' }}"
                                >
                                    ✓ Confirmado
                                </button>
                                <button
                                    wire:click="updateCandidateStatus({{ $candidate->id }}, 'needs_review')"
                                    type="button"
                                    class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition {{ $candidate->analyst_status === 'needs_review' ? 'border-amber-500 bg-amber-500 text-zinc-950 shadow-sm shadow-amber-500/30' : 'border-amber-500/30 bg-amber-500/10 text-amber-600 hover:bg-amber-500/20 dark:text-amber-400' }}"
                                >
                                    ! Revisar
                                </button>
                                <button
                                    wire:click="updateCandidateStatus({{ $candidate->id }}, 'pending')"
                                    type="button"
                                    class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition {{ $candidate->analyst_status === 'pending' ? 'border-zinc-400 bg-zinc-600 text-white' : 'border-zinc-300 bg-zinc-100 text-zinc-600 hover:bg-zinc-200 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' }}"
                                >
                                    • Pendiente
                                </button>
                                <button
                                    wire:click="updateCandidateStatus({{ $candidate->id }}, 'dismissed')"
                                    type="button"
                                    class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition {{ $candidate->analyst_status === 'dismissed' ? 'border-red-500 bg-red-500 text-white shadow-sm shadow-red-500/30' : 'border-red-500/30 bg-red-500/10 text-red-600 hover:bg-red-500/20 dark:text-red-400' }}"
                                >
                                    ✕ Descartado
                                </button>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-zinc-300 bg-zinc-50 px-2.5 py-1.5 text-xs font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-300">
                                    <input
                                        type="checkbox"
                                        wire:click="toggleCompare({{ $candidate->id }})"
                                        @checked(in_array($candidate->id, $selectedForCompare, true))
                                        class="rounded border-zinc-400 text-cyan-500"
                                    />
                                    Comparar
                                </label>
                                <button wire:click="openCandidateModal({{ $candidate->id }})" type="button" class="inline-flex items-center gap-1 rounded-lg border border-cyan-500/40 bg-cyan-500/10 px-3 py-1.5 text-xs font-semibold text-cyan-600 hover:bg-cyan-500/20 dark:text-cyan-400">
                                    <flux:icon.eye class="size-3.5" />
                                    Ver ficha completa
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Compact Score Breakdown -->
                    <div class="mt-4 grid gap-4 border-t border-zinc-200 pt-3 lg:grid-cols-2 dark:border-zinc-800">
                        <div class="space-y-1">
                            @foreach (array_slice($factors, 0, 4) as $factor)
                                <div class="flex items-center justify-between rounded-lg bg-zinc-50 px-3 py-1 text-xs dark:bg-zinc-950">
                                    <span class="truncate text-zinc-700 dark:text-zinc-300">{{ $factor['label'] }}</span>
                                    <span class="ms-2 font-mono font-bold {{ ($factor['points'] ?? 0) >= 0 ? 'text-emerald-500' : 'text-red-500' }}">
                                        {{ ($factor['points'] ?? 0) >= 0 ? '+' : '' }}{{ $factor['points'] }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                        <div class="flex flex-wrap content-start gap-1.5">
                            @foreach (($entity?->attributesList ?? collect())->take(8) as $attr)
                                <span class="rounded-md bg-zinc-100 px-2 py-1 text-[11px] text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                                    <strong class="text-zinc-500">{{ $attr->attr_key }}:</strong> {{ Str::limit($attr->attr_value, 38) }}
                                </span>
                            @endforeach
                        </div>
                    </div>
                </div>
            @empty
                <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center text-sm text-zinc-500 dark:border-zinc-700">
                    No se encontraron coincidencias automáticas para esta consulta. Prueba la pestaña <strong>URLs, Redes e Imágenes</strong> o configura una API de búsqueda web (Serper/Tavily/SearXNG) en <strong>Proveedores y APIs</strong>.
                </div>
            @endforelse
        </div>
    @endif

    <!-- TAB 1.5: Chronological Timeline -->
    @if ($activeTab === 'timeline')
        <div class="rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="mb-4 text-sm font-bold text-zinc-900 dark:text-white">Línea de tiempo cronológica de hallazgos</h3>
            @forelse ($timelineEvents as $ev)
                @php
                    $dotColor = match ($ev['color']) {
                        'emerald' => 'bg-emerald-500',
                        'amber' => 'bg-amber-500',
                        'sky' => 'bg-sky-500',
                        'red' => 'bg-red-500',
                        'violet' => 'bg-violet-500',
                        'cyan' => 'bg-cyan-500',
                        default => 'bg-zinc-500',
                    };
                @endphp
                <div class="relative flex gap-4 pb-5 last:pb-0">
                    <div class="flex flex-col items-center">
                        <span class="mt-1 size-3 shrink-0 rounded-full {{ $dotColor }}"></span>
                        @if (! $loop->last)
                            <span class="mt-1 w-px flex-1 bg-zinc-200 dark:bg-zinc-800"></span>
                        @endif
                    </div>
                    <div class="min-w-0 flex-1 rounded-xl border border-zinc-200 bg-zinc-50 px-4 py-3 dark:border-zinc-800 dark:bg-zinc-950">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded bg-zinc-200 px-2 py-0.5 font-mono text-[10px] font-bold text-zinc-800 dark:bg-zinc-800 dark:text-zinc-200">{{ $ev['date_label'] }}</span>
                                <span class="text-xs font-bold text-zinc-900 dark:text-white">{{ $ev['title'] }}</span>
                            </div>
                            <span class="text-[10px] text-zinc-500">{{ $ev['source'] }}</span>
                        </div>
                        <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">{{ $ev['detail'] }}</p>
                        <div class="mt-2 flex flex-wrap gap-3 text-[11px]">
                            @if ($ev['candidate_id'])
                                <button wire:click="openCandidateModal({{ $ev['candidate_id'] }})" type="button" class="font-medium text-cyan-500 hover:underline">
                                    Ver ficha completa →
                                </button>
                            @endif
                            @if ($ev['url'])
                                <a href="{{ $ev['url'] }}" target="_blank" rel="noopener noreferrer" class="text-zinc-500 hover:text-cyan-500 hover:underline">
                                    Abrir fuente ↗
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-sm text-zinc-500">No hay eventos cronológicos registrados todavía.</div>
            @endforelse
        </div>
    @endif

    <!-- TAB 2: Interactive SVG Relationship Graph (FIXED: Direct Blade SVG rendering!) -->
    @if ($activeTab === 'graph')
        @php
            $initialNode = $graphData['nodes'][1] ?? $graphData['nodes'][0] ?? null;
        @endphp
        <div
            x-data="{ selected: @js($initialNode) }"
            class="grid gap-4 lg:grid-cols-3"
        >
            <div class="overflow-hidden rounded-2xl border border-zinc-200 bg-zinc-950 p-4 lg:col-span-2 dark:border-zinc-800">
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-[11px] text-zinc-400">
                    <span class="font-semibold text-zinc-200">Mapa interactivo de entidades, relaciones y fuentes (haz clic en cualquier nodo)</span>
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-emerald-500"></span>KPI ≥75%</span>
                        <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-cyan-500"></span>KPI 50-74%</span>
                        <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-amber-500"></span>KPI 30-49%</span>
                        <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-purple-500"></span>Relación</span>
                        <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-sky-400"></span>Fuente</span>
                    </div>
                </div>

                <svg viewBox="0 0 880 520" xmlns="http://www.w3.org/2000/svg" class="h-[460px] w-full select-none rounded-xl bg-zinc-950">
                    <defs>
                        <radialGradient id="osintGridGlow" cx="50%" cy="50%" r="50%">
                            <stop offset="0%" stop-color="#06b6d4" stop-opacity="0.18" />
                            <stop offset="100%" stop-color="#09090b" stop-opacity="0" />
                        </radialGradient>
                    </defs>
                    <rect width="880" height="520" fill="url(#osintGridGlow)" />
                    <circle cx="440" cy="260" r="140" fill="none" stroke="#27272a" stroke-width="1" stroke-dasharray="5 5" />
                    <circle cx="440" cy="260" r="225" fill="none" stroke="#27272a" stroke-width="1" stroke-dasharray="2 6" />

                    <!-- Edges rendered directly in SVG namespace -->
                    @foreach ($graphData['edges'] as $edge)
                        <line
                            x1="{{ $edge['x1'] }}" y1="{{ $edge['y1'] }}"
                            x2="{{ $edge['x2'] }}" y2="{{ $edge['y2'] }}"
                            stroke="{{ $edge['color'] }}"
                            stroke-opacity="0.7"
                            stroke-width="2"
                        />
                        @if ($edge['label'] !== '')
                            <text
                                x="{{ (int) round(($edge['x1'] + $edge['x2']) / 2) }}"
                                y="{{ (int) round(($edge['y1'] + $edge['y2']) / 2) - 5 }}"
                                text-anchor="middle"
                                fill="#cbd5e1"
                                font-size="9"
                                font-family="ui-monospace, SFMono-Regular, monospace"
                            >{{ $edge['label'] }}</text>
                        @endif
                    @endforeach

                    <!-- Nodes rendered directly in SVG namespace -->
                    @foreach ($graphData['nodes'] as $node)
                        <g
                            x-on:click="selected = @js($node)"
                            style="cursor: pointer;"
                        >
                            <circle
                                cx="{{ $node['x'] }}" cy="{{ $node['y'] }}"
                                r="{{ $node['r'] + 6 }}"
                                fill="{{ $node['color'] }}"
                                fill-opacity="0.16"
                            />
                            <circle
                                cx="{{ $node['x'] }}" cy="{{ $node['y'] }}"
                                r="{{ $node['r'] }}"
                                fill="#18181b"
                                stroke="{{ $node['color'] }}"
                                stroke-width="2.5"
                            />
                            <text
                                x="{{ $node['x'] }}" y="{{ $node['y'] + 3 }}"
                                text-anchor="middle"
                                fill="#f4f4f5"
                                font-size="9"
                                font-weight="bold"
                                font-family="ui-monospace, SFMono-Regular, monospace"
                            >{{ $node['score'] !== null ? number_format($node['score'], 0).'%' : strtoupper(substr($node['kind'], 0, 3)) }}</text>
                            <text
                                x="{{ $node['x'] }}" y="{{ $node['y'] + $node['r'] + 14 }}"
                                text-anchor="middle"
                                fill="#e4e4e7"
                                font-size="10"
                                font-weight="600"
                            >{{ $node['label'] }}</text>
                        </g>
                    @endforeach
                </svg>
            </div>

            <!-- Selected Node Inspector -->
            <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                <div class="mb-3 text-xs font-bold uppercase tracking-wider text-zinc-500">Inspector de nodo</div>
                <template x-if="selected">
                    <div class="space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="rounded-md bg-zinc-100 px-2 py-0.5 font-mono text-[10px] uppercase text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300" x-text="selected.kind"></span>
                            <template x-if="selected.score !== null">
                                <span class="rounded-md bg-emerald-500/15 px-2 py-0.5 font-mono text-xs font-bold text-emerald-500" x-text="'KPI ' + Math.round(selected.score) + '%'"></span>
                            </template>
                        </div>
                        <h3 class="text-base font-bold text-zinc-900 dark:text-white" x-text="selected.fullName"></h3>
                        <div class="space-y-1.5 border-t border-zinc-200 pt-3 dark:border-zinc-800">
                            <template x-for="(line, idx) in selected.details" :key="idx">
                                <div class="rounded-lg bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 dark:bg-zinc-950 dark:text-zinc-300" x-text="line"></div>
                            </template>
                        </div>
                        <div class="flex flex-wrap gap-2 pt-2">
                            <template x-if="selected.candidate_id">
                                <button
                                    type="button"
                                    x-on:click="$wire.openCandidateModal(selected.candidate_id)"
                                    class="inline-flex items-center gap-1 rounded-lg bg-cyan-500 px-3 py-1.5 text-xs font-semibold text-zinc-950 hover:bg-cyan-400"
                                >
                                    Abrir ficha completa
                                </button>
                            </template>
                            <template x-if="selected.url">
                                <a :href="selected.url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 rounded-lg border border-zinc-300 px-3 py-1.5 text-xs font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800">
                                    Abrir enlace ↗
                                </a>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    @endif

    <!-- TAB 3: Verifiable URLs, Social & Images Gallery -->
    @if ($activeTab === 'links')
        <div class="space-y-5">
            <!-- Public Image Thumbnails Gallery -->
            @if ($imageLinks->isNotEmpty())
                <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                    <h3 class="mb-3 text-xs font-bold uppercase tracking-wider text-violet-500">Galería de imágenes públicas detectadas ({{ $imageLinks->count() }})</h3>
                    <div class="grid gap-3 grid-cols-2 sm:grid-cols-3 md:grid-cols-4">
                        @foreach ($imageLinks as $imgRow)
                            @php $img = $imgRow['link']; @endphp
                            <div class="group overflow-hidden rounded-xl border border-zinc-200 bg-zinc-950 dark:border-zinc-800">
                                <a href="{{ $img->safeUrl() }}" target="_blank" rel="noopener noreferrer" class="block">
                                    <img src="{{ $img->url }}" alt="{{ $img->title }}" loading="lazy" onerror="this.closest('div.group').style.display='none'" class="h-32 w-full object-cover transition group-hover:scale-105" />
                                </a>
                                <div class="space-y-1.5 p-2">
                                    <div class="truncate text-[11px] font-medium text-zinc-200">{{ $img->title }}</div>
                                    <div class="truncate text-[10px] text-zinc-500">{{ $img->platform }}</div>
                                    <div class="flex flex-wrap gap-1 pt-0.5">
                                        <a href="https://lens.google.com/uploadbyurl?url={{ urlencode($img->url) }}" target="_blank" rel="noopener noreferrer" class="rounded bg-cyan-500/15 px-1.5 py-0.5 text-[9px] font-semibold text-cyan-400 hover:bg-cyan-500/25">Lens ↗</a>
                                        <a href="https://yandex.com/images/search?rpt=imageview&url={{ urlencode($img->url) }}" target="_blank" rel="noopener noreferrer" class="rounded bg-amber-500/15 px-1.5 py-0.5 text-[9px] font-semibold text-amber-400 hover:bg-amber-500/25">Yandex ↗</a>
                                        <a href="https://tineye.com/search?url={{ urlencode($img->url) }}" target="_blank" rel="noopener noreferrer" class="rounded bg-violet-500/15 px-1.5 py-0.5 text-[9px] font-semibold text-violet-400 hover:bg-violet-500/25">TinEye ↗</a>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs text-zinc-500">Categoría:</span>
                    @foreach (['all' => 'Todas', 'social_profile' => 'Redes', 'image' => 'Imágenes', 'video' => 'Videos', 'document_pdf' => 'PDFs', 'news' => 'Web/Prensa', 'code_repo' => 'Código', 'domain_asset' => 'Dominio', 'official_record' => 'Oficiales', 'assisted_portal' => 'Buscadores / Manual'] as $catKey => $catLabel)
                        <button wire:click="$set('linkCategoryFilter', '{{ $catKey }}')" type="button" class="rounded-full px-3 py-1 text-xs font-medium {{ $linkCategoryFilter === $catKey ? 'bg-cyan-500 text-zinc-950' : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300' }}">
                            {{ $catLabel }}
                        </button>
                    @endforeach
                </div>

                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    <button wire:click="checkLinks" wire:loading.attr="disabled" type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-3 py-1.5 text-xs font-semibold text-emerald-500 hover:bg-emerald-500/20">
                        <flux:icon.check-badge class="size-4" />
                        <span wire:loading.remove wire:target="checkLinks">Verificar URLs</span>
                        <span wire:loading wire:target="checkLinks">Comprobando...</span>
                    </button>
                    <div class="inline-flex overflow-hidden rounded-lg border border-zinc-300 dark:border-zinc-700">
                        <button wire:click="$set('linkViewMode', 'flat')" type="button" class="px-2.5 py-1.5 text-xs font-medium {{ $linkViewMode === 'flat' ? 'bg-cyan-500 text-zinc-950' : 'bg-white text-zinc-600 dark:bg-zinc-900 dark:text-zinc-300' }}">Plana</button>
                        <button wire:click="$set('linkViewMode', 'grouped')" type="button" class="px-2.5 py-1.5 text-xs font-medium {{ $linkViewMode === 'grouped' ? 'bg-cyan-500 text-zinc-950' : 'bg-white text-zinc-600 dark:bg-zinc-900 dark:text-zinc-300' }}">Por dominio</button>
                    </div>
                </div>
            </div>

            @if ($linkViewMode === 'grouped')
                <div class="space-y-3">
                    @forelse ($groupedLinks as $host => $group)
                        @php
                            $deadInGroup = $group->filter(fn ($r) => $r['link']->last_checked_at !== null && ($r['link']->http_status === 0 || $r['link']->http_status >= 400))->count();
                        @endphp
                        <div x-data="{ openHost: true }" class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
                            <button @click="openHost = !openHost" type="button" class="flex w-full items-center justify-between px-4 py-3 text-left hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-sm font-bold text-cyan-500">{{ $host }}</span>
                                    <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-[11px] font-semibold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $group->count() }} enlace(s)</span>
                                    @if ($deadInGroup > 0)
                                        <span class="rounded-full bg-red-500/15 px-2 py-0.5 text-[10px] font-bold text-red-400">{{ $deadInGroup }} caído(s)</span>
                                    @endif
                                </div>
                                <span x-text="openHost ? '▲' : '▼'" class="text-xs text-zinc-500"></span>
                            </button>
                            <div x-show="openHost" class="divide-y divide-zinc-200 border-t border-zinc-200 dark:divide-zinc-800 dark:border-zinc-800">
                                @foreach ($group as $row)
                                    @php
                                        $link = $row['link'];
                                        $isDead = $link->last_checked_at !== null && ($link->http_status === 0 || $link->http_status >= 400);
                                    @endphp
                                    <div class="flex flex-col justify-between gap-2 px-4 py-3 sm:flex-row sm:items-center">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="rounded bg-cyan-500/10 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-cyan-500">{{ $link->categoryLabel() }}</span>
                                                @if ($link->last_checked_at && $link->http_status !== null)
                                                    <span class="rounded px-1.5 py-0.5 font-mono text-[10px] font-bold {{ $link->http_status >= 200 && $link->http_status < 300 ? 'bg-emerald-500/15 text-emerald-500' : ($link->http_status >= 300 && $link->http_status < 400 ? 'bg-amber-500/15 text-amber-500' : 'bg-red-500/15 text-red-400') }}">
                                                        HTTP {{ $link->http_status ?: 'ERR' }}
                                                    </span>
                                                @endif
                                                <span class="truncate text-xs text-zinc-500">{{ $row['entity_name'] }}</span>
                                            </div>
                                            <a href="{{ $link->safeUrl() }}" target="_blank" rel="noopener noreferrer" class="mt-1 block truncate text-sm font-semibold text-zinc-900 hover:text-cyan-500 dark:text-white">{{ $link->title ?: $link->url }}</a>
                                        </div>
                                        <div class="flex shrink-0 items-center gap-2">
                                            @if ($isDead)
                                                <a href="https://web.archive.org/web/*/{{ $link->url }}" target="_blank" rel="noopener noreferrer" class="rounded bg-amber-500/15 px-2 py-1 text-[10px] font-semibold text-amber-400 hover:bg-amber-500/25">Rescatar en Wayback ↗</a>
                                            @endif
                                            <a href="{{ $link->safeUrl() }}" target="_blank" rel="noopener noreferrer" class="text-xs font-medium text-cyan-500 hover:underline">Abrir →</a>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <div class="rounded-xl border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700">No hay enlaces en esta categoría.</div>
                    @endforelse
                </div>
            @else
                <div class="grid gap-3 md:grid-cols-2">
                    @forelse ($allLinks as $row)
                        @php
                            $link = $row['link'];
                            $isDead = $link->last_checked_at !== null && ($link->http_status === 0 || $link->http_status >= 400);
                        @endphp
                        <div class="flex flex-col justify-between rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-1.5">
                                        <span class="rounded-md px-2 py-0.5 text-[10px] font-semibold uppercase {{ $link->is_manual_verification ? 'bg-amber-500/15 text-amber-500' : 'bg-cyan-500/15 text-cyan-500' }}">
                                            {{ $link->categoryLabel() }}
                                        </span>
                                        @if ($link->last_checked_at && $link->http_status !== null)
                                            <span class="rounded px-1.5 py-0.5 font-mono text-[10px] font-bold {{ $link->http_status >= 200 && $link->http_status < 300 ? 'bg-emerald-500/15 text-emerald-500' : ($link->http_status >= 300 && $link->http_status < 400 ? 'bg-amber-500/15 text-amber-500' : 'bg-red-500/15 text-red-400') }}">
                                                HTTP {{ $link->http_status ?: 'ERR' }}
                                            </span>
                                        @endif
                                    </div>
                                    <span class="text-[11px] text-zinc-500">{{ $link->platform }}</span>
                                </div>
                                <a href="{{ $link->safeUrl() }}" target="_blank" rel="noopener noreferrer" class="mt-2 block text-sm font-semibold text-zinc-900 hover:text-cyan-500 dark:text-white">
                                    {{ $link->title ?: $link->url }}
                                </a>
                                @if ($link->snippet)
                                    <p class="mt-1 line-clamp-2 text-xs text-zinc-500">{{ $link->snippet }}</p>
                                @endif
                            </div>
                            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-zinc-200 pt-2 text-[11px] text-zinc-500 dark:border-zinc-800">
                                <span class="truncate">{{ $row['entity_name'] }} ({{ number_format($row['match_score'], 0) }}%)</span>
                                <div class="flex shrink-0 items-center gap-2">
                                    @if ($isDead)
                                        <a href="https://web.archive.org/web/*/{{ $link->url }}" target="_blank" rel="noopener noreferrer" class="rounded bg-amber-500/15 px-2 py-0.5 text-[10px] font-semibold text-amber-400 hover:bg-amber-500/25">Wayback ↗</a>
                                    @endif
                                    <a href="{{ $link->safeUrl() }}" target="_blank" rel="noopener noreferrer" class="font-medium text-cyan-500 hover:underline">Abrir →</a>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="col-span-full rounded-xl border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700">
                            No hay enlaces en esta categoría.
                        </div>
                    @endforelse
                </div>
            @endif
        </div>
    @endif

    <!-- TAB 4: Queries Log -->
    @if ($activeTab === 'queries')
        <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <table class="min-w-full divide-y divide-zinc-200 text-left text-sm dark:divide-zinc-800">
                <thead class="bg-zinc-50 text-xs uppercase tracking-wider text-zinc-500 dark:bg-zinc-950">
                    <tr>
                        <th class="px-4 py-3">Conector</th>
                        <th class="px-4 py-3">Parámetro</th>
                        <th class="px-4 py-3">Estado</th>
                        <th class="px-4 py-3">HTTP</th>
                        <th class="px-4 py-3">Duración</th>
                        <th class="px-4 py-3">Resultados</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @foreach ($investigation->queries as $q)
                        <tr>
                            <td class="px-4 py-3 font-medium text-zinc-900 dark:text-white">{{ $q->provider_name }}</td>
                            <td class="px-4 py-3 font-mono text-xs text-zinc-500">{{ $q->query_text }}</td>
                            <td class="px-4 py-3">
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $q->status === 'completed' ? 'bg-emerald-500/15 text-emerald-500' : ($q->status === 'cached' ? 'bg-cyan-500/15 text-cyan-500' : ($q->status === 'failed' ? 'bg-red-500/15 text-red-500' : 'bg-zinc-500/15 text-zinc-400')) }}">
                                    {{ strtoupper($q->status) }}
                                </span>
                                @if ($q->error_message)
                                    <div class="mt-0.5 text-[10px] text-red-400">{{ Str::limit($q->error_message, 100) }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-zinc-500">{{ $q->http_status ?? '—' }}</td>
                            <td class="px-4 py-3 font-mono text-xs text-zinc-500">{{ $q->duration_ms !== null ? $q->duration_ms.' ms' : '—' }}</td>
                            <td class="px-4 py-3 font-mono text-xs text-zinc-500">{{ $q->results_count }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <!-- TAB 5: Exports -->
    @if ($activeTab === 'exports')
        <div class="space-y-3">
            @forelse ($investigation->exports as $export)
                <div class="flex flex-col justify-between gap-3 rounded-xl border border-zinc-200 bg-white px-5 py-4 sm:flex-row sm:items-center dark:border-zinc-800 dark:bg-zinc-900">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="rounded-md bg-cyan-500/15 px-2 py-0.5 font-mono text-xs font-bold uppercase text-cyan-500">{{ $export->format }}</span>
                            <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ basename($export->file_path) }}</span>
                            <span class="text-xs text-zinc-500">{{ $export->humanFileSize() }}</span>
                        </div>
                        <div class="mt-1 font-mono text-[11px] text-zinc-500">
                            SHA-256: {{ $export->checksum_sha256 }} · {{ $export->created_at->format('Y-m-d H:i:s') }}
                        </div>
                    </div>
                    <a href="{{ route('exports.download', $export) }}" class="inline-flex items-center gap-1.5 rounded-lg bg-cyan-500 px-3.5 py-2 text-xs font-semibold text-zinc-950 hover:bg-cyan-400">
                        Descargar
                    </a>
                </div>
            @empty
                <div class="rounded-xl border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700">
                    Todavía no has exportado este informe. Usa los botones <strong>Exportar PDF</strong> o <strong>Exportar JSON</strong> arriba.
                </div>
            @endforelse
        </div>
    @endif

    <!-- DEEP-DIVE ENTITY DETAIL MODAL -->
    @if ($selectedCandidate && $selectedCandidate->entity)
        @php
            $mEntity = $selectedCandidate->entity;
            $mFactors = (array) ($selectedCandidate->score_breakdown['factors'] ?? []);
            $mImages = $mEntity->links->where('category', 'image')->filter(fn ($l): bool => (bool) filter_var($l->url, FILTER_VALIDATE_URL) && ! str_contains($l->url, 'yandex.com/images') && ! str_contains($l->url, 'tbm=isch'));
            $mRawEvidences = $mEntity->attributesList->pluck('rawEvidence')
                ->merge($mEntity->links->pluck('rawEvidence'))
                ->merge($mEntity->identifiers->pluck('rawEvidence'))
                ->filter()
                ->unique('id')
                ->values();
        @endphp
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm">
            <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded-2xl border border-zinc-200 bg-white shadow-2xl dark:border-zinc-800 dark:bg-zinc-900">
                <!-- Modal Header -->
                <div class="sticky top-0 z-10 flex items-start justify-between gap-4 border-b border-zinc-200 bg-white px-6 py-4 dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="flex items-center gap-4">
                        <div class="flex size-14 shrink-0 flex-col items-center justify-center rounded-xl border-2 {{ $selectedCandidate->scoreColorClass() }}">
                            <span class="text-lg font-extrabold leading-none">{{ number_format($selectedCandidate->match_score, 0) }}%</span>
                            <span class="text-[9px] uppercase">Rank #{{ $selectedCandidate->rank_position }}</span>
                        </div>
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-lg font-bold text-zinc-900 dark:text-white">{{ $mEntity->canonical_name }}</h2>
                                <span class="rounded bg-zinc-100 px-2 py-0.5 font-mono text-[10px] uppercase text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $mEntity->type }}</span>
                            </div>
                            <p class="mt-0.5 text-xs text-zinc-500">{{ $mEntity->summary }}</p>
                        </div>
                    </div>
                    <button wire:click="closeCandidateModal" type="button" class="rounded-lg p-1.5 text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800">
                        <flux:icon.x-mark class="size-5" />
                    </button>
                </div>

                <div class="space-y-6 p-6">
                    <!-- Identifiers with Reveal Toggle + 1-Click Maltego Pivot -->
                    @if ($mEntity->identifiers->isNotEmpty())
                        <div>
                            <div class="mb-2 flex items-center justify-between">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-cyan-500">Identificadores vinculados</h3>
                                <button wire:click="toggleRevealIdentifiers" type="button" class="text-[11px] font-medium text-cyan-500 hover:underline">
                                    {{ $revealModalIdentifiers ? 'Ocultar valores' : 'Revelar valores (auditado)' }}
                                </button>
                            </div>
                            <div class="grid gap-2 sm:grid-cols-2 md:grid-cols-3">
                                @foreach ($mEntity->identifiers as $id)
                                    @php
                                        $pivotType = in_array($id->type, ['domain', 'username'], true) ? 'domain_username' : ($id->type === 'ruc' ? 'company' : 'person');
                                    @endphp
                                    <div class="flex flex-col justify-between gap-2 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 dark:border-zinc-800 dark:bg-zinc-950">
                                        <div>
                                            <div class="text-[10px] font-semibold uppercase text-zinc-500">{{ $id->type }}</div>
                                            <div class="font-mono text-xs font-bold text-zinc-900 dark:text-white">
                                                {{ $revealModalIdentifiers ? $id->value_encrypted : $id->value_masked }}
                                            </div>
                                        </div>
                                        <button
                                            wire:click="pivotToInvestigation({{ \Illuminate\Support\Js::from($id->value_encrypted) }}, '{{ $pivotType }}', '{{ strtoupper($id->type) }}')"
                                            type="button"
                                            class="inline-flex w-fit items-center gap-1 rounded bg-violet-500/15 px-2 py-0.5 text-[10px] font-semibold text-violet-400 hover:bg-violet-500/25"
                                        >
                                            🎯 Investigar esto →
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <!-- Pivot from Entity Name -->
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-violet-500/25 bg-violet-500/5 px-4 py-2.5">
                        <span class="text-xs text-zinc-600 dark:text-zinc-300">
                            ¿Quieres profundizar únicamente en <strong>{{ Str::limit($mEntity->canonical_name, 50) }}</strong> como un nuevo caso vinculado?
                        </span>
                        <button
                            wire:click="pivotToInvestigation({{ \Illuminate\Support\Js::from($mEntity->canonical_name) }}, '{{ $mEntity->type === 'company' ? 'company' : ($mEntity->type === 'domain' || $mEntity->type === 'account' ? 'domain_username' : 'person') }}', 'Entidad')"
                            type="button"
                            class="rounded-lg bg-violet-500 px-3 py-1.5 text-xs font-semibold text-white hover:bg-violet-400"
                        >
                            🎯 Crear pivote →
                        </button>
                    </div>

                    <!-- Images Found -->
                    @if ($mImages->isNotEmpty())
                        <div>
                            <h3 class="mb-2 text-xs font-bold uppercase tracking-wider text-violet-500">Imágenes / Fotografías encontradas</h3>
                            <div class="grid gap-3 grid-cols-2 sm:grid-cols-3">
                                @foreach ($mImages as $img)
                                    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-zinc-950 dark:border-zinc-800">
                                        <a href="{{ $img->safeUrl() }}" target="_blank" rel="noopener noreferrer" class="block">
                                            <img src="{{ $img->url }}" alt="{{ $img->title }}" loading="lazy" onerror="this.closest('div.overflow-hidden').style.display='none'" class="h-32 w-full object-cover" />
                                        </a>
                                        <div class="space-y-1 p-2">
                                            <div class="truncate text-[11px] text-zinc-300">{{ $img->title }}</div>
                                            <div class="flex flex-wrap gap-1">
                                                <a href="https://lens.google.com/uploadbyurl?url={{ urlencode($img->url) }}" target="_blank" rel="noopener noreferrer" class="rounded bg-cyan-500/15 px-1.5 py-0.5 text-[9px] font-semibold text-cyan-400">Lens ↗</a>
                                                <a href="https://yandex.com/images/search?rpt=imageview&url={{ urlencode($img->url) }}" target="_blank" rel="noopener noreferrer" class="rounded bg-amber-500/15 px-1.5 py-0.5 text-[9px] font-semibold text-amber-400">Yandex ↗</a>
                                                <a href="https://tineye.com/search?url={{ urlencode($img->url) }}" target="_blank" rel="noopener noreferrer" class="rounded bg-violet-500/15 px-1.5 py-0.5 text-[9px] font-semibold text-violet-400">TinEye ↗</a>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <!-- Embedded Interactive OpenStreetMap when coordinates exist -->
                    @php
                        $coordsAttr = $mEntity->attributesList->firstWhere('attr_key', 'coordinates');
                        $mapLat = null;
                        $mapLon = null;
                        if ($coordsAttr && preg_match('/(-?\d+\.\d+)\s*,\s*(-?\d+\.\d+)/', $coordsAttr->attr_value, $cm)) {
                            $mapLat = (float) $cm[1];
                            $mapLon = (float) $cm[2];
                        }
                    @endphp
                    @if ($mapLat !== null && $mapLon !== null)
                        <div>
                            <div class="mb-2 flex items-center justify-between">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-teal-500">Mapa interactivo de ubicación ({{ $mapLat }}, {{ $mapLon }})</h3>
                                <a href="https://www.openstreetmap.org/?mlat={{ $mapLat }}&mlon={{ $mapLon }}#map=13/{{ $mapLat }}/{{ $mapLon }}" target="_blank" rel="noopener noreferrer" class="text-[11px] font-medium text-cyan-500 hover:underline">
                                    Abrir en OpenStreetMap ↗
                                </a>
                            </div>
                            <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-800">
                                <iframe
                                    title="Mapa de ubicación"
                                    class="h-60 w-full border-0"
                                    loading="lazy"
                                    src="https://www.openstreetmap.org/export/embed.html?bbox={{ $mapLon - 0.04 }}%2C{{ $mapLat - 0.03 }}%2C{{ $mapLon + 0.04 }}%2C{{ $mapLat + 0.03 }}&amp;layer=mapnik&amp;marker={{ $mapLat }}%2C{{ $mapLon }}"
                                ></iframe>
                            </div>
                        </div>
                    @endif

                    <!-- Full Score Breakdown & Attributes -->
                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <h3 class="mb-2 text-xs font-bold uppercase tracking-wider text-emerald-500">Desglose completo del KPI ({{ number_format($selectedCandidate->match_score, 1) }}%)</h3>
                            <div class="space-y-1.5">
                                @foreach ($mFactors as $factor)
                                    <div class="flex items-center justify-between rounded-lg bg-zinc-50 px-3 py-2 text-xs dark:bg-zinc-950">
                                        <div>
                                            <div class="font-medium text-zinc-800 dark:text-zinc-200">{{ $factor['label'] }}</div>
                                            <div class="text-[10px] text-zinc-500">Fuente: {{ $factor['source'] }}</div>
                                        </div>
                                        <span class="font-mono font-bold {{ ($factor['points'] ?? 0) >= 0 ? 'text-emerald-500' : 'text-red-500' }}">
                                            {{ ($factor['points'] ?? 0) >= 0 ? '+' : '' }}{{ $factor['points'] }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div>
                            <h3 class="mb-2 text-xs font-bold uppercase tracking-wider text-zinc-500">Atributos recopilados ({{ $mEntity->attributesList->count() }})</h3>
                            <div class="max-h-60 space-y-1.5 overflow-y-auto pr-1">
                                @forelse ($mEntity->attributesList as $attr)
                                    <div class="rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-xs dark:border-zinc-800 dark:bg-zinc-950">
                                        <div class="flex items-center justify-between text-[10px] text-zinc-500">
                                            <span class="font-semibold uppercase">{{ $attr->attr_key }}</span>
                                            <span>{{ $attr->rawEvidence?->source_name ?? '—' }}</span>
                                        </div>
                                        <div class="mt-0.5 break-words text-zinc-800 dark:text-zinc-200">{{ $attr->attr_value }}</div>
                                    </div>
                                @empty
                                    <div class="text-xs text-zinc-500">Sin atributos adicionales.</div>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    <!-- All Links Grouped + On-Demand Firecrawl v2 Scrape -->
                    <div>
                        <h3 class="mb-2 text-xs font-bold uppercase tracking-wider text-cyan-500">Todos los enlaces, redes y documentos ({{ $mEntity->links->count() }})</h3>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($mEntity->links as $link)
                                <div class="flex flex-col justify-between rounded-xl border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-800 dark:bg-zinc-950">
                                    <a href="{{ $link->safeUrl() }}" target="_blank" rel="noopener noreferrer" class="block hover:opacity-90">
                                        <div class="flex items-center justify-between text-[10px]">
                                            <span class="font-semibold uppercase text-cyan-500">{{ $link->categoryLabel() }}</span>
                                            <span class="text-zinc-500">{{ $link->platform }}</span>
                                        </div>
                                        <div class="mt-1 truncate text-xs font-semibold text-zinc-900 dark:text-white">{{ $link->title ?: $link->url }}</div>
                                        @if ($link->snippet)
                                            <div class="mt-0.5 line-clamp-2 text-[11px] text-zinc-500">{{ $link->snippet }}</div>
                                        @endif
                                    </a>
                                    @if (! $link->is_manual_verification && $link->category !== 'image')
                                        <div class="mt-2 border-t border-zinc-200 pt-2 dark:border-zinc-800">
                                            <button
                                                wire:click="scrapeLinkWithFirecrawl({{ \Illuminate\Support\Js::from($link->url) }})"
                                                wire:loading.attr="disabled"
                                                type="button"
                                                class="inline-flex items-center gap-1 rounded-md bg-orange-500/15 px-2 py-1 text-[10px] font-semibold text-orange-500 hover:bg-orange-500/25"
                                            >
                                                🔥 Extraer texto con Firecrawl v2
                                            </button>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        @if ($scrapeResult)
                            <div class="mt-3 rounded-xl border {{ $scrapeResult['ok'] ? 'border-orange-500/30 bg-zinc-950' : 'border-red-500/30 bg-red-500/10' }} p-4 text-xs">
                                @if ($scrapeResult['ok'])
                                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-orange-400">
                                        <span class="font-bold">Firecrawl v2 /scrape {{ $scrapeResult['cached'] ? '(CACHÉ)' : '(EN VIVO)' }}</span>
                                        <span class="truncate font-mono text-[10px] text-zinc-400">{{ $scrapeResult['url'] }}</span>
                                    </div>
                                    @if (! empty($scrapeResult['emails']) || ! empty($scrapeResult['phones']))
                                        <div class="mb-2 flex flex-wrap gap-2">
                                            @foreach ($scrapeResult['emails'] as $em)
                                                <span class="rounded bg-cyan-500/15 px-2 py-0.5 font-mono text-[10px] text-cyan-400">✉ {{ $em }}</span>
                                            @endforeach
                                            @foreach ($scrapeResult['phones'] as $ph)
                                                <span class="rounded bg-emerald-500/15 px-2 py-0.5 font-mono text-[10px] text-emerald-400">☎ {{ $ph }}</span>
                                            @endforeach
                                        </div>
                                    @endif
                                    <pre class="max-h-56 overflow-auto whitespace-pre-wrap font-mono text-[10px] leading-relaxed text-zinc-300">{{ $scrapeResult['markdown'] ?: 'Sin contenido Markdown legible.' }}</pre>
                                @else
                                    <div class="text-red-400">{{ $scrapeResult['error'] }}</div>
                                @endif
                            </div>
                        @endif
                    </div>

                    <!-- Raw Verifiable Evidence (SHA-256) -->
                    @if ($mRawEvidences->isNotEmpty())
                        <div x-data="{ openRaw: false }" class="rounded-xl border border-zinc-200 dark:border-zinc-800">
                            <button @click="openRaw = !openRaw" type="button" class="flex w-full items-center justify-between px-4 py-2.5 text-xs font-semibold text-zinc-600 dark:text-zinc-300">
                                <span>Evidencia cruda verificable / SHA-256 ({{ $mRawEvidences->count() }})</span>
                                <span x-text="openRaw ? 'Ocultar ▲' : 'Mostrar JSON ▼'" class="text-cyan-500"></span>
                            </button>
                            <div x-show="openRaw" x-cloak class="space-y-2 border-t border-zinc-200 p-4 dark:border-zinc-800">
                                @foreach ($mRawEvidences as $ev)
                                    <div class="rounded-lg bg-zinc-950 p-3 font-mono text-[10px] text-zinc-300">
                                        <div class="mb-1 flex flex-wrap justify-between gap-2 text-cyan-400">
                                            <span>{{ $ev->source_name }} (HTTP {{ $ev->http_status ?? '?' }})</span>
                                            <span>{{ $ev->retrieved_at?->format('Y-m-d H:i:s') }}</span>
                                        </div>
                                        <div class="mb-1 truncate text-zinc-500">SHA-256: {{ $ev->payload_hash }}</div>
                                        <pre class="max-h-40 overflow-auto whitespace-pre-wrap text-zinc-400">{{ Str::limit($ev->raw_payload, 1200) }}</pre>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <!-- Analyst Notes -->
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-800 dark:bg-zinc-950">
                        <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-zinc-500">Notas del analista</label>
                        <textarea wire:model="modalNotes" rows="2" placeholder="Anota conclusiones, verificaciones manuales o vínculos detectados..." class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"></textarea>
                        <div class="mt-2 flex items-center justify-end gap-2">
                            <button wire:click="closeCandidateModal" type="button" class="rounded-lg border border-zinc-300 px-3 py-1.5 text-xs font-medium text-zinc-700 dark:border-zinc-700 dark:text-zinc-300">Cerrar</button>
                            <button wire:click="saveCandidateNotes" type="button" class="rounded-lg bg-cyan-500 px-4 py-1.5 text-xs font-semibold text-zinc-950 hover:bg-cyan-400">Guardar notas</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Floating Side-by-Side Comparison Bar -->
    @if (count($selectedForCompare) > 0 && ! $showCompareModal)
        <div class="fixed bottom-5 right-5 z-40 flex items-center gap-3 rounded-2xl border border-cyan-500/40 bg-zinc-900/95 px-4 py-3 text-xs text-white shadow-2xl backdrop-blur-sm">
            <span><strong>{{ count($selectedForCompare) }}/3</strong> seleccionados para comparar</span>
            @if (count($selectedForCompare) >= 2)
                <button wire:click="openCompareModal" type="button" class="rounded-lg bg-cyan-500 px-3 py-1.5 font-semibold text-zinc-950 hover:bg-cyan-400">
                    Comparar lado a lado →
                </button>
            @endif
            <button wire:click="clearCompare" type="button" class="text-zinc-400 hover:text-white">Limpiar</button>
        </div>
    @endif

    <!-- Side-by-Side Comparison Modal (2-3 candidates) -->
    @if ($showCompareModal && $compareCandidates->count() >= 2)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm">
            <div class="max-h-[90vh] w-full max-w-6xl overflow-auto rounded-2xl border border-zinc-200 bg-white shadow-2xl dark:border-zinc-800 dark:bg-zinc-900">
                <div class="sticky top-0 z-10 flex items-center justify-between border-b border-zinc-200 bg-white px-6 py-4 dark:border-zinc-800 dark:bg-zinc-900">
                    <h2 class="text-lg font-bold text-zinc-900 dark:text-white">Comparador lado a lado ({{ $compareCandidates->count() }} candidatos)</h2>
                    <button wire:click="closeCompareModal" type="button" class="rounded-lg p-1.5 text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800">
                        <flux:icon.x-mark class="size-5" />
                    </button>
                </div>

                <div class="overflow-x-auto p-6">
                    <table class="min-w-full table-fixed divide-y divide-zinc-200 text-xs dark:divide-zinc-800">
                        <thead>
                            <tr>
                                <th class="w-40 py-2 text-left text-zinc-500">Criterio</th>
                                @foreach ($compareCandidates as $cc)
                                    <th class="px-3 py-2 text-left align-top">
                                        <div class="text-sm font-bold text-zinc-900 dark:text-white">{{ $cc->entity?->canonical_name }}</div>
                                        <span class="mt-1 inline-block rounded border px-2 py-0.5 font-mono text-xs font-bold {{ $cc->scoreColorClass() }}">{{ number_format($cc->match_score, 1) }}%</span>
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                            <tr>
                                <td class="py-3 font-semibold text-zinc-500">Estado</td>
                                @foreach ($compareCandidates as $cc)
                                    <td class="px-3 py-3">
                                        <div class="flex flex-wrap gap-1">
                                            <button wire:click="updateCandidateStatus({{ $cc->id }}, 'confirmed')" type="button" class="rounded px-2 py-0.5 text-[10px] font-semibold {{ $cc->analyst_status === 'confirmed' ? 'bg-emerald-500 text-zinc-950' : 'bg-emerald-500/15 text-emerald-500' }}">Confirmar</button>
                                            <button wire:click="updateCandidateStatus({{ $cc->id }}, 'dismissed')" type="button" class="rounded px-2 py-0.5 text-[10px] font-semibold {{ $cc->analyst_status === 'dismissed' ? 'bg-red-500 text-white' : 'bg-red-500/15 text-red-400' }}">Descartar</button>
                                        </div>
                                    </td>
                                @endforeach
                            </tr>
                            <tr>
                                <td class="py-3 font-semibold text-zinc-500">Etiqueta IA</td>
                                @foreach ($compareCandidates as $cc)
                                    <td class="px-3 py-3 text-zinc-700 dark:text-zinc-300">
                                        {{ $cc->score_breakdown['relevance_tag'] ?? 'Sin evaluar' }}
                                        @if (! empty($cc->score_breakdown['relevance_reason']))
                                            <div class="mt-0.5 text-[10px] text-zinc-500">{{ $cc->score_breakdown['relevance_reason'] }}</div>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                            <tr>
                                <td class="py-3 font-semibold text-zinc-500">Fuentes</td>
                                @foreach ($compareCandidates as $cc)
                                    <td class="px-3 py-3 text-zinc-700 dark:text-zinc-300">{{ implode(', ', (array) ($cc->score_breakdown['sources'] ?? [])) ?: '—' }}</td>
                                @endforeach
                            </tr>
                            <tr>
                                <td class="py-3 font-semibold text-zinc-500">Identificadores</td>
                                @foreach ($compareCandidates as $cc)
                                    <td class="px-3 py-3 font-mono text-[11px] text-zinc-700 dark:text-zinc-300">
                                        {{ $cc->entity?->identifiers->map(fn ($i) => strtoupper($i->type).': '.$i->value_masked)->implode(' · ') ?: '—' }}
                                    </td>
                                @endforeach
                            </tr>
                            <tr>
                                <td class="py-3 font-semibold text-zinc-500">Atributos clave</td>
                                @foreach ($compareCandidates as $cc)
                                    <td class="px-3 py-3 text-zinc-600 dark:text-zinc-300">
                                        @foreach (($cc->entity?->attributesList ?? collect())->take(6) as $at)
                                            <div><strong>{{ $at->attr_key }}:</strong> {{ Str::limit($at->attr_value, 45) }}</div>
                                        @endforeach
                                    </td>
                                @endforeach
                            </tr>
                            <tr>
                                <td class="py-3 font-semibold text-zinc-500">Enlaces / Fotos</td>
                                @foreach ($compareCandidates as $cc)
                                    <td class="px-3 py-3 text-zinc-700 dark:text-zinc-300">
                                        {{ $cc->entity?->links->count() ?? 0 }} enlace(s) · {{ $cc->entity?->links->where('category', 'image')->count() ?? 0 }} foto(s)
                                        @if ($firstLink = $cc->entity?->links->first())
                                            <div class="mt-1 truncate"><a href="{{ $firstLink->safeUrl() }}" target="_blank" rel="noopener noreferrer" class="text-cyan-500 hover:underline">{{ Str::limit($firstLink->title ?: $firstLink->url, 40) }} ↗</a></div>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>
