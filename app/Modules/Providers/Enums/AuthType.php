<?php

declare(strict_types=1);

namespace App\Modules\Providers\Enums;

enum AuthType: string
{
    case None = 'none';
    case ApiKeyHeader = 'api_key_header';
    case BearerToken = 'bearer_token';
    case QueryParam = 'query_param';
    case BasicAuth = 'basic_auth';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Sin autenticación',
            self::ApiKeyHeader => 'API Key en Cabecera',
            self::BearerToken => 'Bearer Token',
            self::QueryParam => 'Parámetro en URL',
            self::BasicAuth => 'Basic Auth',
        };
    }
}
