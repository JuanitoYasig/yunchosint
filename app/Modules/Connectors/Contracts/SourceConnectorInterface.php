<?php

declare(strict_types=1);

namespace App\Modules\Connectors\Contracts;

use App\Modules\Connectors\DTOs\ConnectorRequest;
use App\Modules\Connectors\DTOs\ConnectorResult;
use App\Modules\Providers\Models\ApiProvider;

interface SourceConnectorInterface
{
    public function supports(string $targetType, ConnectorRequest $request): bool;

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult;
}
