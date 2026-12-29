# yunchosint

Plataforma **OSINT modular y de ciberseguridad** construida con **Laravel 13**, **Livewire 4**, **Flux UI**, **Alpine.js**, **Tailwind CSS v4** y **MySQL 8.4**.

---

## Finalidad y objetivo

**Finalidad:** centralizar en una sola interfaz web moderna la recolección, correlación y verificación de **información pública y de fuentes abiertas (OSINT)** —con énfasis en Ecuador y ciberseguridad defensiva— reduciendo el trabajo manual y garantizando trazabilidad completa de cada evidencia.

**Objetivos principales:**
1. **Correlación explicable (`0–100%`):** permitir ingresar cualquier pista (nombre, edad, ciudad, teléfono, email, RUC, placa, dominio o usuario) y calcular un ranking determinístico transparente que explica *por qué* coincide cada candidato.
2. **Fuentes reales y verificables:** integrar APIs oficiales, buscadores reales con control de créditos y enlaces parametrizados en 1 clic a portales públicos (sin evasión de CAPTCHAs ni scraping autenticado).
3. **Asistencia IA responsable (MCP):** usar Google Gemini (`gemini-3.5-flash-lite`) con instrucciones anti-alucinación, escaneo multimodal de imágenes/placas y compactación de contexto estilo MCP para reducir el consumo de tokens.
4. **Ciberseguridad defensiva:** auditar pasivamente dominios (`SPF`/`DMARC`/`MX`, cabeceras HTTP, `robots.txt`, `security.txt`, IP/ASN con nota `A–F`), extraer metadatos EXIF/GPS nativos en PHP y exportar en formato estándar **OASIS STIX 2.1**.
5. **Arquitectura escalable y segura:** base modular **DDD** lista para escalar (`workspace_id`), claves cifradas `AES-256`, protección **anti-SSRF**, cabeceras de seguridad HTTP y cumplimiento de buenas prácticas **OWASP Top 10** y **LOPDP**.

> **Uso ético y legal:** *yunchosint* es una herramienta para portafolio técnico, ciberseguridad defensiva, *due diligence* y verificación de fuentes abiertas legítimas. No realiza reconocimiento facial masivo, evasión de CAPTCHAs, acceso a cámaras privadas ni scraping no autorizado detrás de inicio de sesión.

---

## Tecnologías utilizadas

| Capa | Tecnología / Paquete | Versión |
| --- | --- | --- |
| **Backend** | PHP (`^8.3`, probado en `8.5` vía Herd) + **Laravel Framework** | `^13.17` |
| **Frontend reactivo** | **Livewire** (`v4.4.14`), **Livewire Flux UI**, **Livewire Blaze**, **Alpine.js** | `^4.4` / `^2.13` / `^1.0` |
| **Estilos y build** | **Tailwind CSS** + **Vite+** (`@tailwindcss/vite`, `laravel-vite-plugin`) | `^4.0` / `^1.8` |
| **Base de datos y colas** | **MySQL 8.4** (índices `FULLTEXT`, 3FN) + Laravel Queues (`database` / `Bus::batch`) | `8.4` |
| **Autenticación y MFA** | **Laravel Fortify** (2FA TOTP, verificación de email, `password.confirm`) + **Passkeys** (WebAuthn) | `^1.45` / `^0.2` |
| **Reportes y Threat Intel** | **barryvdh/laravel-dompdf** (PDF A4), JSON `1.1`, **OASIS STIX 2.1**, CSV UTF-8 BOM | `^3.1` |
| **IA y búsqueda externa** | Google Gemini `3.5 Flash-Lite`, Serper.dev, Exa Neural, Firecrawl v2, Tavily AI, SearXNG (Docker) | APIs REST |
| **Ciberseguridad / Geo** | `exif_read_data()` nativo PHP, `crt.sh`, DNS/RDAP (`rdap.org/ip/`), Wayback CDX, URLScan.io, OpenStreetMap | Nativo / Open API |
| **Calidad y pruebas** | **Pest PHP** (`^5.5`), **Larastan / PHPStan** Nivel 7 (`^3.9`), **Laravel Pint** (`^1.27`), `composer audit` | Dev |

---

## Funcionalidades principales

- **Panel de Proveedores y APIs (`/providers`):** 30 herramientas precargadas editables sin tocar código, claves cifradas (`AES-256`) con revelado auditado, aislamiento entre proveedores globales y BYOK, protección anti-SSRF y pruebas de conexión en vivo.
- **Modos de búsqueda en `/investigations/new`:** `Rápida (0 créditos)` · `Estándar (Serper + Exa)` · `Profunda (Todas)`.
- **Motor de correlación e inteligencia:** *Entity Resolution 2.0* (Union-Find), ranking por reputación Ecuador, detección de homónimos con Gemini, pistas manuales con recálculo KPI en vivo, pivoteo en 1 clic estilo Maltego, comparador lado a lado (2–3 candidatos) y NER en español.
- **Visualización y verificación:** grafo radial **SVG interactivo** (sin CDNs), línea de tiempo cronológica, verificador de URLs vivas con rescate en **Wayback Machine**, agrupación por dominio, galería con **EXIF/GPS → OpenStreetMap** y búsqueda inversa en 1 clic (`Google Lens`, `Yandex`, `TinEye`).
- **Gestión de estados y exportaciones:** botones de 1 clic (`Confirmado`, `Revisar`, `Pendiente`, `Descartado`) que excluyen automáticamente descartados de **PDF**, **JSON `1.1`**, **STIX `2.1`**, **CSV** y **enlace temporal firmado (24h)**.
- **Catálogos locales:** importador web CSV **SCVS** (`/catalog`) e importador CLI en streaming para archivos masivos (**MDI**, **INEC**, **MSP**).
- **Seguridad OWASP Top 10:** cabeceras HTTP (`nosniff`, `DENY`, `Referrer-Policy`, `Permissions-Policy`, `HSTS`), anti-SSRF con DNS + `withoutRedirecting()`, validación de esquema `http/https`, neutralización CSV, rate limiting y auditoría con redacción de secretos.

---

## Arquitectura Modular (DDD)

```text
app/Modules/
├── Tenancy/          # Workspaces (workspace_id + aislamiento de datos)
├── Providers/        # Catálogo editable, cifrado AES-256, anti-SSRF, health checks
├── AI/               # Gemini 3.5 Flash-Lite, McpContextCompactor, AiUsageLog
├── Connectors/       # 30 conectores HTTP/internos + FirecrawlScrape + LinkChecker
├── Entities/         # Modelo 3FN: entities, identifiers (cifrados+hash), attributes, links, relationships
├── Investigations/   # Casos, Bus::batch, caché raw_evidences (SHA-256), EXIF/GPS, TimelineBuilder
├── Scoring/          # CandidateScoringService, DomainReputationScorer EC, EntityResolution 2.0, RelationExtractor, SnippetIntelExtractor
├── OpenData/         # Catálogo local SCVS (FULLTEXT) + regional_stats (MDI/INEC/MSP)
├── Reporting/        # Exportaciones PDF, JSON 1.1, OASIS STIX 2.1 y CSV (excluyen descartados)
└── Audit/            # Registro append-only con redacción automática de secretos
```

---

## Instalación paso a paso (Windows + Laravel Herd + MySQL 8.4)

### Requisitos previos
- **Windows 10/11** con **[Laravel Herd](https://herd.laravel.com/)** (PHP 8.3+, Composer y extensión `exif` habilitada).
- **MySQL 8.4** (puedes gestionarlo con DBeaver).
- **Node.js 20+** y **npm**.
- *(Opcional)* **Docker Desktop** para levantar **SearXNG** local.

### 1. Clonar y enlazar en Laravel Herd
```powershell
git clone <URL_DEL_REPOSITORIO> yunchosint
cd yunchosint
```
Abre **Laravel Herd** → **Link Existing App** → selecciona la carpeta `yunchosint` (quedará accesible en `http://yunchosint.test`).

### 2. Crear la base de datos en MySQL
```sql
CREATE DATABASE yunchosint CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 3. Instalar dependencias, configurar `.env` y migrar
```powershell
composer install
copy .env.example .env
php artisan key:generate
```
Edita `.env` con tus datos locales de MySQL:
```env
APP_NAME=yunchosint
APP_URL=http://yunchosint.test
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=yunchosint
DB_USERNAME=tu_usuario
DB_PASSWORD=tu_clave
```
Luego compila assets y carga la base de datos:
```powershell
npm install
npm run build
php artisan migrate --seed
```

### 4. Iniciar sesión
Abre `http://yunchosint.test` e ingresa con la cuenta demo *(solo se crea en `local`/`testing`)*:
- **Email:** `admin@yunchosint.test`
- **Password:** `password`

> Para producción, define `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, `YUNCHOSINT_ADMIN_EMAIL` y `YUNCHOSINT_ADMIN_PASSWORD` (mínimo 12 caracteres).

### 5. Opcionales recomendados
- **SearXNG local (metabúsqueda gratuita e ilimitada):**
  ```powershell
  docker compose up -d
  ```
- **Queue Worker (ejecución asíncrona en paralelo):**
  ```powershell
  php artisan queue:work --tries=2 --timeout=60
  ```
- **Importar datasets estadísticos masivos (MDI, INEC, MSP):**
  ```powershell
  php artisan yunchosint:import-stats "C:\ruta\archivo.csv" --dataset=mdi_detenidos
  ```

---

## Cómo se utiliza (resumen rápido)

1. **Configura tus APIs (opcional):** ve a **Proveedores y APIs** (`/providers`), ingresa tu clave de **Google Gemini** (y si deseas `Serper`, `Exa`, `Firecrawl`, `Tavily` o activa `SearXNG Local`), guarda y pulsa **Probar conexión**.
2. **Lanza una búsqueda:** ve a **Nueva Investigación** (`/investigations/new`), escribe una descripción (ej. `"Juan, 22 años, Santo Domingo, moto"`, un teléfono, RUC o dominio), elige el modo (`Rápida`, `Estándar` o `Profunda`), adjunta una imagen opcional y ejecuta.
3. **Analiza y valida:** revisa el resumen ejecutivo, el KPI explicable (`0–100%`), marca candidatos como `Confirmado` / `Revisar` / `Descartado`, agrega pistas manuales, compara candidatos o explora el **Grafo SVG**, la **Línea de Tiempo**, **Enlaces** y **Galería**.
4. **Exporta o comparte:** descarga **PDF**, **JSON `1.1`**, **STIX `2.1`**, **CSV** o genera un **enlace temporal firmado de solo lectura (24h)**.

Para instrucciones detalladas de cada pantalla y caso de uso, revisa los manuales completos abajo.

---

## Documentación y manuales

### Manuales de usuario y operación
- **[Manual de Usuario Completo](docs/08_MANUAL_USUARIO_BASICO.md)** — acceso, Dashboard, búsquedas, lectura de KPI, grafo, enlaces, imágenes, exportaciones y enlaces compartidos (24h).
- **[Manual de Administrador, APIs y Operación](docs/09_MANUAL_ADMINISTRADOR_Y_APIS.md)** — gestión de APIs/BYOK, catálogo SCVS, importador CLI, SearXNG en Docker, Queue Worker, auditoría y FAQ.

### Documentación técnica y de seguridad
- **[SRS y Requerimientos](docs/01_SRS_REQUERIMIENTOS.md)** — alcance, requerimientos funcionales/no funcionales y principios LOPDP.
- **[Arquitectura Modular DDD](docs/02_ARQUITECTURA_MODULAR_DDD.md)** — módulos, capas, flujo de colas y diseño extensible.
- **[Base de Datos MySQL (3FN)](docs/03_BASE_DE_DATOS_MYSQL.md)** — esquema relacional, índices `FULLTEXT` y cifrado.
- **[Catálogo de Proveedores y APIs](docs/04_CATALOGO_PROVEEDORES_Y_APIS.md)** — detalle de conectores gratuitos, APIs con clave y enlaces parametrizados.
- **[Instalación con Herd y Desarrollo](docs/05_INSTALACION_HERD_Y_DESARROLLO.md)** — configuración paso a paso en Windows.
- **[SearXNG en Docker y CLI de Estadísticas](docs/06_SEARXNG_DOCKER_Y_CLI_STATS.md)** — metabúsqueda local y carga masiva de CSVs.
- **[Auditoría de Seguridad OWASP Top 10](docs/07_AUDITORIA_SEGURIDAD_OWASP_TOP10.md)** — hallazgos detectados, remediaciones aplicadas, checklist de producción y resultados de verificación.

---

## Calidad, pruebas y seguridad

```powershell
composer audit              # Auditoría de vulnerabilidades en dependencias PHP (0 avisos)
npm audit --omit=dev        # Auditoría de dependencias JS de producción (0 avisos)
composer run lint:check     # Estilo de código (Laravel Pint)
composer run types:check    # Análisis estático (Larastan / PHPStan Nivel 7 — 0 errores)
php artisan test            # Suite Pest (55/55 pruebas en verde)
```

---

## Licencia

Proyecto bajo licencia **MIT** con fines educativos, de portafolio y ciberseguridad defensiva.
