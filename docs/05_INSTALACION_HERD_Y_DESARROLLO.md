# yunchosint — Guía de Instalación en Windows (Laravel Herd + MySQL 8.4 + DBeaver)

## 1. Requisitos del Entorno

- **Windows 10 / 11**
- **Laravel Herd (Free):** PHP 8.3/8.4, Composer, Node.js, Nginx y dominios `.test` con SSL automático.
- **MySQL Server 8.4** (ya instalado localmente).
- **DBeaver** (ya instalado localmente) para inspeccionar tablas e índices.
- *(Opcional)* **Docker Desktop** si deseas levantar **SearXNG** local para búsquedas web ilimitadas.

---

## 2. Verificar Herd y MySQL

1. Abre **Laravel Herd** y confirma que `php` y `composer` estén disponibles en una **nueva terminal** de PowerShell:
   ```powershell
   php -v
   composer --version
   node -v
   ```
2. En **DBeaver**, crea la base de datos en tu MySQL 8.4:
   ```sql
   CREATE DATABASE yunchosint CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

---

## 3. Instalar Laravel 12 + Livewire Starter Kit

Cuando Herd ya esté instalado, desde la carpeta `c:\Users\ADM\Documents\laravel`:

```powershell
# Si la carpeta ya tiene docs/, instalamos en temporal y movemos, o usamos laravel new:
composer create-project laravel/laravel yunchosint-tmp
# Luego se mueve el contenido a c:\Users\ADM\Documents\laravel\yunchosint sin sobrescribir docs/
```

O con el instalador oficial de Laravel + Livewire Starter Kit:
```powershell
laravel new yunchosint-tmp --livewire --pest --no-interaction
```

Luego dentro de `yunchosint`:
```powershell
composer require barryvdh/laravel-dompdf
npm install
npm run build
```

---

## 4. Configuración `.env`

```env
APP_NAME=yunchosint
APP_URL=http://yunchosint.test

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=yunchosint
DB_USERNAME=root
DB_PASSWORD=tu_password

QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database

# Modelo Gemini por defecto (también editable desde el panel de proveedores)
GEMINI_MODEL=gemini-2.5-flash-lite
```

---

## 5. Migraciones, Seeders y Colas

```powershell
php artisan key:generate
php artisan storage:link
php artisan migrate --seed
```

Para ejecutar las **colas OSINT en segundo plano** en Windows:
```powershell
php artisan queue:work --tries=3 --timeout=60
```

En Herd, vincula la carpeta (`herd link yunchosint`) o agrégala en la lista de *Sites* y abre:
- `http://yunchosint.test`

---

## 6. Hoja de Ruta de Desarrollo por Fases

| Fase | Entregable | Estado |
| :--- | :--- | :---: |
| **Fase 0** | Documentación SRS, arquitectura DDD, BD 3FN, catálogo de APIs y guía Herd | **Listo** |
| **Fase 1** | Instalación Laravel 12 + Livewire Starter Kit, migraciones `workspace_id`, Seeders, Auth y layout base | Siguiente (al finalizar instalación de Herd) |
| **Fase 2** | Dashboard de Proveedores y APIs (logos, ver/ocultar clave cifrada, anti-SSRF, test de conexión) | Pendiente |
| **Fase 3** | Motor de Investigaciones (`Bus::batch`, Gemini + fallback local, conectores reales + Sandbox EC, scoring 0–100%) | Pendiente |
| **Fase 4** | Vistas de informe completo (KPIs, URLs, relaciones, progreso `wire:poll`) + exportaciones PDF y JSON + Auditoría | Pendiente |
| **Fase 5** | Pruebas Pest, pulido de UI, `README.md` de portafolio y captura de demo | Pendiente |
