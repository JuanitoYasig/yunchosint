# yunchosint — Diseño de Base de Datos Normalizada (MySQL 8.4)

El esquema sigue la **Tercera Forma Normal (3FN)**, separa claramente **consulta → evidencia cruda → entidad normalizada → ranking**, aplica aislamiento por **`workspace_id`** y mantiene trazabilidad completa de cada dato para verificabilidad y cumplimiento de LOPDP.

---

## 1. Diagrama Entidad-Relación (ER)

```mermaid
erDiagram
    WORKSPACES ||--o{ WORKSPACE_USER : has
    USERS ||--o{ WORKSPACE_USER : belongs_to
    WORKSPACES ||--o{ API_PROVIDERS : configures
    WORKSPACES ||--o{ INVESTIGATIONS : owns
    WORKSPACES ||--o{ ENTITIES : owns
    WORKSPACES ||--o{ AUDIT_LOGS : logs

    INVESTIGATIONS ||--o{ SEARCH_QUERIES : executes
    API_PROVIDERS ||--o{ SEARCH_QUERIES : serves
    SEARCH_QUERIES ||--o{ RAW_EVIDENCES : captures
    INVESTIGATIONS ||--o{ INVESTIGATION_CANDIDATES : ranks
    ENTITIES ||--o{ INVESTIGATION_CANDIDATES : scored_in

    ENTITIES ||--o{ ENTITY_IDENTIFIERS : has
    ENTITIES ||--o{ ENTITY_ATTRIBUTES : has
    ENTITIES ||--o{ ENTITY_LINKS : has
    ENTITIES ||--o{ ENTITY_RELATIONSHIPS : links

    RAW_EVIDENCES ||--o{ ENTITY_IDENTIFIERS : backs
    RAW_EVIDENCES ||--o{ ENTITY_ATTRIBUTES : backs
    RAW_EVIDENCES ||--o{ ENTITY_LINKS : backs
    RAW_EVIDENCES ||--o{ ENTITY_RELATIONSHIPS : backs

    INVESTIGATIONS ||--o{ EXPORTS : produces
    USERS ||--o{ EXPORTS : downloads
```

---

## 2. Diccionario de Tablas

### 2.1 Tenancy y Usuarios

#### `workspaces`
| Columna | Tipo | Notas |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK` | |
| `name` | `VARCHAR(120)` | Nombre del espacio de trabajo |
| `slug` | `VARCHAR(140) UNIQUE` | Identificador URL |
| `owner_id` | `BIGINT UNSIGNED FK -> users.id` | Creador/propietario |
| `is_personal` | `BOOLEAN DEFAULT true` | Workspace inicial del usuario |
| `plan` | `VARCHAR(40) DEFAULT 'portfolio'` | Preparado para SaaS futuro |
| `monthly_query_limit` | `INT UNSIGNED NULL` | Límite opcional para SaaS |
| `settings` | `JSON NULL` | Preferencias por workspace |
| `timestamps` | | |

#### `workspace_user`
| Columna | Tipo | Notas |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK` | |
| `workspace_id` | `BIGINT UNSIGNED FK -> workspaces.id` | `CASCADE` |
| `user_id` | `BIGINT UNSIGNED FK -> users.id` | `CASCADE` |
| `role` | `ENUM('owner','analyst','viewer')` | RBAC del workspace |
| `timestamps` | | `UNIQUE(workspace_id, user_id)` |

---

### 2.2 Catálogo Editable de APIs y Herramientas

#### `api_providers`
| Columna | Tipo | Notas |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK` | |
| `workspace_id` | `BIGINT UNSIGNED NULL FK -> workspaces.id` | `NULL` = plantilla global |
| `name` | `VARCHAR(120)` | Ej. `SERCOP OCDS`, `Gemini AI`, `crt.sh` |
| `slug` | `VARCHAR(100)` | Ej. `sercop_ocds` (`UNIQUE(workspace_id, slug)`) |
| `vendor` | `VARCHAR(100) NULL` | Ej. `Google`, `Gobierno EC`, `GitHub` |
| `category` | `VARCHAR(50)` | `ai`, `open_data_ec`, `web_search`, `cyber_osint`, `identity_sandbox`, `social_username`, `geo`, `official_portal` |
| `connector_type` | `VARCHAR(40)` | `api_rest`, `open_dataset`, `assisted_link`, `sandbox`, `internal` |
| `adapter_key` | `VARCHAR(80)` | Clave de resolución en `ConnectorResolver` (p. ej. `generic_rest`, `crt_sh`) |
| `logo_icon` | `VARCHAR(80) NULL` | Nombre de icono / SVG clave del catálogo |
| `logo_url` | `VARCHAR(500) NULL` | Logo externo o ruta local subida en storage |
| `brand_color` | `VARCHAR(20) NULL` | Color hex para badge visual |
| `description` | `TEXT NULL` | Descripción breve de qué datos devuelve |
| `base_url` | `VARCHAR(500)` | URL base oficial |
| `endpoint_template` | `VARCHAR(600) NULL` | Ej. `/api/search?q={query}` |
| `health_endpoint` | `VARCHAR(500) NULL` | URL ligera para botón **Probar conexión** |
| `http_method` | `ENUM('GET','POST') DEFAULT 'GET'` | |
| `auth_type` | `ENUM('none','api_key_header','bearer_token','query_param','basic_auth')` | |
| `auth_param_name` | `VARCHAR(100) NULL` | Ej. `X-API-Key`, `Authorization`, `key` |
| `api_key` | `TEXT NULL` | **Cifrado** (`encrypted` cast en Eloquent) |
| `api_secret` | `TEXT NULL` | **Cifrado** (`encrypted` cast, opcional) |
| `default_headers` | `JSON NULL` | Cabeceras no sensibles adicionales |
| `config` | `JSON NULL` | Opciones propias (`model`, `max_results`, `country_code`, etc.) |
| `docs_url` | `VARCHAR(500) NULL` | Enlace a documentación oficial |
| `free_tier_notes` | `VARCHAR(255) NULL` | Ej. `Gratis ~500 RPD`, `Ilimitado oficial` |
| `requires_key` | `BOOLEAN DEFAULT false` | Indica si necesita API Key para activarse |
| `allow_local_host` | `BOOLEAN DEFAULT false` | Solo `true` para servicios propios locales como SearXNG |
| `is_active` | `BOOLEAN DEFAULT true` | Switch visual On/Off |
| `sort_order` | `INT UNSIGNED DEFAULT 100` | Orden en dashboard |
| `rate_limit_rpm` | `INT UNSIGNED DEFAULT 30` | Tope cortés de peticiones/minuto |
| `timeout_seconds` | `TINYINT UNSIGNED DEFAULT 15` | Timeout HTTP |
| `cache_ttl_hours` | `INT UNSIGNED DEFAULT 24` | TTL de caché en `raw_evidences` |
| `reliability_weight` | `DECIMAL(3,2) DEFAULT 0.75` | Peso de confiabilidad (0.10–1.00) para scoring |
| `last_status` | `VARCHAR(30) NULL` | `ok`, `error`, `unauthorized`, `rate_limited`, `untested` |
| `last_latency_ms` | `INT UNSIGNED NULL` | |
| `last_error` | `TEXT NULL` | |
| `last_checked_at` | `TIMESTAMP NULL` | |
| `timestamps` | | |

---

### 2.3 Investigaciones, Consultas y Evidencia Cruda

#### `investigations`
| Columna | Tipo | Notas |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK` | |
| `workspace_id` | `BIGINT UNSIGNED FK -> workspaces.id` | Índice |
| `user_id` | `BIGINT UNSIGNED FK -> users.id` | Analista creador |
| `code` | `VARCHAR(32) UNIQUE` | Ej. `INV-2026-0001` |
| `title` | `VARCHAR(180)` | Título corto del caso |
| `target_type` | `ENUM('auto','person','company','domain_username')` | |
| `raw_input` | `TEXT` | Texto original ingresado por el usuario |
| `purpose` | `VARCHAR(120)` | Finalidad legal/técnica (LOPDP) |
| `parsed_plan` | `JSON NULL` | Plan estructurado generado por Gemini o planner local |
| `ai_provider_used` | `VARCHAR(80) NULL` | `gemini_ai` / `deterministic_fallback` |
| `ai_executive_summary` | `LONGTEXT NULL` | Resumen ejecutivo con citas |
| `status` | `ENUM('pending','running','completed','partial','failed')` | Estado global |
| `batch_id` | `VARCHAR(100) NULL` | ID de `Bus::batch` |
| `total_queries` | `INT UNSIGNED DEFAULT 0` | Progreso |
| `completed_queries` | `INT UNSIGNED DEFAULT 0` | Progreso |
| `started_at` | `TIMESTAMP NULL` | |
| `completed_at` | `TIMESTAMP NULL` | |
| `deleted_at` | `TIMESTAMP NULL` | Soft delete |
| `timestamps` | | `INDEX(workspace_id, status, created_at)` |

#### `search_queries`
| Columna | Tipo | Notas |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK` | |
| `workspace_id` | `BIGINT UNSIGNED FK -> workspaces.id` | |
| `investigation_id` | `BIGINT UNSIGNED FK -> investigations.id` | `CASCADE` |
| `api_provider_id` | `BIGINT UNSIGNED NULL FK -> api_providers.id` | `SET NULL` |
| `provider_slug` | `VARCHAR(100)` | Histórico inmutable |
| `query_text` | `VARCHAR(500)` | Parámetro enviado |
| `request_params` | `JSON NULL` | Parámetros sanitizados (sin claves) |
| `status` | `ENUM('pending','running','cached','completed','failed','skipped')` | |
| `http_status` | `SMALLINT UNSIGNED NULL` | |
| `duration_ms` | `INT UNSIGNED NULL` | |
| `results_count` | `INT UNSIGNED DEFAULT 0` | |
| `error_message` | `TEXT NULL` | |
| `executed_at` | `TIMESTAMP NULL` | |
| `timestamps` | | `INDEX(investigation_id, status)` |

#### `raw_evidences`
| Columna | Tipo | Notas |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK` | |
| `workspace_id` | `BIGINT UNSIGNED FK -> workspaces.id` | |
| `search_query_id` | `BIGINT UNSIGNED NULL FK -> search_queries.id` | `SET NULL` |
| `source_name` | `VARCHAR(120)` | Ej. `crt.sh`, `SERCOP OCDS` |
| `source_type` | `VARCHAR(50)` | `official`, `open_api`, `web_search`, `sandbox`, `assisted_link` |
| `cache_key` | `CHAR(64)` | SHA-256 `(provider_slug + normalized_query)` |
| `external_url` | `VARCHAR(1000) NULL` | URL verificable del recurso |
| `http_status` | `SMALLINT UNSIGNED NULL` | |
| `payload_hash` | `CHAR(64)` | SHA-256 del cuerpo guardado |
| `raw_payload` | `LONGTEXT` | Respuesta JSON o resumen normalizado |
| `retrieved_at` | `TIMESTAMP` | Fecha exacta de captura |
| `expires_at` | `TIMESTAMP NULL` | Fecha de expiración de caché |
| `timestamps` | | `INDEX(workspace_id, cache_key, expires_at)` |

---

### 2.4 Entidades, Identificadores, Atributos, Enlaces y Scoring

#### `entities`
| Columna | Tipo | Notas |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK` | |
| `workspace_id` | `BIGINT UNSIGNED FK -> workspaces.id` | |
| `type` | `ENUM('person','company','vehicle','domain','account')` | |
| `canonical_name` | `VARCHAR(255)` | Nombre principal normalizado |
| `normalized_name` | `VARCHAR(255)` | Minúsculas, sin tildes (para búsqueda/scoring) |
| `summary` | `TEXT NULL` | Descripción breve |
| `is_synthetic` | `BOOLEAN DEFAULT false` | `true` si proviene de `SandboxConnector` |
| `timestamps` | | `FULLTEXT(canonical_name, normalized_name)` |

#### `investigation_candidates` (Tabla pivote con KPI %)
| Columna | Tipo | Notas |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK` | |
| `investigation_id` | `BIGINT UNSIGNED FK -> investigations.id` | `CASCADE` |
| `entity_id` | `BIGINT UNSIGNED FK -> entities.id` | `CASCADE` |
| `match_score` | `DECIMAL(5,2)` | `0.00` a `100.00` (KPI %) |
| `rank_position` | `INT UNSIGNED` | 1, 2, 3... |
| `score_breakdown` | `JSON` | Factores positivos/negativos explicables |
| `ai_explanation` | `TEXT NULL` | Explicación generada por IA |
| `analyst_status` | `ENUM('pending','confirmed','dismissed','needs_review') DEFAULT 'pending'` | |
| `analyst_notes` | `TEXT NULL` | |
| `timestamps` | | `UNIQUE(investigation_id, entity_id)` |

#### `entity_identifiers`
| Columna | Tipo | Notas |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK` | |
| `entity_id` | `BIGINT UNSIGNED FK -> entities.id` | `CASCADE` |
| `raw_evidence_id` | `BIGINT UNSIGNED NULL FK -> raw_evidences.id` | Trazabilidad |
| `type` | `ENUM('cedula','ruc','placa','email','phone','username','domain','scvs_expediente','sercop_code')` | |
| `value_hash` | `CHAR(64)` | SHA-256 para búsqueda/deduplicación indexada |
| `value_encrypted` | `TEXT` | Valor **cifrado** (Laravel `encrypted`) |
| `value_masked` | `VARCHAR(120)` | Ej. `17******89` o dominio visible |
| `is_verified` | `BOOLEAN DEFAULT false` | |
| `timestamps` | | `INDEX(entity_id, type)`, `INDEX(type, value_hash)` |

#### `entity_attributes`
| Columna | Tipo | Notas |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK` | |
| `entity_id` | `BIGINT UNSIGNED FK -> entities.id` | `CASCADE` |
| `raw_evidence_id` | `BIGINT UNSIGNED NULL FK -> raw_evidences.id` | |
| `attr_key` | `VARCHAR(80)` | Ej. `city`, `province`, `age`, `activity`, `vehicle_type`, `ip`, `mx_record` |
| `attr_value` | `TEXT` | Conserva múltiples valores si distintas fuentes difieren |
| `confidence` | `DECIMAL(3,2) DEFAULT 0.70` | `0.00` – `1.00` |
| `observed_at` | `TIMESTAMP NULL` | |
| `timestamps` | | `INDEX(entity_id, attr_key)` |

#### `entity_links`
| Columna | Tipo | Notas |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK` | |
| `entity_id` | `BIGINT UNSIGNED FK -> entities.id` | `CASCADE` |
| `raw_evidence_id` | `BIGINT UNSIGNED NULL FK -> raw_evidences.id` | |
| `category` | `ENUM('social_profile','document_pdf','video','image','news','official_record','assisted_portal','code_repo','domain_asset')` | |
| `platform` | `VARCHAR(80) NULL` | Ej. `GitHub`, `SRI`, `SENESCYT`, `YouTube` |
| `url` | `VARCHAR(1000)` | Enlace verificable |
| `url_hash` | `CHAR(64)` | Deduplicación |
| `title` | `VARCHAR(255) NULL` | |
| `snippet` | `TEXT NULL` | |
| `http_status` | `SMALLINT UNSIGNED NULL` | |
| `is_manual_verification` | `BOOLEAN DEFAULT false` | `true` para portales oficiales asistidos |
| `last_checked_at` | `TIMESTAMP NULL` | |
| `timestamps` | | `UNIQUE(entity_id, url_hash)` |

#### `entity_relationships`
| Columna | Tipo | Notas |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK` | |
| `source_entity_id` | `BIGINT UNSIGNED FK -> entities.id` | `CASCADE` |
| `target_entity_id` | `BIGINT UNSIGNED FK -> entities.id` | `CASCADE` |
| `raw_evidence_id` | `BIGINT UNSIGNED NULL FK -> raw_evidences.id` | |
| `relation_type` | `VARCHAR(80)` | `shareholder`, `legal_rep`, `supplier`, `owns_vehicle`, `owns_domain`, `subdomain_of`, `relative_declared`, `associated_account` |
| `confidence` | `DECIMAL(3,2) DEFAULT 0.70` | |
| `notes` | `VARCHAR(255) NULL` | |
| `timestamps` | | `INDEX(source_entity_id, relation_type)` |

---

### 2.5 Exportaciones y Auditoría

#### `exports`
| Columna | Tipo | Notas |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK` | |
| `workspace_id` | `BIGINT UNSIGNED FK -> workspaces.id` | |
| `investigation_id` | `BIGINT UNSIGNED FK -> investigations.id` | `CASCADE` |
| `user_id` | `BIGINT UNSIGNED FK -> users.id` | |
| `format` | `ENUM('pdf','json')` | |
| `schema_version` | `VARCHAR(20) DEFAULT '1.0'` | |
| `file_path` | `VARCHAR(500)` | Storage privado |
| `checksum_sha256` | `CHAR(64)` | Integridad del archivo |
| `file_size_bytes` | `BIGINT UNSIGNED` | |
| `timestamps` | | |

#### `audit_logs`
| Columna | Tipo | Notas |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED PK` | |
| `workspace_id` | `BIGINT UNSIGNED NULL FK -> workspaces.id` | |
| `user_id` | `BIGINT UNSIGNED NULL FK -> users.id` | |
| `action` | `VARCHAR(100)` | Ej. `provider.secret_revealed`, `investigation.created`, `export.pdf` |
| `auditable_type` | `VARCHAR(120) NULL` | Polimórfico |
| `auditable_id` | `BIGINT UNSIGNED NULL` | |
| `metadata` | `JSON NULL` | Datos no sensibles del evento |
| `ip_address` | `VARCHAR(45) NULL` | |
| `user_agent` | `VARCHAR(255) NULL` | |
| `created_at` | `TIMESTAMP` | Registro append-only |

---

### 2.6 Tablas de Datasets Abiertos Locales (opcional Fase 3)
Cuando importes CSVs oficiales de la **Superintendencia de Compañías (SCVS)** para búsquedas ilimitadas locales, se añade:
- `open_companies_catalog` (`ruc`, `expediente`, `name`, `province`, `city`, `activity_ciiu`, `status`, `constitution_date`, índice `FULLTEXT(name)`).
