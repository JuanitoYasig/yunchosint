# yunchosint — Catálogo Inicial de Proveedores, APIs y Herramientas

Todos estos conectores se cargan inicialmente mediante el `ApiProviderSeeder` y pueden editarse, activarse, desactivarse, agregarse o probarse desde el **Dashboard de Proveedores** sin tocar código.

---

## 1. Inteligencia Artificial

| Proveedor | `slug` | Auth | Free Tier / Notas | Uso en yunchosint |
| :--- | :--- | :--- | :--- | :--- |
| **Google Gemini API** | `gemini_ai` | `query_param` / header `x-goog-api-key` | Familia **Flash-Lite** (~500 RPD, ~15 RPM por proyecto en AI Studio) | Parseo de texto libre a JSON estructurado + resumen ejecutivo con citas + análisis contextual de imágenes |

---

## 2. Datos Abiertos Oficiales de Ecuador (Gratis)

| Proveedor | `slug` | URL Base | Notas |
| :--- | :--- | :--- | :--- |
| **SERCOP — Contrataciones Abiertas (OCDS)** | `sercop_ocds` | `https://datosabiertos.compraspublicas.gob.ec` | API pública OCDS sin costo: procesos, proveedores, contratos y adjudicaciones |
| **Superintendencia de Compañías (SCVS)** | `scvs_companies` | `https://datosabiertos.gob.ec` | Catastro/directorio oficial en CSV + API abierta de compañías, estados y expedientes |
| **Catálogo Nacional de Datos Abiertos EC** | `datos_abiertos_ec` | `https://datosabiertos.gob.ec` | API CKAN pública para descubrir datasets oficiales de Ecuador |
| **OpenStreetMap / Nominatim** | `nominatim_geo` | `https://nominatim.openstreetmap.org` | Geocodificación gratuita (usar `User-Agent` identificativo y 1 req/seg) para ubicar ciudades/cantones |

---

## 3. OSINT de Ciberseguridad (Gratis y Sin Tarjeta)

| Proveedor | `slug` | URL Base | Datos Obtenidos |
| :--- | :--- | :--- | :--- |
| **`crt.sh` (Certificate Transparency)** | `crt_sh` | `https://crt.sh` | Subdominios públicos y certificados SSL históricos |
| **DNS / RDAP** | `dns_rdap` | `https://rdap.org` | Registros `A`, `AAAA`, `MX`, `TXT`, `SPF`, `DMARC`, `NS`, registrar y fechas de dominio |
| **Wayback Machine (CDX API)** | `wayback_cdx` | `https://web.archive.org` | Capturas y URLs históricas archivadas |
| **GitHub Public API** | `github_public` | `https://api.github.com` | Perfil público, repositorios, bio, empresa, ubicación y enlaces (60 req/h sin token; 5.000/h con token gratis) |
| **Gravatar** | `gravatar_public` | `https://gravatar.com` | Perfil/avatar público asociado al hash SHA-256 de un email |
| **URLScan.io** | `urlscan_io` | `https://urlscan.io` | Capa gratuita con API Key para escaneo público y reputación de dominios |
| **Verificador HTTP de Usernames** | `username_probe` | Interno (reglas configurables) | Comprueba existencia pública de usernames en plataformas seleccionadas con rate limit |

---

## 4. Búsqueda Web, Redes, Documentos y Videos

| Proveedor | `slug` | Requiere Key | Free Tier / Notas |
| :--- | :--- | :---: | :--- |
| **SearXNG (Self-hosted Docker)** | `searxng_local` | No | **Ilimitado y 100% gratis** en `http://localhost:8080` (`allow_local_host = true`) |
| **Tavily AI Search** | `tavily_search` | Sí | ~1.000 créditos/mes gratis sin tarjeta, ideal para LLMs |
| **Serper.dev (Google SERP JSON)** | `serper_search` | Sí | 2.500 consultas gratis iniciales, ideal para *dorks* (`site:`, `filetype:pdf`) |
| **Exa Neural Search** | `exa_search` | Sí | Crédito mensual gratis para búsqueda semántica |
| **Firecrawl** | `firecrawl_search` | Sí | ~1.000 créditos/mes (búsqueda + conversión a Markdown) |

---

## 5. Sandbox Sintético (Demos de Portafolio)

| Proveedor | `slug` | Tipo | Uso |
| :--- | :--- | :--- | :--- |
| **Sandbox Ecuador (Datos Sintéticos)** | `sandbox_ecuador` | `sandbox` | Genera/consulta personas, cédulas válidas módulo 10, vehículos y empresas **ficticias** para demostrar el flujo completo y el KPI de probabilidad (`89%`, `60%`, `46%`, `10%`) sin usar datos personales reales |

---

## 6. Portales Oficiales Asistidos (Verificación Manual en 1 Clic)

Para fuentes oficiales sin API pública abierta o protegidas por CAPTCHA, el sistema **no intenta evadir controles**, sino que añade enlaces directos verificados dentro del informe:

| Portal | `slug` | URL Oficial |
| :--- | :--- | :--- |
| **SRI en Línea (Consulta RUC)** | `portal_sri` | `https://srienlinea.sri.gob.ec` |
| **SENESCYT (Consulta de Títulos SNIESE)** | `portal_senescyt` | `https://www.senescyt.gob.ec/consulta-titulos-web/` |
| **ANT (Citaciones y Vehículos)** | `portal_ant` | `https://consultaweb.ant.gob.ec` |
| **Función Judicial (SATJE)** | `portal_satje` | `https://procesosjudiciales.funcionjudicial.gob.ec` |

---

## 7. Proveedores Autorizados de Identidad (Opcionales — Enchufables)

Si en el futuro adquieres acceso comercial autorizado a APIs de RUC/cédula/placas en Ecuador (por ejemplo proveedores con capa de prueba como *EcuadorAPI*, *Invoka*, *DatEcu*, *Tribufy*, *Who Ecuador* o *WebServices.ec*), basta con registrarlos desde el **Dashboard de Proveedores** usando `generic_rest` y pegar tu propia API Key. No se requiere modificar código.
