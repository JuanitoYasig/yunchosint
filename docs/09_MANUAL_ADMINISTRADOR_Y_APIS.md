# 09 — Manual de Administrador, APIs y Operación

Esta guía cubre la configuración avanzada de **yunchosint**: gestión cifrada de APIs, control de proveedores globales vs. BYOK, catálogos locales SCVS/estadísticos, SearXNG en Docker, Queue Worker, auditoría y solución de problemas.

---

## 1. Panel de Proveedores y APIs (`/providers`)

El sistema incluye **30 herramientas precargadas** que puedes activar, desactivar, editar o ampliar sin modificar código PHP.

### Tipos de proveedores
| Categoría | Ejemplos | ¿Requiere API Key? |
| --- | --- | --- |
| **IA / Orquestación** | Google Gemini (`gemini-3.5-flash-lite`) | Sí (free tier generoso) |
| **Búsqueda Web Real** | `Serper.dev`, `Exa Neural`, `Firecrawl v2`, `Tavily AI` | Sí (planes gratuitos iniciales) |
| **Metabúsqueda Local** | `SearXNG` self-hosted (Docker) | No (ilimitado local) |
| **Ciberseguridad Pasiva** | `crt.sh`, `DNS & RDAP`, `Auditoría Web & IP/ASN`, `Wayback CDX`, `URLScan.io`, `Hacker News`, `Username Probe` | No |
| **Datos Abiertos EC** | `SERCOP OCDS`, `Datos Abiertos EC / SCVS` (local + CKAN), `Wikipedia ES`, `Wikimedia Commons`, `Archive.org`, `Nominatim OSM` | No |
| **Portales Asistidos** | `SRI`, `SENESCYT`, `ANT`, `SATJE`, `Truecaller EC`, `Yandex`, redes sociales (1 clic) | No |

### Regla de seguridad: Proveedores globales vs. BYOK
- **Proveedores globales (`workspace_id IS NULL`):** solo el **propietario del workspace principal** puede editarlos, activarlos/desactivarlos, probar su conexión, habilitar `allow_local_host` o revelar sus claves (`api_key` / `api_secret`).
- **Proveedores propios (BYOK):** cualquier usuario de otro workspace puede crear y gestionar sus propias APIs aisladas dentro de su `workspace_id`.

### Cómo configurar una API existente
1. Ve a **Proveedores y APIs** (`/providers`).
2. Busca el proveedor (por ejemplo: `Google Gemini AI`, `Serper`, `Exa`, `Firecrawl`, `Tavily`) y haz clic en **Editar**.
3. Pega tu clave en el campo **API Key** (se guarda cifrada en MySQL con `AES-256` usando `APP_KEY` y nunca se muestra en texto plano ni en exportaciones).
4. Activa el interruptor **Activo** y pulsa **Guardar**.
5. Haz clic en **Probar conexión** para verificar en vivo (`OK`, `unauthorized`, `rate_limited` o `error` con latencia en `ms`).
6. Para revisar una clave ya guardada, usa el botón **Mostrar / Ocultar** dentro de la modal; la acción queda registrada en `audit_logs` como `provider.secret_revealed`.

### Cómo agregar una API REST personalizada sin código
1. Pulsa **+ Agregar proveedor**.
2. Completa:
   - **Nombre y slug** único.
   - **Categoría** y tipo de conector `api_rest` (`adapter_key`: `generic_rest`).
   - **URL base** pública (`https://...`) y **plantilla de endpoint** (admite placeholders `{query}`, `{domain}`, `{username}`, `{ruc}`).
   - **Método HTTP** (`GET` o `POST`) y **Autenticación** (`none`, `api_key_header`, `bearer_token`, `query_param`).
   - **Cabeceras JSON** y **Configuración JSON** opcionales.
   - **Rate limit (RPM)**, **Timeout (s)** y **TTL de caché (h)**.
3. **Protección anti-SSRF integrada:** las URLs privadas, loopback (`127.0.0.1`, `::1`), `0.0.0.0`, CGNAT, metadata cloud (`169.254.169.254`) y dominios que resuelvan a IPs internas son bloqueados automáticamente. Activa **Permitir host local** *únicamente* para `SearXNG` local si eres administrador principal.

### Ajuste del límite diario de IA (%)
En la **Configuración JSON** de `gemini_ai` puedes definir tus topes personales para el widget del Dashboard:
```json
{
  "model": "gemini-3.5-flash-lite",
  "daily_request_limit": 500,
  "daily_token_limit": 250000
}
```

---

## 2. Catálogo Local SCVS (`/catalog`)

1. Descarga el CSV público de compañías de la Superintendencia de Compañías (SCVS) o usa cualquier CSV que contenga al menos columnas de **RUC** y **Nombre / Razón Social**.
2. Abre `/catalog`, sube el archivo CSV (máx. 25 MB), indica una etiqueta (ej. `SCVS Oficial 2026`) y pulsa **Importar**.
3. El sistema detecta automáticamente el delimitador (`,` o `;`), limpia el BOM UTF-8 e inserta por lotes con `upsert` usando índice `FULLTEXT` en MySQL.
4. A partir de ese momento, cada investigación empresarial consultará **primero** tu base local (respuesta instantánea y 0 APIs externas).

---

## 3. Importador CLI para CSVs estadísticos grandes (MDI, INEC, MSP)

Para archivos de cientos de miles o millones de filas, usa el comando CLI en streaming (consumo constante de memoria `O(1)`):

```powershell
# Detenidos / Aprehendidos (MDI)
php artisan yunchosint:import-stats "C:\ruta\mdi_detenidos.csv" --dataset=mdi_detenidos

# Defunciones generales (INEC)
php artisan yunchosint:import-stats "C:\ruta\inec_defuncionesgenerales_2020.csv" --dataset=inec_defunciones

# Casos MSP
php artisan yunchosint:import-stats "C:\ruta\MSP_cvd19_casos_20220403.csv" --dataset=msp_covid
```

Los datos agregados por **provincia / cantón / año / categoría** se almacenan en `regional_stats` y se muestran automáticamente como contexto estadístico en las investigaciones que coincidan con esa ubicación. Consulta más detalles en [06_SEARXNG_DOCKER_Y_CLI_STATS.md](06_SEARXNG_DOCKER_Y_CLI_STATS.md).

---

## 4. SearXNG local en Docker (metabúsqueda ilimitada)

1. Asegúrate de tener **Docker Desktop** iniciado.
2. En la raíz del proyecto ejecuta:
   ```powershell
   docker compose up -d
   ```
3. SearXNG se publica **únicamente en `127.0.0.1:8080`** con formato `json` habilitado.
4. En `/providers`, edita **`SearXNG Local`**, verifica que `allow_local_host` esté activo, actívalo y pulsa **Probar conexión**.
5. > **Advertencia de seguridad:** si alguna vez decides exponer SearXNG fuera de `127.0.0.1`, cambia `server.secret_key` en `docker/searxng/settings.yml` por una cadena aleatoria larga y habilita `limiter: true`.

---

## 5. Queue Worker en Windows (ejecución asíncrona)

Por defecto puedes ejecutar en modo síncrono desde el formulario. Para ejecutar búsquedas en paralelo con cola `database`:

```powershell
php artisan queue:work --tries=2 --timeout=60
```

Mantén esa consola abierta mientras usas la plataforma en modo asíncrono.

---

## 6. Auditoría, respaldos y seguridad (`/audit`)

### Eventos registrados automáticamente
- Creación y re-ejecución de investigaciones.
- Pruebas, creación, edición y alternancia de proveedores.
- **Revelación de secretos** (`provider.secret_revealed`, `candidate.identifiers_revealed`).
- Exportaciones generadas y descargadas (`pdf`, `json`, `stix`, `csv`).
- Creación y visualización de **enlaces temporales firmados (24h)**.
- Cambios de estado, notas, pistas manuales y fusiones de duplicados.

*Nota:* `AuditLogger` redacta automáticamente cualquier campo llamado `api_key`, `api_secret`, `password`, `token`, `secret` o `authorization` como `[REDACTED]`.

### Respaldo crítico de `APP_KEY`
Las claves de APIs y los identificadores en `entity_identifiers.value_encrypted` dependen de `APP_KEY` en tu `.env`. Guarda una copia segura **fuera del repositorio Git**; si se pierde `APP_KEY`, los valores cifrados no podrán descifrarse.

### Checklist de despliegue a producción
- `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true` y usuario MySQL dedicado (sin `root`).
- Definir `YUNCHOSINT_ADMIN_EMAIL` y `YUNCHOSINT_ADMIN_PASSWORD` (mín. 12 caracteres) si vas a correr `DatabaseSeeder`.
- Desactivar `Features::registration()` en `config/fortify.php` si el uso será privado.
- Revisar `git status` antes de cada commit para confirmar que `.env` y `storage/app/private/*` no se suban.
- Revisa el informe completo en [07_AUDITORIA_SEGURIDAD_OWASP_TOP10.md](07_AUDITORIA_SEGURIDAD_OWASP_TOP10.md).

---

## 7. Solución de problemas frecuentes (FAQ)

| Síntoma | Causa probable | Solución |
| --- | --- | --- |
| Gemini devuelve **HTTP 404** | Modelo retirado para claves nuevas | En `/providers` → `gemini_ai` → `Configuración JSON`, usa `"model": "gemini-3.5-flash-lite"`. |
| API devuelve **HTTP 429** | Límite de cuota gratuita alcanzado | Espera a que se renueve la cuota, cambia a modo **Rápida (0 créditos)** o usa SearXNG local. |
| PDF falla o no muestra estilos | Caché de vistas / `APP_URL` | Ejecuta `php artisan view:clear` y verifica `npm run build`. |
| `ViteManifestNotFoundException` | Falta compilar assets | Ejecuta `npm install && npm run build`. |
| `The payload is invalid` al probar APIs | `APP_KEY` cambió después de guardar claves | Restaura el `APP_KEY` original o vuelve a ingresar las claves en `/providers`. |
| Enlaces internos bloqueados por SSRF | Protección anti-SSRF activa | Solo se permiten hosts públicos HTTP/HTTPS (activa `allow_local_host` únicamente para SearXNG local). |
| No aparecen resultados de `SERCOP` | Portal oficial lento o intermitente | Normal en horas pico; el conector tiene timeout de `8s` para no frenar el resto de fuentes. |
