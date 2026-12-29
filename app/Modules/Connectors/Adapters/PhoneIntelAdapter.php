<?php

declare(strict_types=1);

namespace App\Modules\Connectors\Adapters;

use App\Modules\Connectors\Contracts\SourceConnectorInterface;
use App\Modules\Connectors\DTOs\ConnectorRequest;
use App\Modules\Connectors\DTOs\ConnectorResult;
use App\Modules\Connectors\DTOs\EvidenceEntityDTO;
use App\Modules\Providers\Models\ApiProvider;

/**
 * Analyzes Ecuadorian phone formats locally and generates direct manual lookup links
 * (Truecaller EC, WhatsApp, Telegram, Yandex, Google) without bypassing anti-bot protections.
 */
class PhoneIntelAdapter implements SourceConnectorInterface
{
    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return ! empty($request->plan['phones'] ?? []);
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $phones = (array) ($request->plan['phones'] ?? []);
        $entities = [];

        foreach (array_slice($phones, 0, 3) as $rawPhone) {
            $digits = preg_replace('/\D/', '', (string) $rawPhone) ?? '';
            if (strlen($digits) < 9) {
                continue;
            }

            // Normalize to Ecuador international format (593...) and local format
            $national = str_starts_with($digits, '593') ? substr($digits, 3) : ltrim($digits, '0');
            $intl = '593'.$national;
            $localFormatted = '0'.$national;
            $isMobile = str_starts_with($national, '9') && strlen($national) === 9;

            $region = match (substr($national, 0, 1)) {
                '2' => 'Sierra Norte (Pichincha / Santo Domingo / Imbabura / Carchi / Cotopaxi)',
                '3' => 'Sierra Centro (Tungurahua / Chimborazo / Bolívar / Pastaza)',
                '4' => 'Costa Norte (Guayas / Santa Elena / Manabí / Esmeraldas)',
                '5' => 'Costa Sur / Galápagos (Los Ríos / Galápagos)',
                '6' => 'Amazonía / Norte',
                '7' => 'Austro (Azuay / Loja / El Oro / Cañar)',
                '9' => 'Línea móvil Ecuador (bloque Claro/Movistar/CNT — sujeto a portabilidad)',
                default => 'Ecuador (+593)',
            };

            $truecallerQuery = rawurlencode($isMobile
                ? substr($national, 0, 2).' '.substr($national, 2, 3).' '.substr($national, 5)
                : $national);

            $links = [
                [
                    'category' => 'assisted_portal',
                    'platform' => 'Truecaller EC',
                    'url' => "https://www.truecaller.com/es-la/search/ec/{$truecallerQuery}",
                    'title' => "Identificar número {$localFormatted} en Truecaller EC",
                    'snippet' => 'Verificación directa del nombre reportado públicamente (requiere sesión/CAPTCHA manual).',
                    'http_status' => 200,
                    'is_manual_verification' => true,
                ],
                [
                    'category' => 'social_profile',
                    'platform' => 'WhatsApp',
                    'url' => "https://wa.me/{$intl}",
                    'title' => "Verificar perfil WhatsApp (+{$intl})",
                    'snippet' => 'Comprueba manualmente si la línea tiene cuenta y foto de perfil pública.',
                    'http_status' => 200,
                    'is_manual_verification' => true,
                ],
                [
                    'category' => 'social_profile',
                    'platform' => 'Telegram',
                    'url' => "https://t.me/+{$intl}",
                    'title' => "Verificar cuenta Telegram (+{$intl})",
                    'snippet' => 'Enlace directo al número en formato internacional.',
                    'http_status' => 200,
                    'is_manual_verification' => true,
                ],
                [
                    'category' => 'assisted_portal',
                    'platform' => 'Yandex Search',
                    'url' => 'https://yandex.com/search/?text='.urlencode("\"{$localFormatted}\" OR \"+{$intl}\""),
                    'title' => 'Buscar menciones del teléfono en Yandex',
                    'snippet' => 'Rastreo indexado de avisos, clasificados, redes o documentos con este número.',
                    'http_status' => 200,
                    'is_manual_verification' => true,
                ],
            ];

            $entities[] = new EvidenceEntityDTO(
                type: 'account',
                canonicalName: '+'.$intl.' ('.$localFormatted.')',
                summary: ($isMobile ? 'Línea móvil' : 'Línea fija')." Ecuador · {$region}.",
                identifiers: [['type' => 'phone', 'value' => $localFormatted, 'verified' => true]],
                attributes: [
                    ['key' => 'phone_type', 'value' => $isMobile ? 'Móvil EC' : 'Fijo EC', 'confidence' => 0.95],
                    ['key' => 'region_prefix', 'value' => $region, 'confidence' => 0.85],
                    ['key' => 'international_format', 'value' => '+'.$intl, 'confidence' => 0.99],
                ],
                links: $links,
            );
        }

        return new ConnectorResult(
            success: true,
            httpStatus: 200,
            externalUrl: 'https://www.truecaller.com/es-la',
            rawPayload: json_encode(['phones_analyzed' => $phones], JSON_UNESCAPED_UNICODE) ?: '{}',
            entities: $entities,
            sourceType: 'assisted_link',
        );
    }
}
