<div class="flex flex-col gap-6 p-6">
    <!-- Header -->
    <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Catálogo Abierto <span class="text-emerald-500">SCVS / Empresas EC</span>
            </h1>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                Importa datasets CSV oficiales de la Superintendencia de Compañías para realizar búsquedas instantáneas e ilimitadas desde MySQL 8.4 (FULLTEXT) sin consumir cuotas de API.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button wire:click="loadSampleData" type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-3.5 py-2 text-xs font-semibold text-emerald-600 hover:bg-emerald-500/20 dark:text-emerald-400">
                <flux:icon.sparkles class="size-4" />
                Cargar muestra demo (8)
            </button>
            @if ($stats['total'] > 0)
                <button wire:click="clearCatalog" wire:confirm="¿Vaciar todo el catálogo local?" type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-red-500/30 bg-red-500/10 px-3.5 py-2 text-xs font-medium text-red-500 hover:bg-red-500/20">
                    <flux:icon.trash class="size-4" />
                    Vaciar
                </button>
            @endif
        </div>
    </div>

    @if ($flashMessage)
        <div class="flex items-center justify-between rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-700 dark:text-emerald-300">
            <span>{{ $flashMessage }}</span>
            <button wire:click="$set('flashMessage', null)" class="text-xs underline">Cerrar</button>
        </div>
    @endif

    <!-- Stats -->
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-zinc-200 bg-white px-4 py-3 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="text-xs text-zinc-500">Empresas indexadas</div>
            <div class="text-2xl font-bold text-zinc-900 dark:text-white">{{ number_format($stats['total']) }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white px-4 py-3 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="text-xs text-zinc-500">Estado ACTIVA</div>
            <div class="text-2xl font-bold text-emerald-500">{{ number_format($stats['active']) }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white px-4 py-3 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="text-xs text-zinc-500">Provincias cubiertas</div>
            <div class="text-2xl font-bold text-cyan-500">{{ $stats['provinces'] }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white px-4 py-3 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="text-xs text-zinc-500">Muestras sintéticas (demo)</div>
            <div class="text-2xl font-bold text-lime-500">{{ $stats['synthetic'] }}</div>
        </div>
    </div>

    <!-- CSV Uploader -->
    <form wire:submit="importCsv" class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="mb-3 flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
            <div>
                <h2 class="text-sm font-bold text-zinc-900 dark:text-white">Importar CSV oficial (SCVS / Datos Abiertos)</h2>
                <p class="text-xs text-zinc-500">Soporta separadores <code>,</code> o <code>;</code>, UTF-8 con BOM y encabezados flexibles (<code>ruc</code>, <code>expediente</code>, <code>nombre</code> / <code>razon_social</code>, <code>provincia</code>, <code>canton</code>, <code>ciiu</code>, <code>estado</code>).</p>
            </div>
            <a href="https://datosabiertos.gob.ec" target="_blank" rel="noopener noreferrer" class="text-xs font-medium text-cyan-500 hover:underline">
                Descargar datasets oficiales →
            </a>
        </div>

        <div class="grid gap-3 md:grid-cols-3">
            <input wire:model="dataset_label" type="text" placeholder="Etiqueta del dataset" class="rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" />
            <input wire:model="csv_file" type="file" accept=".csv,.txt" class="rounded-lg border border-dashed border-zinc-300 bg-zinc-50 px-3 py-1.5 text-xs text-zinc-500 dark:border-zinc-700 dark:bg-zinc-950" />
            <button type="submit" wire:loading.attr="disabled" class="inline-flex items-center justify-center gap-2 rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-zinc-950 transition hover:bg-emerald-400 disabled:opacity-60">
                <flux:icon.arrow-up-tray class="size-4" />
                <span wire:loading.remove wire:target="importCsv">Importar CSV a MySQL</span>
                <span wire:loading wire:target="importCsv">Procesando filas...</span>
            </button>
        </div>
        @error('csv_file') <p class="mt-2 text-xs text-red-500">{{ $message }}</p> @enderror
        @error('dataset_label') <p class="mt-2 text-xs text-red-500">{{ $message }}</p> @enderror
    </form>

    <!-- Search & Filter -->
    <div class="flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-4 md:flex-row dark:border-zinc-800 dark:bg-zinc-900">
        <input wire:model.live.debounce.250ms="search" type="text" placeholder="Buscar por RUC, expediente, razón social, ciudad o actividad CIIU..." class="flex-1 rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" />
        <select wire:model.live="provinceFilter" class="rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
            <option value="all">Todas las provincias</option>
            @foreach ($provinces as $prov)
                <option value="{{ $prov }}">{{ $prov }}</option>
            @endforeach
        </select>
    </div>

    <!-- Table -->
    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-left text-sm dark:divide-zinc-800">
                <thead class="bg-zinc-50 text-xs uppercase tracking-wider text-zinc-500 dark:bg-zinc-950">
                    <tr>
                        <th class="px-4 py-3">RUC / Exp</th>
                        <th class="px-4 py-3">Razón Social</th>
                        <th class="px-4 py-3">Ubicación</th>
                        <th class="px-4 py-3">Estado</th>
                        <th class="px-4 py-3">Actividad CIIU</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse ($companies as $company)
                        <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/40">
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs">
                                <div class="font-semibold text-cyan-600 dark:text-cyan-400">{{ $company->ruc }}</div>
                                @if ($company->expediente)
                                    <div class="text-[11px] text-zinc-500">Exp: {{ $company->expediente }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1.5 font-medium text-zinc-900 dark:text-white">
                                    <span>{{ $company->legal_name }}</span>
                                    @if ($company->is_synthetic)
                                        <span class="rounded bg-lime-500/15 px-1.5 py-0.5 text-[10px] font-bold text-lime-600 dark:text-lime-400">DEMO</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-zinc-500">{{ $company->company_type ?: $company->source_dataset }}</div>
                            </td>
                            <td class="px-4 py-3 text-xs text-zinc-600 dark:text-zinc-300">
                                <div>{{ $company->city ?: '—' }}</div>
                                <div class="text-[11px] text-zinc-500">{{ $company->province ?: '—' }}</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ str_contains(strtoupper((string) $company->status), 'ACTIVA') ? 'bg-emerald-500/15 text-emerald-500' : 'bg-amber-500/15 text-amber-500' }}">
                                    {{ $company->status ?: 'N/D' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-xs text-zinc-500">{{ Str::limit((string) ($company->activity_ciiu ?: '—'), 65) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-10 text-center text-sm text-zinc-500">
                                El catálogo local está vacío. Sube un CSV oficial de la SCVS o haz clic en <strong>Cargar muestra demo (8)</strong> para probar.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-zinc-200 px-4 py-3 dark:border-zinc-800">
            {{ $companies->links() }}
        </div>
    </div>
</div>
