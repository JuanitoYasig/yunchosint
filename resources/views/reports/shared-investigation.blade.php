<!DOCTYPE html>
<html lang="es" class="dark">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Informe compartido {{ $investigation->code }} — yunchosint</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-zinc-950 text-zinc-100 antialiased">
    <div class="mx-auto max-w-5xl space-y-6 px-4 py-8 sm:px-6">
        <!-- Read-only Banner -->
        <div class="flex flex-col justify-between gap-3 rounded-2xl border border-cyan-500/30 bg-cyan-500/10 px-5 py-3 text-xs text-cyan-200 sm:flex-row sm:items-center">
            <div class="flex items-center gap-2">
                <span class="size-2 rounded-full bg-cyan-400"></span>
                <span>Enlace temporal de solo lectura · Identificadores enmascarados · Sin credenciales ni API Keys</span>
            </div>
            @if ($expiresAt)
                <span class="font-mono text-[11px] text-cyan-300">Expira: {{ $expiresAt->format('Y-m-d H:i') }}</span>
            @endif
        </div>

        <!-- Header -->
        <div class="rounded-2xl border border-zinc-800 bg-zinc-900 p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <span class="text-lg font-extrabold tracking-tight text-white">yunch<span class="text-cyan-400">osint</span></span>
                    <span class="rounded bg-zinc-800 px-2 py-0.5 font-mono text-xs text-cyan-400">{{ $investigation->code }}</span>
                </div>
                <button onclick="window.print()" type="button" class="rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-1.5 text-xs font-medium text-zinc-200 hover:bg-zinc-700 print:hidden">
                    Imprimir / Guardar PDF
                </button>
            </div>

            <h1 class="mt-3 text-2xl font-bold text-white">{{ $investigation->title }}</h1>
            <p class="mt-1 text-sm text-zinc-400">Consulta: "{{ $investigation->raw_input }}"</p>
            <div class="mt-3 flex flex-wrap gap-3 text-xs text-zinc-500">
                <span>Finalidad: <strong class="text-zinc-300">{{ $purposes[$investigation->purpose] ?? $investigation->purpose }}</strong></span>
                <span>Coincidencias incluidas: <strong class="text-zinc-300">{{ $activeCandidates->count() }}</strong></span>
                @if ($dismissedCount > 0)
                    <span class="text-zinc-500">({{ $dismissedCount }} descartado(s) excluido(s))</span>
                @endif
            </div>
        </div>

        <!-- Plain Summary -->
        @if ($investigation->ai_executive_summary)
            <div class="rounded-2xl border border-violet-500/25 bg-violet-500/10 p-5">
                <div class="mb-1.5 text-xs font-bold uppercase tracking-wider text-violet-400">Resumen claro</div>
                <p class="text-sm leading-relaxed text-zinc-200">{{ $investigation->ai_executive_summary }}</p>
            </div>
        @endif

        <!-- Candidates -->
        <div class="space-y-4">
            @forelse ($activeCandidates as $candidate)
                @php
                    $entity = $candidate->entity;
                    $factors = (array) ($candidate->score_breakdown['factors'] ?? []);
                @endphp
                <div class="rounded-2xl border border-zinc-800 bg-zinc-900 p-5">
                    <div class="flex flex-wrap items-start gap-4">
                        <div class="flex size-16 shrink-0 flex-col items-center justify-center rounded-xl border-2 {{ $candidate->scoreColorClass() }}">
                            <span class="text-xl font-extrabold leading-none">{{ number_format($candidate->match_score, 0) }}%</span>
                            <span class="text-[9px] uppercase">#{{ $candidate->rank_position }}</span>
                        </div>
                        <div class="min-w-0 flex-1 space-y-1">
                            <h2 class="text-lg font-bold text-white">{{ $entity?->canonical_name }}</h2>
                            @if ($entity?->summary)
                                <p class="text-sm text-zinc-400">{{ $entity->summary }}</p>
                            @endif
                            @if ($entity && $entity->identifiers->isNotEmpty())
                                <div class="flex flex-wrap gap-1.5 pt-1">
                                    @foreach ($entity->identifiers as $id)
                                        <span class="rounded border border-zinc-700 bg-zinc-950 px-2 py-0.5 font-mono text-[11px] text-zinc-300">
                                            {{ strtoupper($id->type) }}: {{ $id->value_masked }}
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>

                    @if (! empty($factors))
                        <div class="mt-4 grid gap-1.5 border-t border-zinc-800 pt-3 sm:grid-cols-2">
                            @foreach (array_slice($factors, 0, 6) as $f)
                                <div class="flex items-center justify-between rounded-lg bg-zinc-950 px-3 py-1.5 text-xs">
                                    <span class="truncate text-zinc-300">{{ $f['label'] }}</span>
                                    <span class="ms-2 font-mono font-bold {{ ($f['points'] ?? 0) >= 0 ? 'text-emerald-400' : 'text-red-400' }}">
                                        {{ ($f['points'] ?? 0) >= 0 ? '+' : '' }}{{ $f['points'] ?? 0 }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @if ($entity && $entity->links->isNotEmpty())
                        <div class="mt-4 grid gap-2 border-t border-zinc-800 pt-3 sm:grid-cols-2">
                            @foreach ($entity->links->take(8) as $link)
                                <a href="{{ $link->safeUrl() }}" target="_blank" rel="noopener noreferrer" class="rounded-lg border border-zinc-800 bg-zinc-950 p-2.5 text-xs hover:border-cyan-500/40">
                                    <div class="text-[10px] font-semibold uppercase text-cyan-400">{{ $link->platform ?: $link->categoryLabel() }}</div>
                                    <div class="truncate font-medium text-white">{{ $link->title ?: $link->url }}</div>
                                    <div class="truncate font-mono text-[10px] text-zinc-500">{{ $link->url }}</div>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-zinc-700 p-10 text-center text-sm text-zinc-500">
                    No hay coincidencias activas incluidas en este informe.
                </div>
            @endforelse
        </div>

        <footer class="border-t border-zinc-800 pt-4 text-center text-[11px] text-zinc-500">
            Informe informativo generado por <strong>yunchosint</strong> a partir de fuentes abiertas legítimas.
        </footer>
    </div>
</body>
</html>
