# yunchosint — Especificación de Requerimientos de Software (SRS)

> **Versión:** 1.0.0  
> **Fecha:** 2026-12-27  
> **Estado:** Aprobado para inicio de desarrollo  
> **Enfoque:** Plataforma OSINT modular con IA para investigación en fuentes abiertas (Ecuador + Ciberseguridad), orientada a portafolio profesional y preparada para escalar a SaaS multi-tenant (`workspace_id`).

---

## 1. Visión y Propósito

**yunchosint** es una aplicación web desarrollada en **Laravel 12 + Livewire + Alpine.js + Tailwind CSS + MySQL 8.4** que permite centralizar consultas de inteligencia de fuentes abiertas (*OSINT*) a partir de entradas libres o estructuradas, cruzar evidencia verificable obtenida en paralelo mediante colas (*Queues*), calcular un **porcentaje de coincidencia explicable (KPI)** para cada candidato y exportar informes en **PDF y JSON**.

### Objetivos clave
1. **Usabilidad:** Ingresar cualquier dato disponible (texto natural, nombre, cédula sintética/demo, RUC, dominio, usuario, placa demo o imagen) y obtener un informe unificado en un solo lugar.
2. **Verificabilidad:** Cada dato mostrado enlaza a su **evidencia cruda**, URL de origen, fecha/hora de captura, código HTTP y hash `SHA-256` del payload.
3. **Configurabilidad sin código:** Panel visual de **Proveedores y APIs** donde el administrador agrega, edita, activa/desactiva y prueba herramientas, URLs y API keys (almacenadas cifradas, con botón de ver/ocultar clave y logo del proveedor).
4. **Escalabilidad limpia:** Arquitectura modular con principios **DDD**, multi-tenancy ligero en base de datos única (`workspace_id`) y conectores desacoplados (`SourceConnectorInterface`).
5. **Ética, legalidad y valor de portafolio:** Uso exclusivo de fuentes abiertas legítimas, APIs autorizadas, enlaces profundos asistidos para portales con CAPTCHA y un **conector Sandbox sintético** (con validación real de cédula ecuatoriana módulo 10) para demostraciones seguras sin exponer PII real.

---

## 2. Alcance del MVP

### 2.1 Tipos de investigación soportados en el MVP
| Tipo de Caso | Ejemplos de Entrada | Fuentes Principales |
| :--- | :--- | :--- |
| **Persona** | Texto libre (`"Juan, 22 años, vive en Santo Domingo, tiene moto"`), nombre completo, username, cédula sintética (demo) | Gemini (plan de búsqueda), Sandbox EC (demo módulo 10), búsqueda web (`SearXNG` / `Tavily` / `Serper` / `Exa`), verificador de usernames, Gravatar, enlaces asistidos oficiales (SRI, SENESCYT, ANT, SATJE) |
| **Empresa / RUC** | Razón social, nombre comercial, RUC de 13 dígitos | SERCOP OCDS (contrataciones abiertas), SCVS (directorio/catastro CSV/API), búsqueda web, análisis de dominio asociado |
| **Dominio / Username (Ciberseguridad)** | `ejemplo.ec`, `usuario_dev`, correo público | `crt.sh` (Certificate Transparency), DNS (`A`, `AAAA`, `MX`, `TXT`, `SPF`, `DMARC`, `NS`), RDAP/WHOIS, Wayback Machine CDX, GitHub Public API, URLScan.io, Gravatar |

### 2.2 Fuera de alcance en el MVP (fases posteriores)
- Evasión de CAPTCHAs, suplantación de cabeceras o consumo de endpoints institucionales internos no autorizados.
- Reconocimiento facial masivo de ciudadanos privados.
- Scraping agresivo que viole términos de servicio o `robots.txt`.
- Facturación / pasarela de pagos SaaS (el esquema `workspace_id` queda listo, pero la UI de cobros se deja para Fase 4).
- Multi-base de datos por tenant (en MVP se usa base de datos única compartida con aislamiento por `workspace_id`).

---

## 3. Actores y Roles

| Rol | Permisos dentro del Workspace |
| :--- | :--- |
| **Owner** | Control total del workspace, gestión de miembros, configuración de proveedores/APIs, eliminación de casos, auditoría y exportaciones. |
| **Analyst** | Crear y ejecutar investigaciones, revisar/clasificar candidatos, añadir notas, marcar evidencias verificadas o descartadas y exportar PDF/JSON. |
| **Viewer** | Lectura de investigaciones asignadas y descarga de informes permitidos. Sin acceso a credenciales de APIs. |

---

## 4. Requerimientos Funcionales (RF)

### RF-01: Autenticación y Workspaces (`Tenancy`)
- Registro, inicio de sesión, verificación de correo, recuperación de contraseña y 2FA / passkeys mediante **Laravel Fortify** (incluido en el Livewire Starter Kit).
- Al registrarse un usuario, se crea automáticamente su workspace personal (`Owner`).
- Todas las entidades de negocio sensibles pertenecen a un `workspace_id` y se filtran mediante *Global Scopes* y *Policies*.

### RF-02: Panel de Gestión de Proveedores, APIs y Herramientas (`Connectors`)
- CRUD completo desde la interfaz sin modificar código:
  - Nombre visible, `slug` único, proveedor/marca y **logo/icono o imagen personalizada**.
  - Categoría (`ai`, `open_data_ec`, `web_search`, `cyber_osint`, `identity_sandbox`, `social_username`, `geo`, `official_portal`).
  - Tipo de conector (`api_rest`, `open_dataset`, `assisted_link`, `sandbox`, `internal`).
  - URL base / plantilla de endpoint (con placeholders como `{query}`, `{domain}`, `{ruc}`, `{username}`).
  - Tipo de autenticación (`none`, `api_key_header`, `bearer_token`, `query_param`, `basic_auth`).
  - Nombre del parámetro/cabecera de autenticación (p. ej. `X-API-Key`, `Authorization`).
  - **API Key / Secret cifrada en MySQL** con el cast `encrypted` de Laravel.
  - Botón interactivo **Mostrar / Ocultar secreto** (con Alpine.js/Livewire, sin exponerlo en logs ni respuestas de export).
  - Cabeceras adicionales en formato JSON, límite de peticiones (`rate_limit_rpm`), `timeout_seconds` y `cache_ttl_hours`.
  - Switch de **Activo / Inactivo** y orden de prioridad.
  - Botón **Probar conexión** (*Health Check*) que registra último estado, latencia en ms y mensaje de error.
- Seeder inicial con el catálogo completo de herramientas legítimas listas para usar o completar con clave.

### RF-03: Creación de Investigaciones Multiformato (`Investigations`)
- Formulario unificado que detecta o permite elegir el tipo (`person`, `company`, `domain_username`, `auto`).
- Campo obligatorio de **finalidad del caso** (trazabilidad / cumplimiento LOPDP: *due diligence*, investigación académica, auditoría propia, prueba de portafolio, etc.).
- Entrada libre de texto e identificadores opcionales (nombre, edad aproximada, ciudad/provincia, vehículo/palabra clave, cédula demo, RUC, dominio, username, correo).
- Soporte opcional de carga de imagen para análisis contextual con Gemini multimodal (texto visible, logos, entorno) con validación MIME y límite de tamaño.

### RF-04: Planificación con IA (Gemini)
- Cuando hay un proveedor de IA activo (por defecto **Gemini Flash-Lite** configurable en el panel/env), se envía **1 llamada inicial** con *Structured Outputs* (JSON Schema estricto) para transformar el texto libre en:
  - Entidades detectadas y atributos estructurados.
  - Variaciones de nombre / aliases.
  - Lista de consultas y *dorks* sugeridos para los conectores activos.
- Si no hay clave de IA configurada o se alcanza un `429`, el sistema degrada con elegancia a un **parser determinístico local** (regex de cédula, RUC, dominio, correo, ciudad, edad) para que el flujo nunca se rompa.

### RF-05: Ejecución Asíncrona en Paralelo (Colas)
- Cada investigación despacha un **`Bus::batch`** con un Job por conector aplicable.
- Control de *rate limit*, timeouts, reintentos con *backoff exponencial* y **caché en `raw_evidences`** según TTL.
- Progreso en tiempo real en la interfaz Livewire (`wire:poll`) mostrando conectores pendientes, completados, en caché o fallidos.

### RF-06: Correlación, Entidades y KPI de Coincidencia (`Scoring`)
- Deduplicación y normalización de hallazgos en entidades (`person`, `company`, `vehicle`, `domain`).
- Cálculo **determinístico y explicable** del `match_score` (0% a 100%) para cada candidato, almacenando el desglose JSON (`score_breakdown`) por criterio coincidente y penalización.
- **Segunda llamada opcional a Gemini** para redactar el resumen ejecutivo en lenguaje claro basado únicamente en evidencia verificada (citando IDs de evidencia y sin inventar porcentajes ni datos).
- Clasificación manual del analista (`pending`, `confirmed`, `dismissed`, `needs_review`).

### RF-07: Registro de Evidencias, Enlaces y Relaciones
- Listado filtrable de URLs ligadas a cada entidad categorizadas por tipo (`social_profile`, `document_pdf`, `video`, `image`, `news`, `official_record`, `domain_asset`, `code_repo`).
- Enlaces directos asistidos hacia portales oficiales con instrucciones de verificación manual.
- Relaciones entre entidades (persona ↔ empresa, empresa ↔ dominio, entidad ↔ vehículo demo).

### RF-08: Exportaciones Verificables (`Reporting`)
- **JSON estructurado** (`schema_version: "1.0"`) con metadatos del caso, candidatos, `score_breakdown`, evidencias, hashes y URLs. **Nunca incluye claves de API.**
- **PDF ejecutivo** (`barryvdh/laravel-dompdf`) con portada, resumen ejecutivo, tabla comparativa de candidatos con KPI %, desglose de coincidencias, lista de URLs verificables, sección de enlaces oficiales asistidos y sello de integridad `SHA-256`.
- Registro histórico de cada exportación en tabla `exports` y en `audit_logs`.

### RF-09: Auditoría (`Audit Log`)
- Registro inmutable de acciones sensibles: inicio de sesión, revelación de una API key, creación/modificación de proveedores, creación/eliminación de investigaciones, consultas ejecutadas y descargas de reportes.

---

## 5. Requerimientos No Funcionales (RNF)

| Código | Categoría | Requerimiento |
| :--- | :--- | :--- |
| **RNF-01** | Seguridad | Secretos de APIs e identificadores sensibles cifrados en reposo (`encrypted` cast de Laravel / AES-256-CBC). Validación estricta de entradas y protección contra SSRF en el panel de URLs personalizadas (bloquear IPs internas/metadata cloud salvo flag explícito local para `SearXNG`). |
| **RNF-02** | Rendimiento | Ninguna consulta HTTP externa se ejecuta en el hilo de respuesta web; todo corre en Laravel Queues con `Bus::batch`. Búsquedas repetidas se sirven desde caché en `raw_evidences` mientras no expiren. |
| **RNF-03** | Disponibilidad / Resiliencia | Si un conector falla o devuelve `429`/`503`/timeout, el resto del batch continúa y genera el informe con advertencia parcial de la fuente caída. |
| **RNF-04** | Mantenibilidad | Arquitectura modular por dominios (`app/Modules/*`), PHP 8.3/8.4 tipado estricto, DTOs/Actions, pruebas automatizadas con **Pest**. |
| **RNF-05** | Portabilidad Windows | Cero dependencia de binarios exclusivos de Linux. Compatible con **Laravel Herd (Free) + MySQL 8.4 + DBeaver** y driver de cola `database` por defecto. |
| **RNF-06** | Privacidad / LOPDP | Campo obligatorio de finalidad del caso, minimización de datos, hashes para indexación de identificadores, trazabilidad de fuentes y eliminación limpia (*soft delete* / purga definitiva). |
| **RNF-07** | Observabilidad | Estado detallado por `search_query` (duración en ms, código HTTP, mensaje de error, uso de caché) visible en la interfaz de cada caso y en `audit_logs`. |

---

## 6. Criterios de Éxito del Portafolio

- Un reclutador o evaluador puede clonar el proyecto, correr `migrate --seed`, abrir el panel de proveedores, ver todos los conectores pre-configurados y lanzar una investigación demo completa de punta a punta **sin necesidad de API keys de pago**.
- La interfaz muestra en vivo el avance paralelo de conectores, el ranking porcentual explicable (`89%`, `60%`, `46%`, `10%`), la trazabilidad verificable por fuente y exporta PDF + JSON limpios.
- El repositorio demuestra dominio de: **Laravel 12, Livewire, DDD modular, Colas, MySQL normalizado (3FN), Seguridad OWASP (SSRF, cifrado, RBAC, auditoría), OSINT real e integración de IA con Structured Outputs**.
