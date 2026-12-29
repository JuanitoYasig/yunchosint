<?php

declare(strict_types=1);

namespace App\Modules\Connectors\DTOs;

class ConnectorRequest
{
    /**
     * @param  array<string, mixed>  $plan
     */
    public function __construct(
        public readonly string $rawInput,
        public readonly string $queryText,
        public readonly string $targetType,
        public readonly array $plan = [],
    ) {}
}
