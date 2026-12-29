<?php

declare(strict_types=1);

namespace App\Modules\Scoring\Services;

/**
 * Extracts parallel OSINT clues (emails, Ecuadorian phones, valid Modulo-10 cedulas,
 * license plates) from public web snippets and builds direct 1-click verification links.
 */
class SnippetIntelExtractor
{
    public function __construct(
        private readonly EcuadorIdValidator $idValidator,
    ) {}

    /**
     * @return array{
     *     identifiers: list<array{type: string, value: string, verified: bool}>,
     *     links: list<array{category: string, platform: string, url: string, title: string, snippet: string, http_status: int, is_manual_verification: bool}>,
     *     attributes: list<array{key: string, value: string, confidence: float}>
     * }
     */
    public function extract(string $text): array
    {
        $identifiers = [];
        $links = [];
        $attributes = [];

        if (trim($text) === '') {
            return ['identifiers' => [], 'links' => [], 'attributes' => []];
        }

        // 1. Emails
        if (preg_match_all('/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/', $text, $m)) {
            foreach (array_slice(array_unique(array_map('strtolower', $m[0])), 0, 3) as $email) {
                $identifiers[] = ['type' => 'email', 'value' => $email, 'verified' => false];
                $attributes[] = ['key' => 'email_detected', 'value' => $email, 'confidence' => 0.85];
            }
        }

        // 2. Ecuadorian mobile/landline phones (+593 / 09...)
        if (preg_match_all('/(?:\+?593[\s\-]?|0)9\d[\s\-]?\d{3}[\s\-]?\d{4}/', $text, $m)) {
            foreach (array_slice(array_unique($m[0]), 0, 3) as $rawPhone) {
                $digits = preg_replace('/\D/', '', $rawPhone) ?? '';
                if (strlen($digits) < 9) {
                    continue;
                }
                $national = str_starts_with($digits, '593') ? substr($digits, 3) : ltrim($digits, '0');
                $local = '0'.$national;
                $intl = '593'.$national;
                $tcQuery = rawurlencode(substr($national, 0, 2).' '.substr($national, 2, 3).' '.substr($national, 5));

                $identifiers[] = ['type' => 'phone', 'value' => $local, 'verified' => false];
                $attributes[] = ['key' => 'phone_detected', 'value' => $local, 'confidence' => 0.82];

                $links[] = [
                    'category' => 'assisted_portal',
                    'platform' => 'Truecaller EC',
                    'url' => "https://www.truecaller.com/es-la/search/ec/{$tcQuery}",
                    'title' => "Verificar {$local} en Truecaller EC",
                    'snippet' => 'Número detectado en el contenido público.',
                    'http_status' => 200,
                    'is_manual_verification' => true,
                ];
                $links[] = [
                    'category' => 'social_profile',
                    'platform' => 'WhatsApp',
                    'url' => "https://wa.me/{$intl}",
                    'title' => "Abrir perfil WhatsApp ({$local})",
                    'snippet' => 'Verificación directa de línea detectada.',
                    'http_status' => 200,
                    'is_manual_verification' => true,
                ];
            }
        }

        // 3. Valid Ecuadorian Modulo-10 cedulas (avoids false positives on random 10-digit numbers)
        if (preg_match_all('/\b\d{10}\b/', $text, $m)) {
            foreach (array_slice(array_unique($m[0]), 0, 3) as $candidate) {
                if (str_starts_with($candidate, '09')) {
                    continue; // likely mobile phone
                }
                if ($this->idValidator->isValidCedula($candidate)) {
                    $identifiers[] = ['type' => 'cedula', 'value' => $candidate, 'verified' => false];
                    $attributes[] = ['key' => 'cedula_m10_valid', 'value' => 'Cédula válida (módulo 10) detectada en texto público', 'confidence' => 0.78];
                    $links[] = [
                        'category' => 'assisted_portal',
                        'platform' => 'SENESCYT / SNIESE',
                        'url' => 'https://www.senescyt.gob.ec/consulta-titulos-web/faces/vista/consulta/consulta.xhtml',
                        'title' => 'Verificar títulos en SENESCYT',
                        'snippet' => 'Se detectó un identificador válido módulo 10 en la fuente pública.',
                        'http_status' => 200,
                        'is_manual_verification' => true,
                    ];
                    $links[] = [
                        'category' => 'assisted_portal',
                        'platform' => 'SRI en Línea',
                        'url' => 'https://srienlinea.sri.gob.ec/sri-en-linea/inicio/NAT',
                        'title' => 'Verificar estado tributario en SRI',
                        'snippet' => 'Portal oficial para consulta manual de RUC/cédula.',
                        'http_status' => 200,
                        'is_manual_verification' => true,
                    ];
                }
            }
        }

        // 4. License plates (Ecuador pattern ABC-1234 / AB123C)
        if (preg_match_all('/\b[A-Z]{3}-\d{3,4}\b/', $text, $m)) {
            foreach (array_slice(array_unique($m[0]), 0, 2) as $plate) {
                $identifiers[] = ['type' => 'placa', 'value' => str_replace('-', '', $plate), 'verified' => false];
                $attributes[] = ['key' => 'plate_detected', 'value' => $plate, 'confidence' => 0.78];
                $links[] = [
                    'category' => 'assisted_portal',
                    'platform' => 'ANT Citaciones',
                    'url' => 'https://consultaweb.ant.gob.ec/PortalWEB/paginas/clientes/clp_criterio_consulta.jsp',
                    'title' => "Consultar placa {$plate} en ANT",
                    'snippet' => 'Placa detectada en texto público.',
                    'http_status' => 200,
                    'is_manual_verification' => true,
                ];
            }
        }

        return [
            'identifiers' => $identifiers,
            'links' => $links,
            'attributes' => $attributes,
        ];
    }
}
