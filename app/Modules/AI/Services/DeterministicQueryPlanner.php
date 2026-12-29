<?php

declare(strict_types=1);

namespace App\Modules\AI\Services;

use App\Modules\Entities\Models\Entity;
use App\Modules\Scoring\Services\EcuadorIdValidator;

/**
 * Regex/heuristic fallback planner when Gemini API key is absent or rate-limited.
 */
class DeterministicQueryPlanner
{
    public function __construct(
        private readonly EcuadorIdValidator $idValidator,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function plan(string $rawInput, string $requestedType = 'auto'): array
    {
        $input = trim($rawInput);
        $normalized = Entity::normalizeName($input);

        $identifiers = [];
        $domains = [];
        $usernames = [];
        $emails = [];
        $phones = [];
        $plates = [];
        $locations = [];
        $keywords = [];
        $names = [];
        $age = null;

        // Detect emails
        if (preg_match_all('/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/', $input, $m)) {
            $emails = array_values(array_unique(array_map('strtolower', $m[0])));
            $identifiers = array_merge($identifiers, $emails);
            foreach ($emails as $email) {
                [$userPart, $domainPart] = explode('@', $email, 2);
                $usernames[] = $userPart;
                $domains[] = $domainPart;
            }
        }

        // Detect Ecuadorian phone numbers (+593 9XXXXXXXX, 09XXXXXXXX, 09X XXX XXXX, landline 02-07)
        if (preg_match_all('/(?:\+?593[\s\-]?|0)(?:9[\s\-]?\d{2}[\s\-]?\d{3}[\s\-]?\d{3}|[2-7][\s\-]?\d{3}[\s\-]?\d{4})/', $input, $m)) {
            foreach ($m[0] as $rawPhone) {
                $digits = preg_replace('/\D/', '', $rawPhone) ?? '';
                if (strlen($digits) >= 9 && strlen($digits) <= 12) {
                    $phones[] = $digits;
                    $identifiers[] = $digits;
                }
            }
        }
        $phones = array_values(array_unique($phones));

        // Detect domains
        if (preg_match_all('/\b(?:[a-zA-Z0-9](?:[a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?\.)+(?:ec|com|org|net|io|dev|gob|edu|info|co)\b/i', $input, $m)) {
            foreach ($m[0] as $d) {
                $domains[] = strtolower($d);
            }
        }
        $domains = array_values(array_unique($domains));

        // Detect RUC (13 digits) and Cedula (10 digits)
        if (preg_match_all('/\b\d{13}\b/', $input, $m)) {
            foreach ($m[0] as $ruc) {
                if ($this->idValidator->isValidRuc($ruc) || strlen($ruc) === 13) {
                    $identifiers[] = $ruc;
                }
            }
        }
        if (preg_match_all('/\b\d{10}\b/', $input, $m)) {
            foreach ($m[0] as $ced) {
                if (! in_array($ced, $phones, true)) {
                    $identifiers[] = $ced;
                }
            }
        }

        // Detect Ecuadorian license plate format (ABC-1234, ABC1234, AB123C)
        if (preg_match_all('/\b[A-Z]{2,3}-?\d{3,4}[A-Z]?\b/i', $input, $m)) {
            foreach ($m[0] as $plate) {
                if (preg_match('/\d{3}/', $plate)) {
                    $cleanPlate = strtoupper(str_replace('-', '', $plate));
                    $plates[] = $cleanPlate;
                    $identifiers[] = $cleanPlate;
                }
            }
        }
        $plates = array_values(array_unique($plates));

        // Detect age ("22 años", "22 anios", "edad 22")
        if (preg_match('/\b(\d{2})\s*(?:años|anios|anos)\b/iu', $input, $m)) {
            $age = (int) $m[1];
        } elseif (preg_match('/\bedad\s*:?\s*(\d{2})\b/iu', $input, $m)) {
            $age = (int) $m[1];
        }

        // Detect Ecuadorian cities/provinces
        $ecCities = [
            'santo domingo' => 'Santo Domingo',
            'quito' => 'Quito',
            'pichincha' => 'Pichincha',
            'guayaquil' => 'Guayaquil',
            'guayas' => 'Guayas',
            'cuenca' => 'Cuenca',
            'azuay' => 'Azuay',
            'ambato' => 'Ambato',
            'tungurahua' => 'Tungurahua',
            'manta' => 'Manta',
            'portoviejo' => 'Portoviejo',
            'manabi' => 'Manabí',
            'machala' => 'Machala',
            'el oro' => 'El Oro',
            'loja' => 'Loja',
            'ibarra' => 'Ibarra',
            'imbabura' => 'Imbabura',
            'riobamba' => 'Riobamba',
            'chimborazo' => 'Chimborazo',
            'esmeraldas' => 'Esmeraldas',
            'quevedo' => 'Quevedo',
            'babahoyo' => 'Babahoyo',
            'latacunga' => 'Latacunga',
            'milagro' => 'Milagro',
            'duran' => 'Durán',
            'sangolqui' => 'Sangolquí',
            'ecuador' => 'Ecuador',
        ];

        foreach ($ecCities as $needle => $label) {
            if (str_contains($normalized, $needle)) {
                $locations[] = $label;
            }
        }
        $locations = array_values(array_unique($locations));

        // Contextual keywords relevant for OSINT correlation
        $contextWords = [
            'moto', 'motocicleta', 'auto', 'carro', 'vehiculo', 'camioneta', 'placa',
            'ingeniero', 'abogado', 'medico', 'developer', 'programador', 'estudiante',
            'universidad', 'espe', 'epn', 'uce', 'utpl', 'espoch', 'puce', 'usfq',
            'constructora', 'empresa', 'comercial', 'taller', 'tecnologia',
            'seguridad', 'ciberseguridad', 'clinica', 'importadora', 'exportadora',
            'esposa', 'esposo', 'hijos', 'familia',
        ];
        foreach ($contextWords as $word) {
            if (str_contains($normalized, $word)) {
                $keywords[] = $word;
            }
        }

        // Extract explicit @username or single-token handle
        if (preg_match_all('/@([a-zA-Z0-9_\-\.]{3,39})/', $input, $m)) {
            $usernames = array_merge($usernames, array_map('strtolower', $m[1]));
        } elseif (preg_match('/^[a-zA-Z0-9_\-]{3,32}$/', $input) && empty($domains) && empty($phones)) {
            $usernames[] = strtolower($input);
        }
        $usernames = array_values(array_unique($usernames));

        // Extract probable name tokens
        $cleanNameCandidate = preg_replace('/\b\d{2}\s*(?:años|anios|anos)\b/iu', '', $input) ?? $input;
        $cleanNameCandidate = preg_replace('/\b(?:vive en|en|tiene una|tiene un|tiene|con|de|edad|moto|motocicleta|auto|carro|camioneta|estudia|nacio|reside)\b/iu', ',', $cleanNameCandidate) ?? $cleanNameCandidate;
        $firstSegment = trim(explode(',', $cleanNameCandidate)[0]);
        if ($firstSegment !== '' && empty($domains) && ! preg_match('/^\+?\d[\d\s\-]{7,}$/', $firstSegment)) {
            $names[] = trim($firstSegment);
        }
        if ($input !== '' && empty($names)) {
            $names[] = $input;
        }
        $names = array_values(array_unique(array_filter($names)));

        // Auto-detect target type
        $targetType = $requestedType;
        if ($targetType === 'auto') {
            if (! empty($domains) || (! empty($usernames) && empty($locations) && $age === null && count(explode(' ', $input)) <= 2)) {
                $targetType = 'domain_username';
            } elseif (preg_match('/\b\d{13}\b/', $input) || str_contains($normalized, 's.a.') || str_contains($normalized, 'cia ltda') || str_contains($normalized, 'constructora') || str_contains($normalized, 'empresa') || str_contains($normalized, 'corporacion')) {
                $targetType = 'company';
            } else {
                $targetType = 'person';
            }
        }

        $primaryTerm = $domains[0] ?? ($names[0] ?? $input);
        $dorks = [
            "\"{$primaryTerm}\" Ecuador",
            "\"{$primaryTerm}\" site:facebook.com OR site:instagram.com OR site:tiktok.com",
            "\"{$primaryTerm}\" site:linkedin.com OR site:github.com OR site:youtube.com",
            "\"{$primaryTerm}\" filetype:pdf",
        ];
        if (! empty($locations)) {
            $dorks[] = "\"{$primaryTerm}\" \"{$locations[0]}\"";
        }
        if (! empty($plates)) {
            $dorks[] = "\"{$plates[0]}\" Ecuador OR ANT OR matricula";
        }

        return [
            'target_type' => $targetType,
            'names' => $names,
            'age' => $age,
            'locations' => $locations,
            'keywords' => array_values(array_unique($keywords)),
            'identifiers' => array_values(array_unique($identifiers)),
            'emails' => $emails,
            'phones' => $phones,
            'license_plates' => $plates,
            'domains' => $domains,
            'usernames' => $usernames,
            'search_terms' => array_values(array_unique(array_filter([
                $primaryTerm,
                ...$domains,
                ...$usernames,
                ...$plates,
            ]))),
            'dorks' => array_values(array_filter(array_map('trim', $dorks))),
            'planner' => 'deterministic_fallback',
        ];
    }
}
