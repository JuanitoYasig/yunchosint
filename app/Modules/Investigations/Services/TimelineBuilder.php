<?php

declare(strict_types=1);

namespace App\Modules\Investigations\Services;

use App\Modules\Investigations\Models\Investigation;
use Carbon\Carbon;
use Throwable;

/**
 * Extracts and sorts real chronological OSINT events across all candidates and sources
 * (published dates, RDAP events, Wayback captures, Archive.org years, SCVS constitution dates).
 */
class TimelineBuilder
{
    /**
     * @return list<array{
     *     sort_key: string,
     *     date_label: string,
     *     title: string,
     *     detail: string,
     *     category: string,
     *     color: string,
     *     source: string,
     *     entity_name: string,
     *     candidate_id: ?int,
     *     url: ?string
     * }>
     */
    public function build(Investigation $investigation): array
    {
        $events = [];

        if ($investigation->created_at) {
            $events[] = [
                'sort_key' => $investigation->created_at->format('Y-m-d H:i:s'),
                'date_label' => $investigation->created_at->format('Y-m-d H:i'),
                'title' => 'Inicio de investigación',
                'detail' => $investigation->title,
                'category' => 'case',
                'color' => 'cyan',
                'source' => 'yunchosint',
                'entity_name' => $investigation->code,
                'candidate_id' => null,
                'url' => null,
            ];
        }

        foreach ((array) ($investigation->manual_clues ?? []) as $clue) {
            $at = $this->parseDate((string) ($clue['added_at'] ?? ''));
            if (! $at) {
                continue;
            }
            $events[] = [
                'sort_key' => $at->format('Y-m-d H:i:s'),
                'date_label' => $at->format('Y-m-d H:i'),
                'title' => 'Pista manual agregada ('.($clue['type'] ?? 'dato').')',
                'detail' => trim((string) ($clue['value'] ?? '').(isset($clue['note']) && $clue['note'] !== '' ? ' — '.$clue['note'] : '')),
                'category' => 'manual',
                'color' => 'violet',
                'source' => 'Analista',
                'entity_name' => $investigation->code,
                'candidate_id' => null,
                'url' => null,
            ];
        }

        $dateAttrMap = [
            'published_date' => ['label' => 'Publicación web', 'color' => 'emerald', 'category' => 'web'],
            'date' => ['label' => 'Fecha de noticia/registro', 'color' => 'emerald', 'category' => 'web'],
            'constitution_date' => ['label' => 'Constitución de empresa (SCVS)', 'color' => 'amber', 'category' => 'official'],
            'rdap_registration' => ['label' => 'Registro de dominio (RDAP)', 'color' => 'sky', 'category' => 'domain'],
            'rdap_last changed' => ['label' => 'Último cambio DNS/RDAP', 'color' => 'sky', 'category' => 'domain'],
            'rdap_expiration' => ['label' => 'Expiración de dominio (RDAP)', 'color' => 'red', 'category' => 'domain'],
            'year' => ['label' => 'Archivo histórico (Archive.org)', 'color' => 'amber', 'category' => 'archive'],
        ];

        $seen = [];

        foreach ($investigation->candidates as $candidate) {
            $entity = $candidate->entity;

            foreach ($entity->attributesList as $attr) {
                $key = strtolower($attr->attr_key);
                if (! isset($dateAttrMap[$key])) {
                    continue;
                }
                $parsed = $this->parseDate($attr->attr_value);
                if (! $parsed) {
                    continue;
                }
                $meta = $dateAttrMap[$key];
                $dedupKey = $meta['category'].'|'.$parsed->format('Y-m-d').'|'.$entity->id;
                if (isset($seen[$dedupKey])) {
                    continue;
                }
                $seen[$dedupKey] = true;

                $events[] = [
                    'sort_key' => $parsed->format('Y-m-d H:i:s'),
                    'date_label' => $key === 'year' ? $parsed->format('Y') : $parsed->format('Y-m-d'),
                    'title' => $meta['label'],
                    'detail' => $entity->canonical_name,
                    'category' => $meta['category'],
                    'color' => $meta['color'],
                    'source' => $attr->rawEvidence->source_name ?? 'OSINT',
                    'entity_name' => $entity->canonical_name,
                    'candidate_id' => $candidate->id,
                    'url' => $entity->links->first()?->url,
                ];
            }

            // Wayback Machine snapshots parsed from URL timestamp /web/YYYYMMDDhhmmss/
            foreach ($entity->links->where('platform', 'Wayback Machine') as $link) {
                if (preg_match('#/web/(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})/#', $link->url, $m)) {
                    $dateStr = "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}:{$m[6]}";
                    $parsed = $this->parseDate($dateStr);
                    if (! $parsed) {
                        continue;
                    }
                    $events[] = [
                        'sort_key' => $parsed->format('Y-m-d H:i:s'),
                        'date_label' => $parsed->format('Y-m-d'),
                        'title' => 'Captura Wayback Machine',
                        'detail' => $link->title ?: $link->url,
                        'category' => 'archive',
                        'color' => 'zinc',
                        'source' => 'Wayback Machine',
                        'entity_name' => $entity->canonical_name,
                        'candidate_id' => $candidate->id,
                        'url' => $link->url,
                    ];
                }
            }
        }

        usort($events, fn (array $a, array $b): int => strcmp($b['sort_key'], $a['sort_key']));

        return array_slice($events, 0, 50);
    }

    private function parseDate(string $value): ?Carbon
    {
        $clean = trim($value);
        if ($clean === '') {
            return null;
        }

        try {
            if (preg_match('/^\d{4}$/', $clean)) {
                return Carbon::create((int) $clean, 1, 1, 0, 0, 0);
            }

            return Carbon::parse($clean);
        } catch (Throwable) {
            return null;
        }
    }
}
