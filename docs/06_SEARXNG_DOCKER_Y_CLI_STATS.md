# yunchosint — SearXNG en Docker, Queue Worker e Importación CLI de CSVs

## 1. Levantar SearXNG local (metabúsquedas ilimitadas gratis)

Con **Docker Desktop** iniciado en Windows, ejecuta en la raíz del proyecto:

```powershell
docker compose up -d
```

- Esto levanta `yunchosint-searxng` en `http://127.0.0.1:8080` con `format: json` **ya habilitado** en `docker/searxng/settings.yml`.
- Luego ve a **`/providers`** → busca **SearXNG (Self-Hosted)** → actívalo y pulsa **Probar**.
- Para apagarlo:
  ```powershell
  docker compose down
  ```

## 2. Queue Worker para búsquedas en segundo plano

Si desmarcas *"Ejecutar inmediatamente"* al crear una investigación, levanta el worker en PowerShell:

```powershell
php artisan queue:work --tries=2 --timeout=60
```

## 3. Importar CSVs estadísticos grandes (MDI, INEC, MSP)

> Si tienes un archivo `.xlsx` (como `mdi_detenidosaprehendidos_pm_2019_2025_.xlsx`), guárdalo primero como **CSV (UTF-8)** desde Excel o LibreOffice.

Ejecuta por CLI (memoria constante `O(1)`, soporta millones de filas):

```powershell
# Ejemplo MDI
php artisan yunchosint:import-stats "C:\Users\ADM\Downloads\mdi_detenidos.csv" --dataset=mdi_detenidos

# Ejemplo INEC defunciones
php artisan yunchosint:import-stats "C:\Users\ADM\Downloads\inec_defuncionesgenerales_2020.csv" --dataset=inec_defunciones

# Ejemplo MSP COVID
php artisan yunchosint:import-stats "C:\Users\ADM\Downloads\MSP_cvd19_casos_20220403.csv" --dataset=msp_covid
```

Los totales agregados por provincia/cantón/año se guardan en **`regional_stats`** y aparecen automáticamente en la tarjeta **Contexto Estadístico Cantonal** dentro de cada investigación cuya ubicación coincida.
