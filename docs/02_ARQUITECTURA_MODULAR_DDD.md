# yunchosint — Arquitectura Modular y Principios DDD

Este documento define la organización técnica de **yunchosint** para mantener el código limpio, extensible y listo para crecer de herramienta de portafolio a SaaS multi-tenant sin reescribir la base.

---

## 1. Stack Tecnológico

| Capa | Tecnología | Motivo |
| :--- | :--- | :--- |
| **Runtime local (Windows)** | **Laravel Herd (Free)** | PHP actualizado, Composer, Node, Nginx y `.test` con SSL sin duplicar MySQL |
| **Base de datos** | **MySQL Server 8.4** + **DBeaver** | Ya instalados; soporte nativo para JSON, `FULLTEXT` e índices avanzados |
| **Backend** | **Laravel 12** (PHP 8.3+) | Ecosistema maduro, colas nativas, HTTP Client, cifrado, Fortify |
| **Frontend reactivo** | **Livewire Starter Kit** (Livewire + **Flux UI** + Alpine.js + Tailwind CSS v4) | Desarrollo ágil en PHP/Blade, auth/2FA/dashboard incluidos |
| **Procesamiento asíncrono** | **Laravel Queues (`database` → `redis` opcional)** + `Bus::batch` | Consultas OSINT en paralelo sin bloquear la UI |
| **IA** | **Google Gemini API** (por defecto familia *Flash-Lite* vía REST con *Structured Outputs*) | Rápida, económica/generosa en free tier, salida JSON estricta |
| **Reportes** | **`barryvdh/laravel-dompdf`** (PDF) + JSON Resource versionado | Cero dependencias externas en Windows |
| **Testing / Calidad** | **Pest** + Laravel Pint | Pruebas unitarias y de integración por módulo |

---

## 2. Estructura Modular (Bounded Contexts)

```text
app/
├── Models/                      # User (y helpers globales mínimos)
└── Modules/
    ├── Tenancy/                 # Workspaces, miembros, roles, Global Scope workspace_id
    │   ├── Models/
    │   ├── Policies/
    │   └── Scopes/
    ├── Providers/               # Catálogo editable de APIs, URLs, logos y claves cifradas
    │   ├── Actions/             # TestProviderConnectionAction, UpsertProviderAction
    │   ├── DTOs/
    │   ├── Enums/               # ProviderCategory, ConnectorType, AuthType
    │   ├── Models/              # ApiProvider
    │   └── Services/            # UrlSafetyValidator (anti-SSRF)
    ├── Investigations/          # Casos, consultas, estado de ejecución y batching
    │   ├── Actions/             # CreateInvestigationAction, DispatchInvestigationAction
    │   ├── DTOs/
    │   ├── Enums/               # InvestigationType, InvestigationStatus
    │   ├── Jobs/                # RunConnectorQueryJob, FinalizeInvestigationJob
    │   └── Models/              # Investigation, SearchQuery, RawEvidence
    ├── Connectors/              # Adaptadores OSINT desacoplados
    │   ├── Contracts/           # SourceConnectorInterface
    │   ├── DTOs/                # ConnectorRequest, ConnectorResult, EvidenceItem
    │   ├── Registry/            # ConnectorResolver (elige adaptador según ApiProvider)
    │   └── Adapters/
    │       ├── SandboxEcuadorAdapter.php
    │       ├── SercopOcdsAdapter.php
    │       ├── ScvsCompaniesAdapter.php
    │       ├── CrtShAdapter.php
    │       ├── DnsRdapAdapter.php
    │       ├── WaybackAdapter.php
    │       ├── GitHubAdapter.php
    │       ├── GravatarAdapter.php
    │       ├── UrlScanAdapter.php
    │       ├── NominatimGeoAdapter.php
    │       ├── UsernameProbeAdapter.php
    │       ├── WebSearchApiAdapter.php    # SearXNG / Tavily / Serper / Exa / Firecrawl
    │       ├── GenericRestAdapter.php     # Para APIs personalizadas agregadas desde UI
    │       └── AssistedLinkAdapter.php    # Enlaces profundos oficiales (SRI/SENESCYT/ANT/SATJE)
    ├── Entities/                # Entidades normalizadas, atributos, enlaces y relaciones
    │   ├── Enums/
    │   └── Models/              # Entity, EntityIdentifier, EntityAttribute, EntityLink, EntityRelationship
    ├── Scoring/                 # Motor determinístico de probabilidad (%)
    │   ├── DTOs/                # ScoreBreakdown
    │   └── Services/            # CandidateScoringService, EntityDeduplicator, EcuadorIdValidator
    ├── AI/                      # Integración Gemini + fallback determinístico
    │   ├── Contracts/           # AiPlannerInterface
    │   ├── DTOs/                # SearchPlanDTO
    │   └── Services/            # GeminiClient, DeterministicQueryPlanner
    ├── Reporting/               # Exportaciones JSON y PDF + integridad
    │   ├── Actions/             # ExportJsonAction, ExportPdfAction
    │   ├── DTOs/
    │   └── Models/              # Export
    └── Audit/                   # Trazabilidad de acciones sensibles (LOPDP / seguridad)
        ├── Models/              # AuditLog
        └── Services/            # AuditLogger
```

---

## 3. Flujo de una Investigación (End-to-End)

```mermaid
flowchart TD
    A["Usuario ingresa consulta (texto, RUC, dominio o imagen)"] --> B["CreateInvestigationAction valida y registra finalidad"]
    B --> C{"¿Gemini API activa?"}
    C -->|Sí| D["GeminiClient: Structured Output JSON (1 llamada)"]
    C -->|No / Error 429| E["DeterministicQueryPlanner (regex + reglas locales)"]
    D --> F["Plan de búsqueda + queries por conector"]
    E --> F
    F --> G["Bus::batch despacha RunConnectorQueryJob en paralelo"]
    G --> H{"¿Existe caché válida en raw_evidences?"}
    H -->|Sí| I["Reutiliza evidencia y registra hit de caché"]
    H -->|No| J["Adapter HTTP (rate limit + timeout + anti-SSRF)"]
    J --> K["Guarda raw_evidences (JSON + SHA-256 + fecha)"]
    I --> L["Normaliza Entities, Attributes, Identifiers y Links"]
    K --> L
    L --> M["FinalizeInvestigationJob"]
    M --> N["EntityDeduplicator + CandidateScoringService (0-100% explicable)"]
    N --> O{"¿Gemini disponible?"}
    O -->|Sí| P["Resumen ejecutivo con citas (2da llamada)"]
    O -->|No| Q["Resumen estructurado automático"]
    P --> R["Livewire muestra KPIs, evidencias y exportaciones PDF/JSON"]
    Q --> R
```

---

## 4. Diseño del Panel de Proveedores y APIs (Sin Tocar Código)

El dashboard de **Proveedores y Herramientas** permite administrar todas las fuentes desde la interfaz:

* **Identidad visual:** nombre, proveedor, color/badge y **logo** (SVG integrado por proveedor o archivo subido / URL de icono).
* **Seguridad de credenciales:**
  * `api_key` y `api_secret` se guardan con el cast `encrypted` de Laravel (nunca en texto plano en MySQL).
  * En el formulario, el campo es `type="password"` con un **botón de ojo (ver/ocultar)** que solicita la revelación bajo demanda y registra el evento en `audit_logs` (`provider.secret_revealed`).
  * Al editar un proveedor sin cambiar la clave, la existente se conserva intacta.
  * Las exportaciones PDF/JSON **nunca** leen `api_key` ni `headers` sensibles.
* **Protección SSRF (`UrlSafetyValidator`):**
  * Solo permite esquemas `https://` y `http://`.
  * Bloquea rangos privados/loopback y endpoints de metadata (`169.254.169.254`, `10.x`, `172.16.x`, `192.168.x`), **excepto** cuando el administrador marca explícitamente `allow_local_host = true` para un servicio propio como **SearXNG en Docker** (`http://localhost:8080`).
* **Prueba de conexión (`TestProviderConnectionAction`):**
  * Realiza un ping ligero al `health_endpoint` o `base_url`.
  * Actualiza `last_status` (`ok`, `error`, `unauthorized`, `rate_limited`), `last_latency_ms`, `last_checked_at` y `last_error`.
* **Conectores genéricos:**
  * Si agregas una API REST nueva que devuelva JSON, `GenericRestAdapter` reemplaza `{query}` en la URL/headers, captura la respuesta en `raw_evidences` y extrae pares clave-valor y URLs automáticamente sin programar PHP.

---

## 5. Estrategia de IA con Gemini (Optimización de Cuota Gratuita)

1. **Solo 2 llamadas por caso** (en vez de 1 por cada resultado):
   - *Llamada 1 (`plan`):* convierte texto libre en JSON estructurado (`target_type`, `names[]`, `age_range`, `locations[]`, `keywords[]`, `domains[]`, `usernames[]`, `dorks[]`).
   - *Llamada 2 (`synthesize`):* recibe los candidatos ya deduplicados y con su `match_score` calculado para redactar un resumen ejecutivo claro, indicando qué fuentes respaldan cada afirmación.
2. **Modelo configurable:** `gemini_model` se guarda en el proveedor `Gemini AI` del dashboard (fallback a `env('GEMINI_MODEL', 'gemini-2.5-flash-lite')` / el Flash-Lite vigente en tu cuenta de AI Studio).
3. **Resiliencia:** manejo de HTTP `429 RESOURCE_EXHAUSTED` con *backoff exponencial* y degradación automática al planner determinístico.
4. **Caché:** la tabla `raw_evidences` almacena `payload_hash` y `expires_at` para evitar repetir llamadas idénticas.

---

## 6. Motor Determinístico de Coincidencia (`CandidateScoringService`)

> **Principio de diseño:** la IA **no** inventa el porcentaje de coincidencia. El score es matemático, reproducible y explicable.

### Reglas base (0 a 100 puntos)
| Factor | Peso base | Condición |
| :--- | :---: | :--- |
| Identificador exacto (cédula / RUC / placa / dominio) | **+50** | Coincidencia exacta verificada |
| Nombre completo exacto | **+30** | Nombres y apellidos normalizados (sin tildes) |
| Coincidencia parcial de nombre | **+10 a +20** | Similitud textual / tokens coincidentes |
| Ubicación (provincia / ciudad / cantón) | **+15** | Coincide con la consulta |
| Rango de edad compatible | **+10** | Dentro de ±2 años |
| Contexto (moto, profesión, empresa, keyword) | **+10** | Aparece en atributos o snippet |
| Validación cruzada (2+ fuentes independientes) | **+10** | Al menos 2 conectores distintos respaldan |
| Factor de confiabilidad de fuente | `×1.0` oficial / `×0.85` API / `×0.65` web / `×0.5` social | Modula el peso de atributos |
| Contradicción fuerte (p. ej. ciudad/año incompatible) | **-20** | Penalización explícita |

El resultado final se acota al rango `[0, 100]` y se guarda en `investigation_candidates.score_breakdown`:

```json
{
  "total": 89,
  "factors": [
    { "code": "name_exact", "label": "Nombre completo coincidente", "points": 30, "source": "sandbox_ec" },
    { "code": "location_match", "label": "Ubicación: Santo Domingo", "points": 15, "source": "sandbox_ec" },
    { "code": "age_match", "label": "Edad dentro de rango (22 ±2)", "points": 10, "source": "sandbox_ec" },
    { "code": "keyword_match", "label": "Coincidencia contextual: moto", "points": 14, "source": "web_search" },
    { "code": "cross_source", "label": "Respaldado por 2+ fuentes", "points": 20, "source": "multiple" }
  ]
}
```

---

## 7. Multi-tenancy Ligero (`workspace_id`)

* Todas las tablas de dominio (`api_providers`, `investigations`, `search_queries`, `raw_evidences`, `entities`, `exports`, `audit_logs`) incluyen `workspace_id` con clave foránea e índice compuesto.
* Un proveedor global puede tener `workspace_id = NULL` (*plantilla del sistema* lista para clonar/usar) o pertenecer a un workspace específico.
* El trait `BelongsToWorkspace` aplica automáticamente el filtro por el workspace activo del usuario autenticado.
