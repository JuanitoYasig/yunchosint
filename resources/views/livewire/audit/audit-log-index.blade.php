<div class="flex flex-col gap-6 p-6">
    <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Auditoría y <span class="text-cyan-500">Trazabilidad</span>
            </h1>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                Registro append-only de acciones sensibles (revelación de secretos, creación de casos, cambios de proveedores y descargas PDF/JSON) conforme a buenas prácticas OWASP y LOPDP.
            </p>
        </div>
        <input wire:model.live.debounce.250ms="actionFilter" type="text" placeholder="Filtrar acción (ej. export, secret, provider)..." class="w-full max-w-xs rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-white" />
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-left text-sm dark:divide-zinc-800">
                <thead class="bg-zinc-50 text-xs uppercase tracking-wider text-zinc-500 dark:bg-zinc-950">
                    <tr>
                        <th class="px-4 py-3">Fecha</th>
                        <th class="px-4 py-3">Acción</th>
                        <th class="px-4 py-3">Usuario</th>
                        <th class="px-4 py-3">IP</th>
                        <th class="px-4 py-3">Detalles (sanitizados)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse ($logs as $log)
                        <tr>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-zinc-500">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <span class="rounded-md bg-cyan-500/10 px-2 py-0.5 font-mono text-xs text-cyan-600 dark:text-cyan-400">{{ $log->action }}</span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-xs text-zinc-700 dark:text-zinc-300">{{ $log->user?->name ?? 'Sistema' }}</td>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-zinc-500">{{ $log->ip_address ?? '—' }}</td>
                            <td class="px-4 py-3 font-mono text-[11px] text-zinc-500">
                                {{ $log->metadata ? json_encode($log->metadata, JSON_UNESCAPED_UNICODE) : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-sm text-zinc-500">Sin registros de auditoría todavía.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-zinc-200 px-4 py-3 dark:border-zinc-800">
            {{ $logs->links() }}
        </div>
    </div>
</div>
