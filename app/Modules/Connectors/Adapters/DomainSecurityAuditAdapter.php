<?php

declare(strict_types=1);

namespace App\Modules\Connectors\Adapters;

use App\Modules\Connectors\Contracts\SourceConnectorInterface;
use App\Modules\Connectors\DTOs\ConnectorRequest;
use App\Modules\Connectors\DTOs\ConnectorResult;
use App\Modules\Connectors\DTOs\EvidenceEntityDTO;
use App\Modules\Providers\Models\ApiProvider;
use App\Modules\Providers\Services\UrlSafetyValidator;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Passive Cybersecurity Surface Audit for Domains:
 * - Email security posture (MX, SPF, DMARC)
 * - HTTP Security Headers (HSTS, CSP, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy)
 * - Server / X-Powered-By leakage check
 * - robots.txt & /.well-known/security.txt discovery
 * - IP & ASN enrichment via official RDAP (rdap.org/ip/{ip})
 * - Deterministic Security Score (A-F / 0-100)
 */
class DomainSecurityAuditAdapter implements SourceConnectorInterface
{
    public function __construct(private readonly UrlSafetyValidator $urlValidator) {}

    public function supports(string $targetType, ConnectorRequest $request): bool
    {
        return ! empty($request->plan['domains'] ?? []);
    }

    public function query(ApiProvider $provider, ConnectorRequest $request): ConnectorResult
    {
        $domain = (string) (($request->plan['domains'][0] ?? '') ?: $request->queryText);
        $domain = strtolower(trim(preg_replace('#^https?://#', '', $domain) ?? $domain, '/'));
        if ($domain === '' || ! preg_match('/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))+$/', $domain)) {
            return ConnectorResult::failed('No se detectó un dominio válido para auditoría de seguridad.');
        }

        $score = 0;
        $checks = [];
        $attributes = [];
        $identifiers = [['type' => 'domain', 'value' => $domain, 'verified' => true]];
        $links = [];

        // 1. Email security DNS posture (MX, SPF, DMARC)
        $hasSpf = false;
        $hasDmarc = false;
        $hasMx = false;

        try {
            $mx = @dns_get_record($domain, DNS_MX) ?: [];
            $hasMx = ! empty($mx);
            if ($hasMx) {
                $attributes[] = ['key' => 'email_mx_count', 'value' => (string) count($mx), 'confidence' => 0.95];
            }

            $txt = @dns_get_record($domain, DNS_TXT) ?: [];
            foreach ($txt as $rec) {
                $val = strtolower((string) ($rec['txt'] ?? ''));
                if (str_contains($val, 'v=spf1')) {
                    $hasSpf = true;
                    $attributes[] = ['key' => 'spf_record', 'value' => mb_substr((string) $rec['txt'], 0, 200), 'confidence' => 0.98];
                    break;
                }
            }

            $dmarc = @dns_get_record('_dmarc.'.$domain, DNS_TXT) ?: [];
            foreach ($dmarc as $rec) {
                $val = strtolower((string) ($rec['txt'] ?? ''));
                if (str_contains($val, 'v=dmarc1')) {
                    $hasDmarc = true;
                    $attributes[] = ['key' => 'dmarc_record', 'value' => mb_substr((string) $rec['txt'], 0, 200), 'confidence' => 0.98];
                    break;
                }
            }
        } catch (Throwable) {
            // Keep evaluating passive HTTP & IP enrichment
        }

        if ($hasSpf) {
            $score += 12;
            $checks[] = ['name' => 'SPF', 'passed' => true, 'points' => 12];
        } else {
            $checks[] = ['name' => 'SPF', 'passed' => false, 'points' => 0];
        }

        if ($hasDmarc) {
            $score += 13;
            $checks[] = ['name' => 'DMARC', 'passed' => true, 'points' => 13];
        } else {
            $checks[] = ['name' => 'DMARC', 'passed' => false, 'points' => 0];
        }

        // 2. Passive HTTP Security Headers Audit (anti-SSRF guarded)
        $targetUrl = "https://{$domain}";
        $headerResults = [];
        $serverExposed = null;

        try {
            $this->urlValidator->assertSafe($targetUrl, false);
            $response = Http::timeout(min(10, $provider->timeout_seconds))
                ->withoutRedirecting()
                ->withHeaders(['User-Agent' => (string) config('yunchosint.http.user_agent')])
                ->get($targetUrl);

            $headerWeights = [
                'strict-transport-security' => ['label' => 'HSTS', 'points' => 15],
                'content-security-policy' => ['label' => 'CSP', 'points' => 18],
                'x-frame-options' => ['label' => 'X-Frame-Options', 'points' => 10],
                'x-content-type-options' => ['label' => 'X-Content-Type-Options', 'points' => 10],
                'referrer-policy' => ['label' => 'Referrer-Policy', 'points' => 7],
                'permissions-policy' => ['label' => 'Permissions-Policy', 'points' => 5],
            ];

            foreach ($headerWeights as $headerKey => $meta) {
                $val = $response->header($headerKey);
                $present = filled($val);
                $headerResults[$meta['label']] = $present ? mb_substr($val, 0, 120) : 'Ausente';
                $attributes[] = [
                    'key' => 'header_'.str_replace('-', '_', $headerKey),
                    'value' => $present ? mb_substr($val, 0, 120) : 'AUSENTE',
                    'confidence' => 0.98,
                ];
                if ($present) {
                    $score += $meta['points'];
                }
                $checks[] = ['name' => $meta['label'], 'passed' => $present, 'points' => $present ? $meta['points'] : 0];
            }

            $server = $response->header('server');
            $poweredBy = $response->header('x-powered-by');
            if (filled($server)) {
                $serverExposed = $server;
                $attributes[] = ['key' => 'server_header', 'value' => $server, 'confidence' => 0.95];
                if (preg_match('/\d+\.\d+/', $server)) {
                    $score = max(0, $score - 5);
                }
            }
            if (filled($poweredBy)) {
                $attributes[] = ['key' => 'x_powered_by', 'value' => $poweredBy, 'confidence' => 0.95];
                $score = max(0, $score - 5);
            }

            $links[] = [
                'category' => 'domain_asset',
                'platform' => 'HTTPS Audit',
                'url' => $targetUrl,
                'title' => "Sitio principal {$domain} (HTTP {$response->status()})",
                'snippet' => 'Auditoría pasiva de cabeceras de seguridad ejecutada.',
                'http_status' => $response->status(),
            ];
        } catch (Throwable) {
            $checks[] = ['name' => 'HTTPS Reachable', 'passed' => false, 'points' => 0];
        }

        // 3. Standard security files (robots.txt & /.well-known/security.txt)
        foreach (['/robots.txt' => 'robots.txt', '/.well-known/security.txt' => 'security.txt'] as $path => $label) {
            $fileUrl = "https://{$domain}{$path}";
            try {
                if (! $this->urlValidator->isSafe($fileUrl, false)) {
                    continue;
                }
                $res = Http::timeout(5)->withoutRedirecting()->withHeaders(['User-Agent' => (string) config('yunchosint.http.user_agent')])->get($fileUrl);
                $exists = $res->successful() && mb_strlen(trim($res->body())) > 0;
                $attributes[] = ['key' => 'file_'.str_replace('.', '_', $label), 'value' => $exists ? 'PRESENTE' : 'No encontrado', 'confidence' => 0.95];
                if ($exists) {
                    if ($label === 'security.txt') {
                        $score += 10;
                    }
                    $links[] = [
                        'category' => 'domain_asset',
                        'platform' => $label,
                        'url' => $fileUrl,
                        'title' => "{$label} en {$domain}",
                        'snippet' => mb_substr(strip_tags($res->body()), 0, 200),
                        'http_status' => $res->status(),
                    ];
                }
                $checks[] = ['name' => $label, 'passed' => $exists, 'points' => ($exists && $label === 'security.txt') ? 10 : 0];
            } catch (Throwable) {
                $checks[] = ['name' => $label, 'passed' => false, 'points' => 0];
            }
        }

        // 4. IP & ASN Enrichment via official ICANN RDAP (rdap.org/ip/{ip})
        $ipData = null;
        try {
            $resolvedIp = @gethostbyname($domain);
            if ($resolvedIp && $resolvedIp !== $domain && filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                $identifiers[] = ['type' => 'domain', 'value' => $domain, 'verified' => true];
                $attributes[] = ['key' => 'ip_address', 'value' => $resolvedIp, 'confidence' => 0.98];

                $rdapUrl = "https://rdap.org/ip/{$resolvedIp}";
                $rdapRes = Http::timeout(8)->withoutRedirecting()->withHeaders(['Accept' => 'application/rdap+json, application/json'])->get($rdapUrl);
                if ($rdapRes->successful()) {
                    $ipData = $rdapRes->json();
                    $orgName = (string) ($ipData['name'] ?? '');
                    $country = (string) ($ipData['country'] ?? '');
                    $handle = (string) ($ipData['handle'] ?? '');
                    if ($orgName !== '') {
                        $attributes[] = ['key' => 'asn_network', 'value' => $orgName, 'confidence' => 0.92];
                    }
                    if ($country !== '') {
                        $attributes[] = ['key' => 'ip_country', 'value' => $country, 'confidence' => 0.92];
                    }
                    if ($handle !== '') {
                        $attributes[] = ['key' => 'ip_range_handle', 'value' => $handle, 'confidence' => 0.92];
                    }
                    $links[] = [
                        'category' => 'domain_asset',
                        'platform' => 'RDAP IP / ASN',
                        'url' => $rdapUrl,
                        'title' => "RDAP IP {$resolvedIp}".($orgName !== '' ? " ({$orgName})" : ''),
                        'snippet' => trim("Red: {$orgName} · País: {$country} · Rango: {$handle}"),
                        'http_status' => 200,
                    ];
                }
            }
        } catch (Throwable) {
            // Optional enrichment
        }

        $score = max(0, min(100, $score));
        $grade = match (true) {
            $score >= 85 => 'A',
            $score >= 70 => 'B',
            $score >= 55 => 'C',
            $score >= 40 => 'D',
            default => 'F',
        };

        $attributes[] = ['key' => 'security_grade', 'value' => $grade, 'confidence' => 1.0];
        $attributes[] = ['key' => 'security_score', 'value' => $score.'/100', 'confidence' => 1.0];

        $passedCount = count(array_filter($checks, fn ($c): bool => (bool) $c['passed']));
        $entity = new EvidenceEntityDTO(
            type: 'domain',
            canonicalName: $domain,
            summary: "Auditoría pasiva de seguridad: Nota {$grade} ({$score}/100) · {$passedCount}/".count($checks).' controles verificados'
                .($serverExposed ? " · Server expuesto: {$serverExposed}" : '').'.',
            identifiers: $identifiers,
            attributes: $attributes,
            links: $links,
        );

        return new ConnectorResult(
            success: true,
            httpStatus: 200,
            externalUrl: $targetUrl,
            rawPayload: json_encode([
                'domain' => $domain,
                'security_grade' => $grade,
                'security_score' => $score,
                'checks' => $checks,
                'headers' => $headerResults,
                'spf' => $hasSpf,
                'dmarc' => $hasDmarc,
                'mx' => $hasMx,
                'ip_rdap' => $ipData ? ['name' => $ipData['name'] ?? null, 'country' => $ipData['country'] ?? null, 'handle' => $ipData['handle'] ?? null] : null,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}',
            entities: [$entity],
            sourceType: 'open_api',
        );
    }
}
