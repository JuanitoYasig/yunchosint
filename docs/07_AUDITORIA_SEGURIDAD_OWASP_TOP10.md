# 07 — Auditoría de Seguridad OWASP Top 10 (Pre-Publicación)

Fecha de auditoría y remediación: **2026-12-29**  
Alcance: código fuente (`app/`, `routes/`, `resources/`, `config/`, `database/`, `docker/`), dependencias (`composer.lock`, `package-lock.json`) e higiene previa para subir **yunchosint** a un repositorio nuevo.

> No se detectaron claves API reales hardcodeadas en el código fuente ni en `docs/`. `.gitignore` y `storage/app/private/.gitignore` excluyen correctamente `.env`, `vendor/`, `node_modules/` y exportaciones locales privadas.

---

## 1. Resumen de hallazgos y estado

| ID | Categoría OWASP | Severidad inicial | Hallazgo | Estado |
| --- | --- | --- | --- | --- |
| **F-01** | **A06** Componentes vulnerables | **Crítica** | `livewire/livewire v4.4.13` afectado por RCE en componentes paginados (`GHSA-cj62-77f8-5j8p`) | **Resuelto** (`v4.4.14`) |
| **F-02** | **A06** Componentes vulnerables | **Alta / Media** | Advisories en `egulias/email-validator` (`4.0.5`), `masterminds/html5` (`2.13.0`) y `league/commonmark` (`2.11.5`) | **Resuelto** (`4.0.7`, `2.15.1`, `2.12.1`) |
| **F-03** | **A01** Control de acceso roto | **Crítica** | Cualquier usuario registrado podía editar, desactivar o revelar API Keys de proveedores globales (`workspace_id IS NULL`) desde `ProviderManager` | **Resuelto** (`authorizeProviderMutation` / propietario de workspace principal) |
| **F-04** | **A10** SSRF | **Alta** | `UrlSafetyValidator` no resolvía DNS ni bloqueaba IPs numéricas/hex/octales, CGNAT ni IPv4-mapeadas en IPv6; varios clientes HTTP seguían redirecciones `301/302`; validación laxa de dominio en `DomainSecurityAuditAdapter` | **Resuelto** (resolución DNS, normalización IP, `withoutRedirecting()`, regex RFC de dominio) |
| **F-05** | **A05** Configuración incorrecta | **Media** | Sin cabeceras de seguridad HTTP propias en las respuestas de `yunchosint` | **Resuelto** (`SecurityHeaders` middleware global) |
| **F-06** | **A03** Inyección / XSS | **Media** | `PersistEvidenceAction` no validaba esquema `http/https` al persistir URLs externas; vistas Blade renderizaban `$link->url` directo | **Resuelto** (validación en escritura + `EntityLink::safeUrl()`) |
| **F-07** | **A03** Inyección CSV (CWE-1236) | **Media** | `ExportCsvAction` exportaba celdas de texto sin neutralizar prefijos de fórmula (`=`, `+`, `-`, `@`, `\t`, `\r`) | **Resuelto** (`sanitizeCsvCell()`) |
| **F-08** | **A04** Diseño inseguro | **Media** | Acciones costosas en Livewire (`launch`, `scrapeLinkWithFirecrawl`, `checkLinks`, `detectHomonyms`, `rerun`, `generateShareLink`) sin rate limiting | **Resuelto** (`RateLimiter::tooManyAttempts`) |
| **F-09** | **A07** Autenticación | **Alta** | `DatabaseSeeder` creaba `admin@yunchosint.test` con contraseña literal `'password'` en cualquier entorno; `PasswordValidationRules` no endurecía complejidad en producción | **Resuelto** (seed protegido por entorno + `Password::min(12)->mixedCase()->numbers()->symbols()->uncompromised()` en producción) |
| **F-10** | **A05** Docker / SearXNG | **Baja** | `docker/searxng/settings.yml` tenía `secret_key` estática sin advertencia | **Documentado** (advertencia explícita; puerto ya acotado a `127.0.0.1:8080`) |

---

## 2. Detalle técnico de las remediaciones aplicadas

### A06 — Actualización de dependencias (`composer.lock`)
Se actualizaron los paquetes afectados con `--with-all-dependencies`:
- `livewire/livewire`: `v4.4.13` → `v4.4.14` (corrige `GHSA-cj62-77f8-5j8p`)
- `egulias/email-validator`: `4.0.5` → `4.0.7` (corrige `GHSA-gqww-hx7q-rvqm`, `GHSA-8fc8-4g95-gg3h`)
- `masterminds/html5`: `2.13.0` → `2.15.1` (corrige `GHSA-c8mh-53w2-xfxq`, `GHSA-87m3-7x6p-7883`, `GHSA-qx53-78cf-2vg2`)
- `league/commonmark`: `2.11.5` → `2.12.1` (corrige `GHSA-5gh6-chcf-gvwv`)
- `voku/portable-ascii`: `2.1.1` → `2.1.2`
- `npm audit --omit=dev`: `0` vulnerabilidades.

### A01 — Aislamiento de proveedores globales
- **Archivo:** `app/Livewire/Providers/ProviderManager.php`
- Se agregaron `authorizeProviderMutation()` y `isPrimaryWorkspaceOwner()`.
- Solo el propietario del workspace principal puede editar, alternar, probar conexión, habilitar `allow_local_host` o revelar `api_key` / `api_secret` de proveedores globales (`workspace_id IS NULL`).
- Otros usuarios registrados siguen pudiendo consultar el catálogo y crear/administrar sus propios proveedores **BYOK** aislados por `workspace_id`.

### A10 — Endurecimiento anti-SSRF
- **Archivo:** `app/Modules/Providers/Services/UrlSafetyValidator.php`
  - Normalización de corchetes IPv6 y direcciones IPv4 numéricas/hex/octales (`2130706433`, `0x7f000001`).
  - Detección de direcciones IPv4 mapeadas en IPv6 (`::ffff:127.0.0.1`).
  - Bloqueo explícito de rangos privados, reservados, loopback (`127.0.0.0/8`, `::1`), `0.0.0.0/8`, link-local/metadata (`169.254.0.0/16`, `metadata.google.internal`) y CGNAT (`100.64.0.0/10`).
  - Resolución DNS (`gethostbynamel` + `dns_get_record(..., DNS_AAAA)`) rechazando dominios que resuelvan a IPs no públicas.
- **Clientes HTTP endurecidos con `->withoutRedirecting()`:**
  - `DomainSecurityAuditAdapter.php` (además regex RFC estricta para validar `$domain`).
  - `GenericRestAdapter.php`
  - `TestProviderConnectionAction.php`
  - `FirecrawlScrapeService.php`
  - `LinkCheckerService.php` (ya lo aplicaba).

### A03 — Esquemas URL seguros y CSV seguro
- `app/Modules/Investigations/Actions/PersistEvidenceAction.php`: solo persiste enlaces con esquema `http` o `https`.
- `app/Modules/Entities/Models/EntityLink.php`: se agregó `safeUrl()` (retorna `#` si el esquema no es `http`/`https`).
- `resources/views/livewire/investigations/investigation-show.blade.php` y `resources/views/reports/shared-investigation.blade.php`: todos los `href` externos usan `safeUrl()`.
- `app/Modules/Reporting/Actions/ExportCsvAction.php`: `sanitizeCsvCell()` antepone `'` a valores de texto que inicien por `=`, `+`, `-`, `@`, `\t` o `\r`.

### A04 — Rate limiting en acciones costosas
- `app/Livewire/Investigations/InvestigationCreate.php`: `launch()` limitado a `10/min` por usuario.
- `app/Livewire/Investigations/InvestigationShow.php`:
  - `scrapeLinkWithFirecrawl`: `10/min`
  - `checkLinks`: `5/min`
  - `detectHomonyms`: `10/min`
  - `generateShareLink`: `10/min`
  - `rerun`: `5/min`

### A05 — Cabeceras de seguridad HTTP
- **Archivo:** `app/Http/Middleware/SecurityHeaders.php` (registrado globalmente en `bootstrap/app.php`):
  - `X-Content-Type-Options: nosniff`
  - `X-Frame-Options: DENY`
  - `Referrer-Policy: strict-origin-when-cross-origin`
  - `Permissions-Policy: camera=(), microphone=(), geolocation=()`
  - `Strict-Transport-Security: max-age=31536000; includeSubDomains` (en HTTPS o producción)
- `docker/searxng/settings.yml`: se añadió advertencia para reemplazar `secret_key` antes de exponer fuera de `127.0.0.1:8080`.

### A07 — Credenciales y contraseñas
- `database/seeders/DatabaseSeeder.php`: el usuario demo con `'password'` solo se crea en `local`/`testing`. En otros entornos exige `YUNCHOSINT_ADMIN_PASSWORD` con mínimo 12 caracteres (si no está definido, omite la creación).
- `app/Concerns/PasswordValidationRules.php`: en producción aplica `Password::min(12)->mixedCase()->numbers()->symbols()->uncompromised()`.

---

## 3. Controles ya presentes y verificados (sin cambios necesarios)
- **A02 (Criptografía):** `api_key`, `api_secret` y `entity_identifiers.value_encrypted` cifrados con cast `'encrypted'` (AES-256 + HMAC vía `APP_KEY`), ocultos con `$hidden` y mostrados enmascarados.
- **A03 (SQLi):** Sin SQL crudo concatenado; `RegionalStat::scopeForLocations()` usa parámetros `?`.
- **A08 (Integridad):** Lockfiles presentes, serialización de sesión en `json`, checksums SHA-256 en exportaciones y `upsert` acotado en importaciones CSV.
- **A09 (Auditoría):** `AuditLogger` redacta automáticamente campos sensibles (`api_key`, `api_secret`, `password`, `token`, `secret`, `authorization`) y registra eventos críticos.
- **MFA y sesiones:** Fortify con 2FA confirmado, passkeys, verificación de email, `password.confirm` en `/settings/security`, cookies `http_only` y `same_site=lax`, y rate limiting de login/2FA/passkeys.

---

## 4. Recomendaciones antes de desplegar a producción
1. Configurar en `.env` de producción: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, `DB_USERNAME` dedicado (no `root`).
2. Si el sistema será de uso personal/privado, desactivar `Features::registration()` en `config/fortify.php`.
3. Generar una nueva clave aleatoria en `docker/searxng/settings.yml` si alguna vez se expone SearXNG fuera de `127.0.0.1`.
4. Respaldar `APP_KEY` fuera del repositorio (necesario para descifrar secretos guardados en MySQL).
5. Antes del primer commit en Git, ejecutar `git status` y confirmar que **no** estén en stage `.env` ni archivos dentro de `storage/app/private/`.

---

## 5. Pruebas de regresión agregadas
En `tests/Feature/YunchosintTest.php` se agregó el test `'owasp hardening: security headers, ssrf bypasses, global provider rbac, url scheme, and csv neutralization'`, que valida:
- presencia de las 4 cabeceras base de seguridad HTTP,
- bloqueo de `127.0.0.1`, `[::1]`, `[::ffff:127.0.0.1]`, `2130706433`, `0x7f000001`, `100.64.0.1`, `0.0.0.0`, `file://`, `javascript:`,
- bloqueo `403` cuando un usuario secundario intenta editar/desactivar proveedores globales,
- neutralización de `javascript:` en `EntityLink::safeUrl()`,
- neutralización de fórmulas (`=`, `+`, `@`) en `ExportCsvAction`.

---

## 6. Resultados finales de verificación

| Verificación | Resultado |
| --- | --- |
| `composer audit` | **0 avisos** (`No security vulnerability advisories found.`) |
| `npm audit --omit=dev` | **0 vulnerabilidades** |
| `phpstan analyse --memory-limit=1G` (Nivel 7) | **0 errores** (`passed`) |
| `pint --test` | **passed** |
| `php artisan test` (Pest) | **55/55 passed** (275 aserciones) · `YunchosintTest` re-ejecutado tras ajuste final: **17/17 passed** (179 aserciones) |
