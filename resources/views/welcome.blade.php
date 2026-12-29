<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>yunchosint — Plataforma OSINT Modular &amp; Ciberseguridad</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-zinc-950 text-zinc-100 antialiased">
        <div class="mx-auto flex min-h-screen max-w-6xl flex-col px-6 py-8">
            <header class="flex items-center justify-between">
                <x-app-logo href="{{ route('home') }}" />
                <div class="flex items-center gap-3">
                    @auth
                        <a href="{{ route('dashboard') }}" class="rounded-lg bg-cyan-500 px-4 py-2 text-sm font-semibold text-zinc-950 hover:bg-cyan-400">
                            Ir al Dashboard
                        </a>
                    @else
                        <a href="{{ route('login') }}" class="rounded-lg border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-200 hover:bg-zinc-800">
                            Iniciar sesión
                        </a>
                        @if (Route::has('register'))
                            <a href="{{ route('register') }}" class="rounded-lg bg-cyan-500 px-4 py-2 text-sm font-semibold text-zinc-950 hover:bg-cyan-400">
                                Crear cuenta
                            </a>
                        @endif
                    @endauth
                </div>
            </header>

            <main class="flex flex-1 flex-col justify-center py-16">
                <div class="inline-flex w-fit items-center gap-2 rounded-full border border-cyan-500/30 bg-cyan-500/10 px-3 py-1 text-xs font-medium text-cyan-400">
                    <span class="size-1.5 rounded-full bg-cyan-400"></span>
                    Laravel 13 · Livewire 4 · DDD Modular · MySQL 8.4
                </div>

                <h1 class="mt-6 max-w-3xl text-4xl font-extrabold tracking-tight text-white sm:text-6xl">
                    Inteligencia de fuentes abiertas con <span class="bg-gradient-to-r from-cyan-400 to-emerald-400 bg-clip-text text-transparent">scoring verificable</span>
                </h1>

                <p class="mt-5 max-w-2xl text-base leading-relaxed text-zinc-400 sm:text-lg">
                    Centraliza investigaciones de personas (sandbox sintético Ecuador), empresas (SERCOP/SCVS) y activos de ciberseguridad (crt.sh, DNS/RDAP, Wayback, GitHub, URLScan) con planificación IA, panel cifrado de APIs y exportaciones PDF/JSON.
                </p>

                <div class="mt-8 flex flex-wrap gap-4">
                    <a href="{{ route('login') }}" class="rounded-xl bg-cyan-500 px-6 py-3 text-sm font-semibold text-zinc-950 shadow-lg shadow-cyan-500/20 hover:bg-cyan-400">
                        Acceder al Centro OSINT
                    </a>
                    <a href="{{ route('register') }}" class="rounded-xl border border-zinc-700 bg-zinc-900 px-6 py-3 text-sm font-medium text-zinc-200 hover:bg-zinc-800">
                        Crear workspace
                    </a>
                </div>

                <div class="mt-14 grid gap-4 sm:grid-cols-3">
                    <div class="rounded-2xl border border-zinc-800 bg-zinc-900/70 p-5">
                        <div class="text-sm font-bold text-cyan-400">Panel de APIs sin código</div>
                        <p class="mt-1.5 text-xs leading-relaxed text-zinc-400">Agrega URLs, APIs y logos desde la UI con claves cifradas AES-256, revelación auditada, anti-SSRF y prueba de conexión.</p>
                    </div>
                    <div class="rounded-2xl border border-zinc-800 bg-zinc-900/70 p-5">
                        <div class="text-sm font-bold text-emerald-400">KPI de probabilidad explicable</div>
                        <p class="mt-1.5 text-xs leading-relaxed text-zinc-400">Motor determinístico 0–100% con desglose matemático por criterio, corroboración multi-fuente y evidencia SHA-256.</p>
                    </div>
                    <div class="rounded-2xl border border-zinc-800 bg-zinc-900/70 p-5">
                        <div class="text-sm font-bold text-violet-400">Exportaciones &amp; LOPDP</div>
                        <p class="mt-1.5 text-xs leading-relaxed text-zinc-400">Informes ejecutivos PDF y JSON versionado, finalidad obligatoria por caso, identificadores enmascarados y auditoría append-only.</p>
                    </div>
                </div>
            </main>

            <footer class="flex items-center justify-between border-t border-zinc-800 pt-6 text-xs text-zinc-500">
                <span>yunchosint · Proyecto modular OSINT &amp; Ciberseguridad</span>
                <span>Multi-tenant ready (workspace_id)</span>
            </footer>
        </div>
    </body>
</html>
