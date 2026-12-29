<?php

declare(strict_types=1);

namespace App\Modules\Connectors\Adapters;

use App\Modules\Connectors\Contracts\SourceConnectorInterface;
use App\Modules\Connectors\DTOs\ConnectorRequest;
use App\Modules\Connectors\DTOs\ConnectorResult;
use App\Modules\Connectors\DTOs\EvidenceEntityDTO;
use App\Modules\Providers\Models\ApiProvider;

/**
 * Generates direct manual verification links to official portals with CAPTCHAs.
 */
class AssistedLinkAdapter implements SourceConnectorInterface
{
    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return in_array($targetType, ['person', 'company', 'auto'], true);
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $entity = new EvidenceEntityDTO(
            type: $request->targetType === 'company' ? 'company' : 'person',
            canonicalName: (string) ($request->plan['names'][0] ?? $request->queryText),
            summary: 'Verificación manual asistida disponible en portal oficial.',
            links: [
                [
                    'category' => 'assisted_portal',
                    'platform' => $provider->name,
                    'url' => $provider->base_url,
                    'title' => 'Verificar manualmente en '.$provider->name,
                    'snippet' => (string) ($provider->description ?? 'Portal público oficial (puede requerir CAPTCHA manual).'),
                    'http_status' => 200,
                    'is_manual_verification' => true,
                ],
            ],
        );

        return new ConnectorResult(
            success: true,
            httpStatus: 200,
            externalUrl: $provider->base_url,
            rawPayload: json_encode(['assisted_portal' => $provider->name, 'url' => $provider->base_url], JSON_UNESCAPED_UNICODE) ?: '{}',
            entities: [$entity],
            sourceType: 'assisted_link',
        );
    }
}
