<?php

declare(strict_types=1);

namespace App\Modules\Connectors\Services;

use App\Modules\Investigations\Models\Investigation;
use App\Modules\Providers\Services\UrlSafetyValidator;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Verifies live HTTP status of entity links (SSRF-guarded, polite HEAD with GET fallback).
 * Updates http_status & last_checked_at so dead URLs surface a 1-click Wayback Machine rescue link.
 */
class LinkCheckerService
{
    public function __construct(private readonly UrlSafetyValidator $urlValidator) {}

    /**
     * @return array{checked: int, alive: int, redirects: int, dead: int}
     */
    public function checkForInvestigation(Investigation $investigation, int $maxLinks = 20): array
    {
        $investigation->loadMissing('candidates.entity.links');

        $links = $investigation->candidates
            ->flatMap(fn ($c) => $c->entity->links)
            ->reject(fn ($l): bool => $l->is_manual_verification || $l->category === 'assisted_portal')
            ->unique('url_hash')
            ->take($maxLinks)
            ->values();

        $alive = 0;
        $redirects = 0;
        $dead = 0;
        $checked = 0;

        foreach ($links as $link) {
            if (! $this->urlValidator->isSafe($link->url, false)) {
                continue;
            }

            $status = 0;
            try {
                $http = Http::timeout(5)
                    ->withoutRedirecting()
                    ->withHeaders(['User-Agent' => (string) config('yunchosint.http.user_agent')]);

                $res = $http->head($link->url);
                $status = $res->status();

                // Some servers reject HEAD with 405/403 — retry once with lightweight GET
                if (in_array($status, [405, 403], true)) {
                    $status = $http->get($link->url)->status();
                }
            } catch (Throwable) {
                $status = 0;
            }

            $link->forceFill([
                'http_status' => $status,
                'last_checked_at' => now(),
            ])->save();

            $checked++;
            if ($status >= 200 && $status < 300) {
                $alive++;
            } elseif ($status >= 300 && $status < 400) {
                $redirects++;
            } else {
                $dead++;
            }
        }

        return [
            'checked' => $checked,
            'alive' => $alive,
            'redirects' => $redirects,
            'dead' => $dead,
        ];
    }
}
