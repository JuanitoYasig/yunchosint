<?php

declare(strict_types=1);

namespace App\Modules\Investigations\Services;

use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Native PHP EXIF metadata & GPS extractor (zero APIs, zero cost).
 * Extracts camera make/model, capture timestamp, dimensions and decimal GPS coordinates.
 */
class ExifMetadataExtractor
{
    /**
     * @return array{
     *     available: bool,
     *     make: ?string,
     *     model: ?string,
     *     taken_at: ?string,
     *     software: ?string,
     *     width: ?int,
     *     height: ?int,
     *     latitude: ?float,
     *     longitude: ?float,
     *     coordinates: ?string
     * }
     */
    public function extractFromStorage(string $storagePath): array
    {
        if (! Storage::disk('local')->exists($storagePath)) {
            return $this->empty();
        }

        return $this->extractFromPath(Storage::disk('local')->path($storagePath));
    }

    /**
     * @return array{
     *     available: bool,
     *     make: ?string,
     *     model: ?string,
     *     taken_at: ?string,
     *     software: ?string,
     *     width: ?int,
     *     height: ?int,
     *     latitude: ?float,
     *     longitude: ?float,
     *     coordinates: ?string
     * }
     */
    public function extractFromPath(string $absolutePath): array
    {
        if (! is_file($absolutePath)) {
            return $this->empty();
        }

        $width = null;
        $height = null;
        $imgSize = @getimagesize($absolutePath);
        if (is_array($imgSize)) {
            $width = (int) $imgSize[0];
            $height = (int) $imgSize[1];
        }

        if (! function_exists('exif_read_data')) {
            return [...$this->empty(), 'width' => $width, 'height' => $height];
        }

        try {
            $exif = @exif_read_data($absolutePath, 'ANY_TAG', true);
            if (! is_array($exif)) {
                return [...$this->empty(), 'width' => $width, 'height' => $height];
            }

            $ifd0 = (array) ($exif['IFD0'] ?? []);
            $sub = (array) ($exif['EXIF'] ?? []);
            $gps = (array) ($exif['GPS'] ?? []);

            $make = $this->cleanString($ifd0['Make'] ?? null);
            $model = $this->cleanString($ifd0['Model'] ?? null);
            $software = $this->cleanString($ifd0['Software'] ?? null);
            $takenAt = $this->cleanString($sub['DateTimeOriginal'] ?? $ifd0['DateTime'] ?? null);

            $lat = $this->parseGpsCoordinate($gps['GPSLatitude'] ?? null, $gps['GPSLatitudeRef'] ?? null);
            $lon = $this->parseGpsCoordinate($gps['GPSLongitude'] ?? null, $gps['GPSLongitudeRef'] ?? null);
            $coords = ($lat !== null && $lon !== null) ? round($lat, 6).', '.round($lon, 6) : null;

            $available = $make !== null || $model !== null || $takenAt !== null || $software !== null || $coords !== null;

            return [
                'available' => $available,
                'make' => $make,
                'model' => $model,
                'taken_at' => $takenAt,
                'software' => $software,
                'width' => $width,
                'height' => $height,
                'latitude' => $lat !== null ? round($lat, 6) : null,
                'longitude' => $lon !== null ? round($lon, 6) : null,
                'coordinates' => $coords,
            ];
        } catch (Throwable) {
            return [...$this->empty(), 'width' => $width, 'height' => $height];
        }
    }

    /**
     * Converts EXIF DMS fraction array ["2", "1", "15/1", "34.2/1"] into signed decimal degrees.
     */
    private function parseGpsCoordinate(mixed $coords, mixed $ref): ?float
    {
        if (! is_array($coords) || count($coords) < 3 || ! is_string($ref)) {
            return null;
        }

        $deg = $this->fractionToFloat((string) $coords[0]);
        $min = $this->fractionToFloat((string) $coords[1]);
        $sec = $this->fractionToFloat((string) $coords[2]);

        $decimal = $deg + ($min / 60.0) + ($sec / 3600.0);
        $hemisphere = strtoupper(trim($ref));

        if (in_array($hemisphere, ['S', 'W'], true)) {
            $decimal *= -1;
        }

        return ($decimal >= -180 && $decimal <= 180) ? $decimal : null;
    }

    private function fractionToFloat(string $part): float
    {
        if (str_contains($part, '/')) {
            [$num, $den] = explode('/', $part, 2);
            $d = (float) $den;

            return $d != 0.0 ? ((float) $num / $d) : 0.0;
        }

        return (float) $part;
    }

    private function cleanString(mixed $val): ?string
    {
        if (! is_scalar($val)) {
            return null;
        }
        $clean = trim((string) $val);

        return $clean !== '' ? mb_substr($clean, 0, 120) : null;
    }

    /**
     * @return array{
     *     available: bool,
     *     make: ?string,
     *     model: ?string,
     *     taken_at: ?string,
     *     software: ?string,
     *     width: ?int,
     *     height: ?int,
     *     latitude: ?float,
     *     longitude: ?float,
     *     coordinates: ?string
     * }
     */
    private function empty(): array
    {
        return [
            'available' => false,
            'make' => null,
            'model' => null,
            'taken_at' => null,
            'software' => null,
            'width' => null,
            'height' => null,
            'latitude' => null,
            'longitude' => null,
            'coordinates' => null,
        ];
    }
}
