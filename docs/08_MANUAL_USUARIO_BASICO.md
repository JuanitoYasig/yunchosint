# 08 — Manual de Usuario (Guía Completa)

Esta guía está pensada para **cualquier usuario o analista** que quiera utilizar **yunchosint** paso a paso: desde el primer inicio de sesión hasta la interpretación de resultados, exportación de informes y uso seguro de enlaces compartidos.

---

## 1. Acceso y seguridad de la cuenta

1. Abre la aplicación en tu navegador (en entorno local con Laravel Herd: `http://yunchosint.test`).
2. Inicia sesión en `/login` o crea una cuenta en `/register` (en despliegues privados el registro puede estar deshabilitado por el administrador).
   - **Cuenta local demo** *(solo en `local`/`testing`)*:
     - **Correo:** `admin@yunchosint.test`
     - **Contraseña:** `password` *(cámbiala si vas a exponer el servidor)*
3. Al ingresar por primera vez se crea automáticamente tu **Workspace** personal (aislado para tus investigaciones, exportaciones y proveedores BYOK).
4. **Configuración de seguridad recomendada (`/settings/security`):**
   - Activa la **Autenticación en Dos Factores (2FA)** con código TOTP.
   - Opcionalmente registra un **Passkey** (WebAuthn) para acceso sin contraseña.
   - Para abrir `/settings/security` el sistema solicita confirmar tu contraseña actual.

---

## 2. Navegación principal

| Sección | Ruta | ¿Para qué sirve? |
| --- | --- | --- |
| **Dashboard** | `/dashboard` | Resumen general, investigaciones recientes, salud rápida de APIs y medidor de consumo de IA/MCP (% diario). |
| **Investigaciones** | `/investigations` | Listado, búsqueda, filtros por tipo/estado y eliminación de casos. |
| **Nueva Investigación** | `/investigations/new` | Formulario guiado con ejemplos, selector de modo de búsqueda (control de créditos) y subida de imagen. |
| **Proveedores y APIs** | `/providers` | Catálogo editable de las 30 fuentes, APIs y enlaces parametrizados. |
| **Catálogo SCVS** | `/catalog` | Búsqueda local `FULLTEXT` e importación de CSVs empresariales de Ecuador. |
| **Auditoría** | `/audit` | Historial append-only de eventos sensibles (revelación de claves, exportaciones, enlaces compartidos). |

---

## 3. Cómo interpretar el Dashboard (`/dashboard`)

- **Tarjetas superiores:** total de investigaciones, investigaciones en ejecución, entidades únicas correlacionadas, evidencias crudas en caché y puntuación promedio del mejor candidato (`#1`).
- **Consumo de IA y Ahorro MCP:**
  - Muestra el **modelo Gemini activo**, el porcentaje diario de **peticiones** y **tokens consumidos** frente al límite configurado, y los **tokens ahorrados** gracias a la compactación de contexto MCP.
  - Si no tienes configurada una API Key de Gemini, la aplicación sigue funcionando con el planificador determinístico local.
- **Investigaciones recientes y estado de proveedores:** accesos directos en 1 clic a tus últimos casos y al estado de conexión (`OK`, `unauthorized`, `rate_limited`, `error`).

---

## 4. Cómo crear una Nueva Investigación (`/investigations/new`)

### Paso 1: Usa un ejemplo o describe tu búsqueda
Puedes escribir **cualquier pista en lenguaje natural**, por ejemplo:
- Persona: `"Juan, 22 años, vive en Santo Domingo, tiene una moto"`
- Teléfono: `"0978751238"` o `"+593 97 875 1238"`
- Empresa / RUC: `"Constructora Andina Quito"` o `"1790012345001"`
- Dominio / ciberseguridad: `"github.com"` o `"ejemplo.gob.ec"`
- Usuario: `"@mi_usuario"`

El botón de **ejemplos rápidos** rellena automáticamente los campos para probar la herramienta al instante.

### Paso 2: Elige el tipo de objetivo
- **Automático (`auto`):** detecta si es persona, empresa o dominio/usuario.
- **Persona (`person`):** activa correlación por nombre, edad, ubicación, teléfonos, placas, palabras clave y redes.
- **Empresa (`company`):** prioriza registros societarios (SCVS local / CKAN), contrataciones públicas (`SERCOP OCDS`) y noticias.
- **Dominio / Usuario (`domain_username`):** ejecuta `crt.sh` (SSL), `DNS & RDAP`, **Auditoría Web & IP/ASN (A–F)**, `Wayback Machine`, `URLScan.io` y `Username Probe` en 12 plataformas.

### Paso 3: Elige el Modo de Búsqueda (control de créditos)
| Modo | Fuentes utilizadas | Cuándo usarlo |
| --- | --- | --- |
| **Rápida (0 créditos)** | Solo fuentes gratuitas e ilimitadas (Wikipedia, Wikimedia, Archive.org, GitHub, crt.sh, DNS/RDAP, Auditoría Web, HN, SCVS local, Username Probe, enlaces parametrizados). | Pruebas, auditorías de dominio o cuando no quieres gastar cuota. |
| **Estándar** | Todo lo de *Rápida* + **Serper.dev** (Google EC, Knowledge Graph, dork social) + **Exa Neural**. | Uso diario equilibrado. |
| **Profunda (Todas)** | Todo lo de *Estándar* + **Firecrawl v2** + **Tavily AI** + búsqueda ampliada de imágenes. | Casos prioritarios que requieren máxima cobertura web. |

### Paso 4: Selecciona la finalidad (LOPDP)
Indica el propósito legítimo de la consulta (demostración/portafolio, debida diligencia comercial, auditoría de seguridad autorizada, investigación académica o auto-auditoría). Queda registrado en `audit_logs` y en el informe exportado.

### Paso 5: Adjunta una imagen *(opcional)*
- Formatos aceptados: imagen válida hasta **4 MB**.
- **Antes de llamar a Gemini**, PHP extrae localmente los metadatos **EXIF** (`exif_read_data()`): cámara/modelo, fecha de captura y **coordenadas GPS** si existen, pintándolas directamente en un mapa **OpenStreetMap**.
- Si Gemini está activo, analiza el contenido visible (por ejemplo, texto en letreros, fachadas o placas) para enriquecer las búsquedas.

### Paso 6: Ejecutar
Haz clic en **Iniciar investigación**. Durante la ejecución verás un **indicador circular y skeleton de carga** hasta que los conectores terminen y se calcule el ranking.

---

## 5. Cómo interpretar el Informe de Investigación (`/investigations/{id}`)

### A. Resumen claro (IA / MCP) y contexto estadístico
- Al inicio verás un resumen ejecutivo en lenguaje simple (sin tecnicismos innecesarios).
- Si hay ubicaciones detectadas y existen datos cargados vía CLI (`yunchosint:import-stats`), se muestra una tarjeta de **contexto estadístico cantonal** (MDI, INEC, MSP).

### B. Tarjetas de candidatos y KPI `0–100%`
Cada resultado tiene una puntuación explicable:
- **75% – 98% (verde):** alta afinidad (múltiples coincidencias o identificador exacto).
- **50% – 74% (cian):** coincidencia media-alta.
- **30% – 49% (ámbar):** coincidencia parcial.
- **< 30% (gris):** coincidencia referencial / baja.

El KPI **no es una "caja negra" ni garantiza certeza absoluta (nunca 100%)**: suma y resta puntos visibles según:
- Identificador exacto (cédula, RUC, placa, dominio, usuario, email).
- Coincidencia exacta o parcial de nombre.
- Ubicación coincidente o distinta.
- Edad exacta, cercana o incompatible.
- Palabras clave contextuales (ej. *moto*, profesión, empresa).
- Corroboración entre fuentes independientes.
- Reputación del dominio en Ecuador (prioriza `.gob.ec`, `.edu.ec`, prensa nacional; penaliza ruido).

### C. Clasificación en 1 clic (botones de color)
En cada tarjeta puedes marcar el estado con un solo clic:
- **Confirmado (verde):** candidato validado; sube al principio.
- **Revisar (ámbar):** requiere verificación adicional.
- **Pendiente (neutro):** estado inicial.
- **Descartado (rojo):** baja al final de la lista y **se excluye automáticamente de PDF, JSON, STIX 2.1, CSV y enlaces compartidos**.

### D. Modal de detalle profundo
Haz clic sobre un candidato para abrir su ficha completa:
- Factores detallados del puntaje KPI.
- Atributos extraídos con su fuente de evidencia.
- **Identificadores** enmascarados por defecto (botón **Ver / Ocultar** auditado).
- **Notas del analista** editables y guardadas en BD.
- Botón **Firecrawl `/v2/scrape`** bajo demanda para extraer texto limpio, correos y teléfonos de una URL pública (con caché de 48h y rate limit).
- Botón **🎯 Investigar esto → (Pivoteo 1 clic estilo Maltego)** para abrir una investigación hija ligada automáticamente a cualquier pista (correo, teléfono, dominio, usuario o empresa).

### E. Pestañas del informe

1. **Candidatos:** lista ordenada con botones de estado, etiquetas **anti-homónimos IA** (`Alta afinidad` / `Posible homónimo` / `Ruido`), **Fusión de duplicados (Entity Resolution 2.0)**, **Pistas manuales** (al agregar o quitar una pista el KPI se recalcula en vivo) y **Comparador lado a lado** (selecciona 2 o 3 candidatos).
2. **Grafo de Relaciones (SVG):** visualización interactiva sin CDNs externos que conecta el caso, los candidatos, sus fuentes y relaciones extraídas automáticamente en español (`studied_at`, `works_at`, `leadership`, `shareholder`, `relative_declared`). Incluye botón para extraer relaciones adicionales bajo demanda.
3. **Línea de Tiempo:** ordena cronológicamente fechas de publicación, constitución, registros RDAP y capturas de Wayback Machine.
4. **Enlaces verificables:** filtra por categoría (`Perfil Social`, `Documento / PDF`, `Video`, `Imagen`, `Noticia / Prensa`, `Registro Oficial`, `Verificación Manual Oficial`, `Repositorio`, `Activo de Dominio`), alterna entre vista **plana** o **agrupada por dominio**, y ejecuta el **Verificador de URLs vivas** (si una página da `404`, aparece un enlace directo para **Rescatar en Wayback Machine**).
5. **Galería de imágenes:** muestra fotos encontradas (y la imagen adjunta con mapa OSM si trae GPS). Cada foto incluye botones de **búsqueda inversa en 1 clic**: **Google Lens**, **Yandex Imágenes** y **TinEye**.
6. **Consultas / Auditoría técnica:** muestra qué conectores se ejecutaron, código HTTP, latencia y cantidad de resultados.
7. **Exportaciones:** historial de archivos generados con checksum **SHA-256**, tamaño y botón de descarga directa.

---

## 6. Exportaciones y Enlace Temporal Compartido (24h)

- **PDF Ejecutivo:** comienza con un resumen entendible para cualquier persona y cierra con el anexo técnico; formato A4 con márgenes limpios.
- **JSON (`schema 1.1`):** estructura `executive_overview` + `technical_annex`, sin claves ni API Keys.
- **STIX 2.1 (`OASIS`):** bundle estándar de Threat Intelligence compatible con OpenCTI, MISP y herramientas SOC.
- **CSV (UTF-8 BOM):** compatible con Microsoft Excel con tildes correctas y **protección contra inyección de fórmulas**.
- **Enlace temporal firmado (24h):** pulsa **Compartir 24h** para generar una URL de solo lectura con firma criptográfica (`/share/investigations/{id}`):
  - No requiere inicio de sesión mientras no expire.
  - Excluye candidatos **Descartados** y nunca expone claves ni identificadores sin enmascarar.
  - Cualquier intento de acceso sin firma válida o expirado devuelve `403`.
  - Tanto la creación como cada visualización quedan registradas en `/audit`.

---

## 7. Límites importantes y uso responsable

- **No se realizan búsquedas ilegales ni invasivas:** `yunchosint` no evade CAPTCHAs, no hace scraping detrás de inicio de sesión, no realiza reconocimiento facial masivo y no accede a cámaras privadas.
- **Enlaces de verificación manual oficial:** portales como **SRI**, **SENESCYT**, **ANT**, **SATJE** o **Truecaller** se entregan como enlaces parametrizados listos para abrir en 1 clic y verificar tú mismo de forma legítima.
- **Verifica siempre la fuente original:** los resultados provienen de fuentes abiertas y pueden contener homónimos o datos desactualizados.
