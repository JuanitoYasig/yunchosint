<?php

declare(strict_types=1);

namespace App\Modules\Connectors\Adapters;

use App\Modules\Connectors\Contracts\SourceConnectorInterface;
use App\Modules\Connectors\DTOs\ConnectorRequest;
use App\Modules\Connectors\DTOs\ConnectorResult;
use App\Modules\Connectors\DTOs\EvidenceEntityDTO;
use App\Modules\Entities\Models\Entity;
use App\Modules\Providers\Models\ApiProvider;
use App\Modules\Scoring\Services\EcuadorIdValidator;

/**
 * Portfolio-safe synthetic Ecuador dataset adapter (valid Modulo 10 cedulas).
 * Clearly marks all returned entities with isSynthetic = true.
 */
class SandboxEcuadorAdapter implements SourceConnectorInterface
{
    public function __construct(
        private readonly EcuadorIdValidator $idValidator,
    ) {}

    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return in_array($targetType, ['person', 'company', 'auto'], true);
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $catalog = [
            [
                'name' => 'Juan Carlos Paredes Mendoza',
                'type' => 'person',
                'seed' => 230418,
                'province_code' => 23,
                'province' => 'Santo Domingo de los Tsáchilas',
                'city' => 'Santo Domingo',
                'age' => 22,
                'occupation' => 'Técnico en redes y estudiante de sistemas',
                'vehicle' => 'Moto 200cc (placa sintética demo GS-482K)',
                'plate_demo' => 'GS482K',
                'email_demo' => 'juan.paredes.demo@example.ec',
                'username' => 'jparedes_ec',
                'degree' => 'Tecnólogo en Desarrollo de Software (demo)',
                'company_rel' => 'Tsáchila Tech Solutions S.A.S.',
                'tags' => ['juan', 'paredes', 'santo domingo', 'moto', 'motocicleta', 'tsachila', 'sistemas', 'redes', '22'],
            ],
            [
                'name' => 'Juan Andrés Gómez Viteri',
                'type' => 'person',
                'seed' => 230912,
                'province_code' => 23,
                'province' => 'Santo Domingo de los Tsáchilas',
                'city' => 'Santo Domingo',
                'age' => 24,
                'occupation' => 'Comerciante de repuestos automotrices',
                'vehicle' => 'Automóvil sedán (demo)',
                'plate_demo' => 'PDA1920',
                'email_demo' => 'jgomez.demo@example.ec',
                'username' => 'jgomez_sd',
                'degree' => 'Bachiller Técnico (demo)',
                'company_rel' => 'Importadora Central Santo Domingo',
                'tags' => ['juan', 'gomez', 'santo domingo', 'repuestos', 'auto', '24'],
            ],
            [
                'name' => 'Juan Esteban Herrera Castillo',
                'type' => 'person',
                'seed' => 171104,
                'province_code' => 17,
                'province' => 'Pichincha',
                'city' => 'Quito',
                'age' => 23,
                'occupation' => 'Mensajero motorizado / logística',
                'vehicle' => 'Moto 150cc (demo)',
                'plate_demo' => 'PBA8831',
                'email_demo' => 'jherrera.demo@example.ec',
                'username' => 'jherrera_uio',
                'degree' => 'Estudiante de Logística (demo)',
                'company_rel' => 'Express Andes Logística',
                'tags' => ['juan', 'herrera', 'quito', 'pichincha', 'moto', 'motocicleta', '23'],
            ],
            [
                'name' => 'Juan Felipe Morales Bravo',
                'type' => 'person',
                'seed' => 904512,
                'province_code' => 9,
                'province' => 'Guayas',
                'city' => 'Guayaquil',
                'age' => 38,
                'occupation' => 'Arquitecto / consultor independiente',
                'vehicle' => 'Camioneta doble cabina (demo)',
                'plate_demo' => 'GYE5520',
                'email_demo' => 'jmorales.demo@example.ec',
                'username' => 'jmorales_gye',
                'degree' => 'Arquitecto (demo)',
                'company_rel' => 'Constructora Costa Sur S.A.',
                'tags' => ['juan', 'morales', 'guayaquil', 'guayas', 'arquitecto', 'constructora', '38'],
            ],
            [
                'name' => 'Constructora Andina Demo S.A.',
                'type' => 'company',
                'seed' => 179001,
                'province_code' => 17,
                'province' => 'Pichincha',
                'city' => 'Quito',
                'age' => null,
                'occupation' => 'Construcción de obras civiles e ingeniería',
                'vehicle' => 'Flota operativa registrada (demo)',
                'plate_demo' => null,
                'email_demo' => 'contacto@constructora-andina-demo.ec',
                'username' => 'andina_demo',
                'degree' => null,
                'company_rel' => 'Juan Felipe Morales Bravo',
                'tags' => ['constructora', 'empresa', 'quito', 'pichincha', 'obras', 'andina', 's.a.'],
            ],
        ];

        $normQuery = Entity::normalizeName($request->rawInput.' '.$request->queryText);
        $queryTokens = array_values(array_filter(explode(' ', $normQuery), fn ($t): bool => strlen($t) >= 2));

        $matched = [];
        foreach ($catalog as $row) {
            $rowHaystack = Entity::normalizeName($row['name'].' '.$row['city'].' '.$row['province'].' '.$row['occupation'].' '.$row['vehicle'].' '.implode(' ', $row['tags']));
            $hits = 0;
            foreach ($queryTokens as $token) {
                if (str_contains($rowHaystack, $token)) {
                    $hits++;
                }
            }

            if ($hits > 0 || ($request->targetType === 'person' && $row['type'] === 'person')) {
                $matched[] = ['row' => $row, 'hits' => $hits];
            }
        }

        usort($matched, fn ($a, $b): int => $b['hits'] <=> $a['hits']);
        $selected = array_slice($matched, 0, 4);

        $entities = [];
        $payloadItems = [];

        foreach ($selected as $item) {
            $row = $item['row'];
            $syntheticCedula = $this->idValidator->generateSyntheticCedula($row['province_code'], $row['seed']);
            $syntheticId = $row['type'] === 'company' ? $syntheticCedula.'001' : $syntheticCedula;

            $identifiers = [
                ['type' => $row['type'] === 'company' ? 'ruc' : 'cedula', 'value' => $syntheticId, 'verified' => false],
                ['type' => 'email', 'value' => $row['email_demo'], 'verified' => false],
                ['type' => 'username', 'value' => $row['username'], 'verified' => false],
            ];

            if (! empty($row['plate_demo'])) {
                $identifiers[] = ['type' => 'placa', 'value' => $row['plate_demo'], 'verified' => false];
            }

            $attributes = [
                ['key' => 'city', 'value' => $row['city'], 'confidence' => 0.85],
                ['key' => 'province', 'value' => $row['province'], 'confidence' => 0.85],
                ['key' => 'occupation', 'value' => $row['occupation'], 'confidence' => 0.78],
                ['key' => 'vehicle', 'value' => $row['vehicle'], 'confidence' => 0.72],
            ];
            if ($row['age'] !== null) {
                $attributes[] = ['key' => 'age', 'value' => (string) $row['age'], 'confidence' => 0.80];
            }
            if (! empty($row['degree'])) {
                $attributes[] = ['key' => 'education', 'value' => $row['degree'], 'confidence' => 0.75];
            }

            $links = [
                [
                    'category' => 'official_record',
                    'platform' => 'Sandbox EC (Sintético)',
                    'url' => 'https://example.ec/sandbox/'.urlencode($row['username']),
                    'title' => 'Ficha sintética demo — '.$row['name'],
                    'snippet' => $row['occupation'].' · '.$row['city'].' · '.$row['vehicle'],
                    'http_status' => 200,
                ],
                [
                    'category' => 'social_profile',
                    'platform' => 'Demo Profile',
                    'url' => 'https://example.ec/profiles/'.urlencode($row['username']),
                    'title' => '@'.$row['username'].' — huella pública de demostración',
                    'snippet' => 'Registro ficticio para probar correlación OSINT y KPI de coincidencia.',
                    'http_status' => 200,
                ],
            ];

            $relationships = [
                [
                    'related_name' => $row['company_rel'],
                    'related_type' => $row['type'] === 'company' ? 'person' : 'company',
                    'relation_type' => $row['type'] === 'company' ? 'legal_rep' : 'associated_company',
                    'confidence' => 0.70,
                    'notes' => 'Vínculo sintético de demostración',
                ],
            ];

            $entities[] = new EvidenceEntityDTO(
                type: $row['type'],
                canonicalName: $row['name'],
                summary: "[DEMO SINTÉTICO] {$row['occupation']} en {$row['city']} ({$row['province']}). {$row['vehicle']}.",
                isSynthetic: true,
                identifiers: $identifiers,
                attributes: $attributes,
                links: $links,
                relationships: $relationships,
            );

            $payloadItems[] = [
                'synthetic_id' => $syntheticId,
                'name' => $row['name'],
                'city' => $row['city'],
                'age' => $row['age'],
                'vehicle' => $row['vehicle'],
                'note' => 'Registro sintético generado para demostración de portafolio (cédula válida módulo 10, no corresponde a persona real).',
            ];
        }

        return new ConnectorResult(
            success: true,
            httpStatus: 200,
            externalUrl: 'https://example.ec/sandbox-ecuador',
            rawPayload: json_encode(['synthetic' => true, 'results' => $payloadItems], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}',
            entities: $entities,
            sourceType: 'sandbox',
        );
    }
}
