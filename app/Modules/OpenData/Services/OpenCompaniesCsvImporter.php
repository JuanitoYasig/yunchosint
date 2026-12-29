<?php

declare(strict_types=1);

namespace App\Modules\OpenData\Services;

use App\Modules\Entities\Models\Entity;
use App\Modules\OpenData\Models\OpenCompany;
use Illuminate\Support\Str;

/**
 * Imports official SCVS/open-data CSV catalogs into MySQL with flexible header mapping.
 */
class OpenCompaniesCsvImporter
{
    /**
     * @return array{imported: int, skipped: int, delimiter: string}
     */
    public function importFromPath(string $absolutePath, string $sourceDataset = 'SCVS CSV', int $maxRows = 25000): array
    {
        $handle = fopen($absolutePath, 'r');
        if ($handle === false) {
            return ['imported' => 0, 'skipped' => 0, 'delimiter' => ','];
        }

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                return ['imported' => 0, 'skipped' => 0, 'delimiter' => ','];
            }

            // Strip UTF-8 BOM if present
            $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine) ?? $firstLine;
            $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

            $rawHeaders = str_getcsv($firstLine, $delimiter);
            $headerMap = $this->mapHeaders($rawHeaders);

            if (! isset($headerMap['ruc']) || ! isset($headerMap['legal_name'])) {
                return ['imported' => 0, 'skipped' => 0, 'delimiter' => $delimiter];
            }

            $batch = [];
            $imported = 0;
            $skipped = 0;
            $processed = 0;
            $now = now();

            while (($row = fgetcsv($handle, 0, $delimiter)) !== false && $processed < $maxRows) {
                $processed++;
                $ruc = preg_replace('/\D/', '', (string) ($row[$headerMap['ruc']] ?? '')) ?? '';
                $legalName = trim((string) ($row[$headerMap['legal_name']] ?? ''));

                if ($ruc === '' || strlen($ruc) < 10 || $legalName === '') {
                    $skipped++;

                    continue;
                }

                $batch[] = [
                    'ruc' => mb_substr($ruc, 0, 20),
                    'expediente' => $this->valueFromRow($row, $headerMap, 'expediente', 40),
                    'legal_name' => mb_substr($legalName, 0, 250),
                    'normalized_name' => mb_substr(Entity::normalizeName($legalName), 0, 250),
                    'company_type' => $this->valueFromRow($row, $headerMap, 'company_type', 100),
                    'status' => $this->valueFromRow($row, $headerMap, 'status', 80),
                    'province' => $this->valueFromRow($row, $headerMap, 'province', 100),
                    'city' => $this->valueFromRow($row, $headerMap, 'city', 100),
                    'activity_ciiu' => $this->valueFromRow($row, $headerMap, 'activity_ciiu', 250),
                    'constitution_date' => $this->valueFromRow($row, $headerMap, 'constitution_date', 30),
                    'source_dataset' => mb_substr($sourceDataset, 0, 120),
                    'is_synthetic' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($batch) >= 400) {
                    $this->flushBatch($batch);
                    $imported += count($batch);
                    $batch = [];
                }
            }

            if (! empty($batch)) {
                $this->flushBatch($batch);
                $imported += count($batch);
            }

            return ['imported' => $imported, 'skipped' => $skipped, 'delimiter' => $delimiter];
        } finally {
            fclose($handle);
        }
    }

    /**
     * Loads a small synthetic sample dataset for instant local/portfolio testing.
     */
    public function seedSampleCompanies(): int
    {
        $samples = [
            ['1790012345001', '154820', 'Constructora Andina Demo S.A.', 'SOCIEDAD ANÓNIMA', 'ACTIVA', 'PICHINCHA', 'QUITO', 'F4100 - Construcción de edificios y obras civiles', '2018-04-12'],
            ['2390045612001', '312045', 'Tsáchila Tech Solutions S.A.S.', 'SOCIEDAD POR ACCIONES SIMPLIFICADA', 'ACTIVA', 'SANTO DOMINGO DE LOS TSÁCHILAS', 'SANTO DOMINGO', 'J6201 - Desarrollo de software y ciberseguridad', '2022-09-01'],
            ['0991122334001', '98412', 'Importadora Costa Sur Cía. Ltda.', 'COMPAÑÍA LIMITADA', 'ACTIVA', 'GUAYAS', 'GUAYAQUIL', 'G4651 - Venta al por mayor de equipo informático', '2015-07-23'],
            ['0190334455001', '204911', 'Azuay Cloud Consulting S.A.S.', 'SOCIEDAD POR ACCIONES SIMPLIFICADA', 'ACTIVA', 'AZUAY', 'CUENCA', 'J6202 - Consultoría informática y seguridad', '2023-01-15'],
            ['2390098765001', '298311', 'Importadora Central Santo Domingo Cía. Ltda.', 'COMPAÑÍA LIMITADA', 'ACTIVA', 'SANTO DOMINGO DE LOS TSÁCHILAS', 'SANTO DOMINGO', 'G4530 - Venta de partes y repuestos automotrices', '2019-11-08'],
            ['1792233445001', '177201', 'Express Andes Logística S.A.', 'SOCIEDAD ANÓNIMA', 'ACTIVA', 'PICHINCHA', 'QUITO', 'H5320 - Actividades de mensajería y logística', '2020-03-20'],
            ['1390112299001', '245601', 'Manabí Energía Solar S.A.', 'SOCIEDAD ANÓNIMA', 'EN LIQUIDACIÓN', 'MANABÍ', 'MANTA', 'D3510 - Generación de energía eléctrica', '2017-06-14'],
            ['1890445566001', '221908', 'Textiles Tungurahua S.A.S.', 'SOCIEDAD POR ACCIONES SIMPLIFICADA', 'ACTIVA', 'TUNGURAHUA', 'AMBATO', 'C1312 - Fabricación de textiles', '2021-08-30'],
        ];

        $now = now();
        $rows = [];
        foreach ($samples as $s) {
            $rows[] = [
                'ruc' => $s[0],
                'expediente' => $s[1],
                'legal_name' => $s[2],
                'normalized_name' => Entity::normalizeName($s[2]),
                'company_type' => $s[3],
                'status' => $s[4],
                'province' => $s[5],
                'city' => $s[6],
                'activity_ciiu' => $s[7],
                'constitution_date' => $s[8],
                'source_dataset' => 'SCVS Muestra Sintética (Demo)',
                'is_synthetic' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->flushBatch($rows);

        return count($rows);
    }

    /**
     * @param  list<string|null>  $headers
     * @return array<string, int>
     */
    private function mapHeaders(array $headers): array
    {
        $aliases = [
            'ruc' => ['ruc', 'numero_ruc', 'identificacion'],
            'expediente' => ['expediente', 'nro_expediente', 'numero_expediente'],
            'legal_name' => ['nombre', 'razon_social', 'denominacion', 'compania', 'legal_name'],
            'company_type' => ['tipo', 'tipo_compania', 'company_type'],
            'status' => ['situacion_legal', 'estado', 'status'],
            'province' => ['provincia', 'province'],
            'city' => ['canton', 'ciudad', 'city'],
            'activity_ciiu' => ['actividad', 'ciiu', 'actividad_economica', 'activity_ciiu'],
            'constitution_date' => ['fecha_constitucion', 'constitucion', 'constitution_date'],
        ];

        $map = [];
        foreach ($headers as $index => $header) {
            $norm = Str::of((string) $header)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString();
            foreach ($aliases as $target => $candidates) {
                if (! isset($map[$target]) && in_array($norm, $candidates, true)) {
                    $map[$target] = $index;
                }
            }
        }

        return $map;
    }

    /**
     * @param  list<string|null>  $row
     * @param  array<string, int>  $map
     */
    private function valueFromRow(array $row, array $map, string $key, int $maxLen): ?string
    {
        if (! isset($map[$key])) {
            return null;
        }
        $val = trim((string) ($row[$map[$key]] ?? ''));

        return $val !== '' ? mb_substr($val, 0, $maxLen) : null;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function flushBatch(array $rows): void
    {
        OpenCompany::upsert(
            $rows,
            ['ruc'],
            ['expediente', 'legal_name', 'normalized_name', 'company_type', 'status', 'province', 'city', 'activity_ciiu', 'constitution_date', 'source_dataset', 'is_synthetic', 'updated_at']
        );
    }
}
