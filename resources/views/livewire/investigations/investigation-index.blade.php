<div class="flex flex-col gap-6 p-6">
    <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Investigaciones <span class="text-cyan-500">OSINT</span>
            </h1>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                Historial de casos, estado de ejecución, mejor KPI de coincidencia y acceso a informes exportables.
            </p>
        </div>

        <a href="{{ route('investigations.create') }}" wire:navigate class="inline-flex items-center gap-2 rounded-lg bg-cyan-500 px-4 py-2 text-sm font-semibold text-zinc-950 transition hover:bg-cyan-400">
            <flux:icon.plus class="size-4" />
            Nueva Investigación
        </a>
    </div>

    <!-- Filters -->
    <div class="flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-4 md:flex-row dark:border-zinc-800 dark:bg-zinc-900">
        <input wire:model.live.debounce.250ms="search" type="text" placeholder="Buscar por código, título o consulta..." class="flex-1 rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white" />
        <select wire:model.live="typeFilter" class="rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
            <option value="all">Todos los tipos</option>
            @foreach ($types as $t)
                <option value="{{ $t->value }}">{{ $t->label() }}</option>
            @endforeach
        </select>
        <select wire:model.live="statusFilter" class="rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
            <option value="all">Todos los estados</option>
            @foreach ($statuses as $s)
                <option value="{{ $s->value }}">{{ $s->label() }}</option>
            @endforeach
        </select>
    </div>

    <!-- Table -->
    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-left text-sm dark:divide-zinc-800">
                <thead class="bg-zinc-50 text-xs uppercase tracking-wider text-zinc-500 dark:bg-zinc-950">
                    <tr>
                        <th class="px-4 py-3">Caso</th>
                        <th class="px-4 py-3">Tipo</th>
                        <th class="px-4 py-3">Estado</th>
                        <th class="px-4 py-3">Candidatos</th>
                        <th class="px-4 py-3">Top KPI</th>
                        <th class="px-4 py-3">Fecha</th>
                        <th class="px-4 py-3 text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse ($investigations as $inv)
                        @php $top = $inv->candidates->first(); @endphp
                        <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/40">
                            <td class="px-4 py-3">
                                <a href="{{ route('investigations.show', $inv) }}" wire:navigate class="font-medium text-zinc-900 hover:text-cyan-500 dark:text-white">
                                    {{ $inv->title }}
                                </a>
                                <div class="font-mono text-[11px] text-zinc-500">{{ $inv->code }} · {{ $inv->ai_provider_used ?: 'local' }}</div>
                            </td>
                            <td class="px-4 py-3 text-xs text-zinc-600 dark:text-zinc-300">{{ $inv->target_type->label() }}</td>
                            <td class="px-4 py-3">
                                <span class="rounded-full bg-emerald-500/10 px-2.5 py-0.5 text-xs font-medium text-emerald-600 dark:text-emerald-400">
                                    {{ $inv->status->label() }}
                                </span>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-zinc-600 dark:text-zinc-300">{{ $inv->candidates_count }}</td>
                            <td class="px-4 py-3">
                                @if ($top)
                                    <span class="rounded-md border px-2 py-0.5 font-mono text-xs font-bold {{ $top->scoreColorClass() }}">
                                        {{ number_format($top->match_score, 0) }}%
                                    </span>
                                @else
                                    <span class="text-xs text-zinc-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-zinc-500">{{ $inv->created_at->diffForHumans() }}</td>
                            <td class="px-4 py-3 text-end">
                                <div class="inline-flex items-center gap-2">
                                    <a href="{{ route('investigations.show', $inv) }}" wire:navigate class="rounded-lg border border-zinc-300 px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800">
                                        Abrir
                                    </a>
                                    <button wire:click="deleteInvestigation({{ $inv->id }})" wire:confirm="¿Enviar esta investigación a la papelera?" type="button" class="rounded-lg p-1.5 text-zinc-500 hover:bg-red-500/10 hover:text-red-500">
                                        <flux:icon.trash class="size-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-sm text-zinc-500">
                                No hay investigaciones registradas.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-zinc-200 px-4 py-3 dark:border-zinc-800">
            {{ $investigations->links() }}
        </div>
    </div>
</div>
