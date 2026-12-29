@props([
    'sidebar' => false,
])

<a {{ $attributes->merge(['class' => 'flex items-center gap-2.5']) }}>
    <div class="flex aspect-square size-8 items-center justify-center rounded-lg bg-gradient-to-br from-cyan-500 to-emerald-500 text-zinc-950 shadow-sm shadow-cyan-500/20">
        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z" />
            <circle cx="12" cy="11" r="2.5" />
            <path d="M12 13.5v2" />
        </svg>
    </div>
    <div class="grid flex-1 text-start leading-tight">
        <span class="truncate text-sm font-bold tracking-tight text-zinc-900 dark:text-white">
            yunch<span class="text-cyan-500">osint</span>
        </span>
        <span class="truncate text-[10px] font-medium uppercase tracking-widest text-zinc-500 dark:text-zinc-400">
            EC · Cyber Intel
        </span>
    </div>
</a>
