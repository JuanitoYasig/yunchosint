<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Entities\Models\Entity;
use App\Modules\OpenData\Models\RegionalStat;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Streaming CLI importer for large Ecuadorian public statistical CSV datasets
 * (e.g., MDI detenidos, INEC defunciones, MSP COVID cases).
 * Uses constant O(1) memory with fgetcsv() and aggregates counts per province/canton/year.
 */
class ImportRegionalStatsCommand extends Command
{
    protected $signature = 'yunchosint:import-stats
        {file : Ruta absoluta al archivo CSV (convierte .xlsx a .csv primero)}
        {--dataset=custom : Nombre lógico del dataset (ej. mdi_detenidos, inec_defunciones, msp_covid)}
        {--delimiter=auto : Delimitador (, o ; o auto)}
        {--limit=0 : Límite opcional de filas (0 = todas)}';

    protected $description = 'Importa CSVs estadísticos masivos de Ecuador (MDI, INEC, MSP) agregados por provincia/cantón/año en MySQL.';

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        $dataset = Str::slug((string) $this->option('dataset'), '_') ?: 'custom';
        $delimiterOpt = (string) $this->option('delimiter');
        $limit = max(0, (int) $this->option('limit'));

        if (! is_file($file) || ! is_readable($file)) {
            $this->error("No se puede leer el archivo: {$file}");

            return self::FAILURE;
        }

        if (str_ends_with(strtolower($file), '.xlsx') || str_ends_with(strtolower($file), '.xls')) {
            $this->error('Los archivos .xlsx/.xls deben convertirse primero a .csv (UTF-8) desde Excel o LibreOffice para importación en streaming de baja memoria.');

            return self::FAILURE;
        }

        $handle = fopen($file, 'r');
        if ($handle === false) {
            $this->error('Error al abrir el archivo.');

            return self::FAILURE;
        }

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                $this->error('El archivo está vacío.');

                return self::FAILURE;
            }

            $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine) ?? $firstLine;
            $delimiter = $delimiterOpt === 'auto'
                ? (substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',')
                : $delimiterOpt;

            $headers = str_getcsv($firstLine, $delimiter);
            $map = $this->mapHeaders($headers);

            if (! isset($map['province']) && ! isset($map['canton'])) {
                $this->error('No se detectó columna de provincia ni cantón. Encabezados leídos: '.implode(', ', array_slice($headers, 0, 12)));

                return self::FAILURE;
            }

            $this->info("Procesando {$file} (dataset: {$dataset}, delimitador: \"{$delimiter}\")...");

            $aggregates = [];
            $rowsRead = 0;
            $sourceFile = mb_substr(basename($file), 0, 175);

            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                if ($limit > 0 && $rowsRead >= $limit) {
                    break;
                }
                $rowsRead++;

                $province = isset($map['province']) ? $this->cleanLabel((string) ($row[$map['province']] ?? ''), 95) : 'ecuador';
                $canton = isset($map['canton']) ? $this->cleanLabel((string) ($row[$map['canton']] ?? ''), 115) : '';
                if ($province === '' && $canton === '') {
                    continue;
                }

                $year = $this->extractYear($row, $map);
                $label = isset($map['label']) ? $this->cleanLabel((string) ($row[$map['label']] ?? 'registros'), 150) : 'registros';
                if ($label === '') {
                    $label = 'registros';
                }

                // Increment count (supports pre-aggregated numeric column if present)
                $weight = 1;
                if (isset($map['count']) && is_numeric($row[$map['count']] ?? null)) {
                    $weight = max(1, (int) $row[$map['count']]);
                }

                $totalKey = "{$dataset}|{$year}|{$province}|{$canton}|total|registros";
                $aggregates[$totalKey] = ($aggregates[$totalKey] ?? 0) + $weight;

                if (isset($map['label']) && $label !== 'registros') {
                    $catKey = "{$dataset}|{$year}|{$province}|{$canton}|detalle|{$label}";
                    $aggregates[$catKey] = ($aggregates[$catKey] ?? 0) + $weight;
                }

                if ($rowsRead % 50000 === 0) {
                    $this->line("  · {$rowsRead} filas procesadas...");
                }
            }

            $now = now();
            $batch = [];
            $saved = 0;

            foreach ($aggregates as $key => $count) {
                [$ds, $yr, $prov, $cant, $cat, $lbl] = explode('|', $key, 6);
                $batch[] = [
                    'dataset' => $ds,
                    'year' => $yr !== '' ? (int) $yr : null,
                    'province' => $prov,
                    'canton' => $cant,
                    'category' => $cat,
                    'metric_label' => $lbl,
                    'metric_count' => $count,
                    'source_file' => $sourceFile,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($batch) >= 300) {
                    $this->flush($batch);
                    $saved += count($batch);
                    $batch = [];
                }
            }

            if (! empty($batch)) {
                $this->flush($batch);
                $saved += count($batch);
            }

            $this->info("Listo: {$rowsRead} filas leídas → {$saved} indicadores agregados guardados en regional_stats.");

            return self::SUCCESS;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  list<string|null>  $headers
     * @return array<string, int>
     */
    private function mapHeaders(array $headers): array
    {
        $aliases = [
            'province' => ['provincia', 'nombre_provincia', 'prov_res', 'prov_fall', 'province', 'dpa_despro'],
            'canton' => ['canton', 'nombre_canton', 'cant_res', 'cant_fall', 'city', 'dpa_descan'],
            'year' => ['anio', 'ano', 'year', 'anio_fall', 'fecha_detencion_aprehension', 'fecha_defuncion', 'fecha_corte', 'fecha'],
            'label' => ['presunta_infraccion', 'causa', 'causa_defuncion', 'subtipo_infraccion', 'tipo', 'categoria', 'detalle'],
            'count' => ['total', 'casos', 'cantidad', 'nuevos', 'acumulados', 'count'],
        ];

        $map = [];
        foreach ($headers as $idx => $header) {
            $norm = Str::of((string) $header)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString();
            foreach ($aliases as $target => $candidates) {
                if (! isset($map[$target]) && in_array($norm, $candidates, true)) {
                    $map[$target] = $idx;
                }
            }
        }

        return $map;
    }

    /**
     * @param  list<string|null>  $row
     * @param  array<string, int>  $map
     */
    private function extractYear(array $row, array $map): string
    {
        if (! isset($map['year'])) {
            return '';
        }
        $raw = trim((string) ($row[$map['year']] ?? ''));
        if (preg_match('/(19|20)\d{2}/', $raw, $m)) {
            return $m[0];
        }

        return '';
    }

    private function cleanLabel(string $value, int $max): string
    {
        return mb_substr(Entity::normalizeName($value), 0, $max);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function flush(array $rows): void
    {
        RegionalStat::upsert(
            $rows,
            ['dataset', 'year', 'province', 'canton', 'category', 'metric_label'],
            ['metric_count', 'source_file', 'updated_at']
        );
    }
}
