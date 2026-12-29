<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Informe {{ $investigation->code }} — yunchosint</title>
    <style>
        @page {
            margin: 18mm 14mm 18mm 14mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9.5px;
            color: #18181b;
            line-height: 1.45;
            margin: 0;
            padding: 0;
        }
        .header {
            border-bottom: 3px solid #0891b2;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }
        .brand {
            font-size: 19px;
            font-weight: bold;
            color: #09090b;
        }
        .brand span { color: #0891b2; }
        .subtitle {
            font-size: 10px;
            color: #52525b;
            margin-top: 2px;
        }
        .summary-box {
            background: #f0f9ff;
            border-left: 4px solid #0891b2;
            padding: 10px 12px;
            margin-bottom: 14px;
        }
        .meta-box {
            background: #f4f4f5;
            border: 1px solid #e4e4e7;
            padding: 8px 10px;
            margin-bottom: 14px;
            font-size: 9px;
        }
        h2 {
            font-size: 12.5px;
            color: #0e7490;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 3px;
            margin-top: 16px;
            margin-bottom: 8px;
        }
        .section-note {
            font-size: 8.5px;
            color: #52525b;
            margin: 0 0 8px 0;
        }
        .card {
            border: 1px solid #d4d4d8;
            border-left: 4px solid #10b981;
            background: #ffffff;
            padding: 9px 11px;
            margin-bottom: 10px;
            page-break-inside: avoid;
        }
        .card-mid { border-left-color: #06b6d4; }
        .card-low { border-left-color: #f59e0b; }
        .card-ref { border-left-color: #71717a; }
        .card-title {
            font-size: 11px;
            font-weight: bold;
            color: #09090b;
            margin-bottom: 3px;
        }
        .score-pill {
            display: inline-block;
            background: #d1fae5;
            color: #065f46;
            font-weight: bold;
            font-size: 9px;
            padding: 1px 6px;
            margin-right: 5px;
        }
        .pill-gray {
            display: inline-block;
            background: #f4f4f5;
            color: #3f3f46;
            font-size: 8px;
            padding: 1px 5px;
            text-transform: uppercase;
        }
        .url-text {
            color: #0369a1;
            font-size: 7.5px;
            overflow-wrap: break-word;
            word-wrap: break-word;
            word-break: break-all;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-top: 6px;
        }
        th, td {
            border: 1px solid #e4e4e7;
            padding: 5px 6px;
            text-align: left;
            font-size: 8.2px;
            vertical-align: top;
            overflow-wrap: break-word;
            word-wrap: break-word;
            word-break: break-word;
        }
        th {
            background: #f4f4f5;
            font-weight: bold;
            color: #27272a;
        }
        ul.clean {
            margin: 4px 0 0 0;
            padding-left: 14px;
        }
        ul.clean li {
            margin-bottom: 2px;
            font-size: 8.5px;
            overflow-wrap: break-word;
            word-break: break-word;
        }
        .page-break { page-break-before: always; }
        .footer {
            position: fixed;
            bottom: -10mm;
            left: 0;
            right: 0;
            font-size: 7.5px;
            color: #71717a;
            border-top: 1px solid #e4e4e7;
            padding-top: 4px;
        }
    </style>
</head>
<body>
    <div class="footer">
        yunchosint · Caso {{ $investigation->code }} · Generado {{ $generatedAt->format('Y-m-d H:i') }} · Sin credenciales ni API Keys · Uso informativo sobre fuentes públicas
    </div>

    <!-- PARTE 1: INFORME CLARO PARA CUALQUIER PERSONA -->
    <div class="header">
        <div class="brand">yunch<span>osint</span> — Informe de Búsqueda y Coincidencias</div>
        <div class="subtitle">
            Código: <strong>{{ $investigation->code }}</strong> ·
            Fecha: {{ $generatedAt->format('d/m/Y H:i') }} ·
            Responsable: {{ $investigation->user?->name ?? 'Analista' }}
        </div>
    </div>

    <div class="meta-box">
        <div><strong>Título del caso:</strong> {{ $investigation->title }}</div>
        <div><strong>Lo que se buscó:</strong> "{{ $investigation->raw_input }}"</div>
        <div><strong>Motivo / Finalidad:</strong> {{ $purposes[$investigation->purpose] ?? $investigation->purpose }}</div>
        <div><strong>Total de coincidencias incluidas:</strong> {{ $activeCandidates->count() }} @if ($dismissedCount > 0) <span style="color:#b91c1c;">({{ $dismissedCount }} descartado(s) excluido(s))</span> @endif</div>
    </div>

    @if ($investigation->ai_executive_summary)
        <div class="summary-box">
            <strong>¿Qué se encontró? (Resumen sencillo)</strong><br>
            {{ $investigation->ai_executive_summary }}
        </div>
    @endif

    <h2>1. Resultados y Coincidencias (explicado de forma clara)</h2>
    <p class="section-note">
        A continuación se muestran todas las posibles opciones encontradas en fuentes públicas, ordenadas de mayor a menor nivel de coincidencia. El porcentaje refleja cuántos datos coincidieron con tu búsqueda.
    </p>

    @forelse ($activeCandidates as $candidate)
        @php
            $entity = $candidate->entity;
            $score = (float) $candidate->match_score;
            $cardClass = $score >= 75 ? 'card' : ($score >= 50 ? 'card card-mid' : ($score >= 30 ? 'card card-low' : 'card card-ref'));
            $levelLabel = $score >= 75 ? 'Coincidencia Alta' : ($score >= 50 ? 'Coincidencia Media-Alta' : ($score >= 30 ? 'Coincidencia Media' : 'Referencial'));
            $factors = (array) ($candidate->score_breakdown['factors'] ?? []);
            $ids = $entity?->identifiers->map(fn ($i) => strtoupper($i->type).': '.$i->value_masked)->implode(' · ') ?: '';
        @endphp

        <div class="{{ $cardClass }}">
            <div class="card-title">
                <span class="score-pill">#{{ $candidate->rank_position }} · {{ number_format($score, 0) }}%</span>
                {{ $entity?->canonical_name }}
                <span class="pill-gray">{{ $levelLabel }}</span>
            </div>

            @if ($entity?->summary)
                <div style="font-size: 8.8px; color: #3f3f46; margin-bottom: 4px;">{{ $entity->summary }}</div>
            @endif

            @if ($ids !== '')
                <div style="font-size: 8.2px; color: #18181b; margin-bottom: 3px;"><strong>Datos de referencia:</strong> {{ $ids }}</div>
            @endif

            @if (! empty($factors))
                <div style="font-size: 8.2px; color: #065f46; margin-top: 3px;"><strong>¿Por qué coincidió?</strong></div>
                <ul class="clean">
                    @foreach ($factors as $f)
                        <li>{{ $f['label'] }} ({{ ($f['points'] ?? 0) >= 0 ? '+' : '' }}{{ $f['points'] ?? 0 }} pts)</li>
                    @endforeach
                </ul>
            @endif

            @if ($entity && $entity->attributesList->isNotEmpty())
                <div style="font-size: 8.1px; color: #3f3f46; margin-top: 4px;">
                    <strong>Otros datos públicos:</strong>
                    @foreach ($entity->attributesList->take(6) as $attr)
                        <span>{{ $attr->attr_key }}: {{ \Illuminate\Support\Str::limit($attr->attr_value, 60) }}@if (! $loop->last) · @endif</span>
                    @endforeach
                </div>
            @endif

            @if ($entity && $entity->links->isNotEmpty())
                <div style="font-size: 8.1px; color: #0369a1; margin-top: 4px;"><strong>Enlaces para revisar o verificar:</strong></div>
                <ul class="clean">
                    @foreach ($entity->links->take(8) as $link)
                        <li>
                            <strong>{{ $link->platform }}:</strong> {{ \Illuminate\Support\Str::limit($link->title ?: $link->categoryLabel(), 70) }}<br>
                            <span class="url-text">{{ $link->url }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($candidate->analyst_notes)
                <div style="margin-top: 4px; font-size: 8.2px; background: #fefce8; padding: 3px 6px; border: 1px solid #fde047;">
                    <strong>Nota del analista:</strong> {{ $candidate->analyst_notes }}
                </div>
            @endif
        </div>
    @empty
        <div class="meta-box">No se encontraron coincidencias automáticas en las fuentes públicas consultadas.</div>
    @endforelse

    <!-- PARTE 2: ANEXO TÉCNICO -->
    <div class="page-break"></div>

    <h2>2. Anexo Técnico (para analistas y auditoría)</h2>
    <p class="section-note">
        Esta sección documenta la trazabilidad técnica de la investigación: planificador utilizado, fuentes HTTP consultadas, códigos de respuesta y tiempos de ejecución. No incluye claves ni secretos de API.
    </p>

    <div class="meta-box">
        <div><strong>Tipo técnico:</strong> {{ $investigation->target_type->value }} · <strong>Estado:</strong> {{ $investigation->status->value }}</div>
        <div><strong>Planificador IA:</strong> {{ $investigation->ai_provider_used ?: 'deterministic_fallback' }}</div>
        <div><strong>Consultas ejecutadas:</strong> {{ $investigation->completed_queries }} / {{ $investigation->total_queries }}</div>
    </div>

    @if (! empty($investigation->parsed_plan))
        @php $plan = (array) $investigation->parsed_plan; @endphp
        <table>
            <thead>
                <tr>
                    <th style="width: 24%;">Parámetro extraído</th>
                    <th style="width: 76%;">Valor</th>
                </tr>
            </thead>
            <tbody>
                <tr><td>Nombres / alias</td><td>{{ implode(', ', (array) ($plan['names'] ?? [])) ?: '—' }}</td></tr>
                <tr><td>Ubicaciones</td><td>{{ implode(', ', (array) ($plan['locations'] ?? [])) ?: '—' }}</td></tr>
                <tr><td>Teléfonos / Placas</td><td>{{ implode(', ', array_merge((array) ($plan['phones'] ?? []), (array) ($plan['license_plates'] ?? []))) ?: '—' }}</td></tr>
                <tr><td>Palabras clave</td><td>{{ implode(', ', (array) ($plan['keywords'] ?? [])) ?: '—' }}</td></tr>
                @if (! empty($plan['image_notes']))
                    <tr><td>Escaneo visual IA</td><td>{{ $plan['image_notes'] }}</td></tr>
                @endif
            </tbody>
        </table>
    @endif

    <h2>3. Registro de Consultas a Fuentes y APIs</h2>
    <table>
        <thead>
            <tr>
                <th style="width: 26%;">Proveedor / Fuente</th>
                <th style="width: 34%;">Parámetro enviado</th>
                <th style="width: 14%;">Estado</th>
                <th style="width: 10%;">HTTP</th>
                <th style="width: 16%;">Latencia / Res.</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($investigation->queries as $q)
                <tr>
                    <td>{{ $q->provider_name }}</td>
                    <td class="url-text" style="color:#27272a;">{{ $q->query_text }}</td>
                    <td>{{ strtoupper($q->status) }}</td>
                    <td>{{ $q->http_status ?? '—' }}</td>
                    <td>{{ $q->duration_ms !== null ? $q->duration_ms.' ms' : '—' }} · {{ $q->results_count }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>4. Nota Metodológica y Legal</h2>
    <p class="section-note">
        yunchosint recopila información únicamente de fuentes abiertas legítimas y APIs autorizadas. Los enlaces clasificados como "Verificación Manual" dirigen a portales externos oficiales o buscadores públicos que deben ser consultados directamente por el usuario respetando sus términos de uso y la Ley Orgánica de Protección de Datos Personales (LOPDP).
    </p>
</body>
</html>
