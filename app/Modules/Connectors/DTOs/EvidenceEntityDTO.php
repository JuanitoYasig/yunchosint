<?php

declare(strict_types=1);

namespace App\Modules\Connectors\DTOs;

class EvidenceEntityDTO
{
    /**
     * @param  list<array{type: string, value: string, verified?: bool}>  $identifiers
     * @param  list<array{key: string, value: string, confidence?: float}>  $attributes
     * @param  list<array{category: string, platform?: string, url: string, title?: string, snippet?: string, http_status?: int, is_manual_verification?: bool}>  $links
     * @param  list<array{related_name: string, related_type: string, relation_type: string, confidence?: float, notes?: string}>  $relationships
     */
    public function __construct(
        public readonly string $type,
        public readonly string $canonicalName,
        public readonly ?string $summary = null,
        public readonly bool $isSynthetic = false,
        public readonly array $identifiers = [],
        public readonly array $attributes = [],
        public readonly array $links = [],
        public readonly array $relationships = [],
    ) {}
}
