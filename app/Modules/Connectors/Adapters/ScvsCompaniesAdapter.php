<?php

declare(strict_types=1);

namespace App\Modules\Connectors\Adapters;

use App\Modules\Connectors\Contracts\SourceConnectorInterface;
use App\Modules\Connectors\DTOs\ConnectorRequest;
use App\Modules\Connectors\DTOs\ConnectorResult;
use App\Modules\Connectors\DTOs\EvidenceEntityDTO;
use App\Modules\OpenData\Models\OpenCompany;
use App\Modules\Providers\Models\ApiProvider;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Searches the locally imported SCVS CSV catalog first (instant & unlimited),
 * then falls back/supplements with the official Datos Abiertos EC CKAN API.
 */
class ScvsCompaniesAdapter implements SourceConnectorInterface
{
    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return in_array($targetType, ['company', 'auto'], true);
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $term = (string) ($request->plan['identifiers'][0] ?? $request->plan['names'][0] ?? $request->queryText);
        $entities = [];
        $localMatches = [];

        // 1. Search local imported SCVS catalog first (zero latency, zero API quota)
        try {
            $localCompanies = OpenCompany::search($term)->limit(8)->get();

            foreach ($localCompanies as $company) {
                $localMatches[] = [
                    'ruc' => $company->ruc,
                    'expediente' => $company->expediente,
                    'legal_name' => $company->legal_name,
                    'province' => $company->province,
                    'status' => $company->status,
                    'is_synthetic' => $company->is_synthetic,
                ];

                $identifiers = [['type' => 'ruc', 'value' => $company->ruc, 'verified' => ! $company->is_synthetic]];
                if ($company->expediente) {
                    $identifiers[] = ['type' => 'scvs_expediente', 'value' => $company->expediente, 'verified' => ! $company->is_synthetic];
                }

                $attributes = array_values(array_filter([
                    $company->company_type ? ['key' => 'company_type', 'value' => $company->company_type, 'confidence' => 0.95] : null,
                    $company->status ? ['key' => 'status', 'value' => $company->status, 'confidence' => 0.95] : null,
                    $company->province ? ['key' => 'province', 'value' => $company->province, 'confidence' => 0.95] : null,
                    $company->city ? ['key' => 'city', 'value' => $company->city, 'confidence' => 0.95] : null,
                    $company->activity_ciiu ? ['key' => 'activity', 'value' => $company->activity_ciiu, 'confidence' => 0.90] : null,
                    $company->constitution_date ? ['key' => 'constitution_date', 'value' => $company->constitution_date, 'confidence' => 0.90] : null,
                ]));

                $entities[] = new EvidenceEntityDTO(
                    type: 'company',
                    canonicalName: $company->legal_name,
                    summary: ($company->is_synthetic ? '[DEMO SCVS] ' : '[Catálogo SCVS local] ')
                        .($company->status ?: 'Registrada').' · '.($company->city ?: $company->province ?: 'Ecuador'),
                    isSynthetic: $company->is_synthetic,
                    identifiers: $identifiers,
                    attributes: $attributes,
                    links: [
                        [
                            'category' => 'official_record',
                            'platform' => $company->source_dataset,
                            'url' => 'https://appscvsmovil.supercias.gob.ec/portaldedatos/consulta_compania.zul',
                            'title' => $company->legal_name.' (RUC '.$company->ruc.')',
                            'snippet' => trim(($company->activity_ciiu ?? '').' · Exp: '.($company->expediente ?? 'N/D')),
                            'http_status' => 200,
                        ],
                    ],
                );
            }
        } catch (Throwable) {
            // Keep going to CKAN API if local catalog table is unavailable
        }

        if (! empty($entities)) {
            return new ConnectorResult(
                success: true,
                httpStatus: 200,
                externalUrl: 'https://datosabiertos.gob.ec',
                rawPayload: json_encode(['source' => 'local_scvs_catalog', 'matches' => $localMatches], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}',
                entities: $entities,
                sourceType: 'official',
            );
        }

        // 2. Fallback: official Datos Abiertos EC CKAN API
        $url = rtrim($provider->base_url, '/').'/api/3/action/package_search?q='.urlencode($term).'&rows=5';

        try {
            $response = Http::timeout($provider->timeout_seconds)
                ->withHeaders($provider->authRequestOptions()['headers'])
                ->get($url);

            if (! $response->successful()) {
                return ConnectorResult::failed("Datos Abiertos EC respondió HTTP {$response->status()}.", $response->status(), $url);
            }

            $results = (array) data_get($response->json(), 'result.results', []);
            $links = [];
            foreach (array_slice($results, 0, 5) as $pkg) {
                if (! is_array($pkg)) {
                    continue;
                }
                $pkgName = (string) ($pkg['name'] ?? '');
                $pkgTitle = (string) ($pkg['title'] ?? 'Dataset público EC');
                $links[] = [
                    'category' => 'official_record',
                    'platform' => 'Datos Abiertos EC',
                    'url' => 'https://datosabiertos.gob.ec/dataset/'.urlencode($pkgName),
                    'title' => mb_substr($pkgTitle, 0, 160),
                    'snippet' => mb_substr(strip_tags((string) ($pkg['notes'] ?? '')), 0, 220),
                    'http_status' => 200,
                ];
            }

            if (! empty($links)) {
                $entities[] = new EvidenceEntityDTO(
                    type: 'company',
                    canonicalName: $term,
                    summary: count($links).' dataset(s) público(s) relacionado(s) en el Catálogo Nacional de Datos Abiertos.',
                    attributes: [['key' => 'open_datasets_found', 'value' => (string) count($links), 'confidence' => 0.85]],
                    links: $links,
                );
            }

            return new ConnectorResult(
                success: true,
                httpStatus: $response->status(),
                externalUrl: $url,
                rawPayload: json_encode(['datasets' => array_slice($results, 0, 5)], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}',
                entities: $entities,
                sourceType: 'official',
            );
        } catch (Throwable $e) {
            return ConnectorResult::failed('Error consultando Datos Abiertos EC: '.$e->getMessage(), null, $url);
        }
    }
}
