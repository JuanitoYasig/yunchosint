<?php

declare(strict_types=1);

namespace App\Modules\Connectors\DTOs;

class ConnectorResult
{
    /**
     * @param  list<EvidenceEntityDTO>  $entities
     */
    public function __construct(
        public readonly bool $success,
        public readonly ?int $httpStatus,
        public readonly ?string $externalUrl,
        public readonly string $rawPayload,
        public readonly array $entities = [],
        public readonly ?string $errorMessage = null,
        public readonly string $sourceType = 'open_api',
    ) {}

    public static function failed(string $error, ?int $httpStatus = null, ?string $externalUrl = null): self
    {
        return new self(
            success: false,
            httpStatus: $httpStatus,
            externalUrl: $externalUrl,
            rawPayload: json_encode(['error' => $error], JSON_UNESCAPED_UNICODE) ?: '{}',
            entities: [],
            errorMessage: $error,
        );
    }
}
