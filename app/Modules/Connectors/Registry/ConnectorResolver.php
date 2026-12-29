<?php

declare(strict_types=1);

namespace App\Modules\Connectors\Registry;

use App\Modules\Connectors\Adapters\ArchiveOrgAdapter;
use App\Modules\Connectors\Adapters\AssistedLinkAdapter;
use App\Modules\Connectors\Adapters\CrtShAdapter;
use App\Modules\Connectors\Adapters\DnsRdapAdapter;
use App\Modules\Connectors\Adapters\DomainSecurityAuditAdapter;
use App\Modules\Connectors\Adapters\GenericRestAdapter;
use App\Modules\Connectors\Adapters\GitHubAdapter;
use App\Modules\Connectors\Adapters\GravatarAdapter;
use App\Modules\Connectors\Adapters\HackerNewsAdapter;
use App\Modules\Connectors\Adapters\NominatimGeoAdapter;
use App\Modules\Connectors\Adapters\PhoneIntelAdapter;
use App\Modules\Connectors\Adapters\SandboxEcuadorAdapter;
use App\Modules\Connectors\Adapters\ScvsCompaniesAdapter;
use App\Modules\Connectors\Adapters\SercopOcdsAdapter;
use App\Modules\Connectors\Adapters\SocialDorkDiscoveryAdapter;
use App\Modules\Connectors\Adapters\UrlScanAdapter;
use App\Modules\Connectors\Adapters\UsernameProbeAdapter;
use App\Modules\Connectors\Adapters\WaybackAdapter;
use App\Modules\Connectors\Adapters\WebSearchApiAdapter;
use App\Modules\Connectors\Adapters\WikimediaCommonsAdapter;
use App\Modules\Connectors\Adapters\WikipediaEsAdapter;
use App\Modules\Connectors\Contracts\SourceConnectorInterface;
use App\Modules\Providers\Enums\ConnectorType;
use App\Modules\Providers\Models\ApiProvider;

class ConnectorResolver
{
    public function resolve(ApiProvider $provider): SourceConnectorInterface
    {
        return match ($provider->adapter_key) {
            'sandbox_ecuador' => app(SandboxEcuadorAdapter::class),
            'sercop_ocds' => app(SercopOcdsAdapter::class),
            'scvs_companies' => app(ScvsCompaniesAdapter::class),
            'crt_sh' => app(CrtShAdapter::class),
            'dns_rdap' => app(DnsRdapAdapter::class),
            'domain_security_audit' => app(DomainSecurityAuditAdapter::class),
            'wayback_cdx' => app(WaybackAdapter::class),
            'github_public' => app(GitHubAdapter::class),
            'gravatar_public' => app(GravatarAdapter::class),
            'urlscan_io' => app(UrlScanAdapter::class),
            'nominatim_geo' => app(NominatimGeoAdapter::class),
            'username_probe' => app(UsernameProbeAdapter::class),
            'wikipedia_es' => app(WikipediaEsAdapter::class),
            'wikimedia_commons' => app(WikimediaCommonsAdapter::class),
            'archive_org' => app(ArchiveOrgAdapter::class),
            'hn_algolia' => app(HackerNewsAdapter::class),
            'phone_intel' => app(PhoneIntelAdapter::class),
            'social_discovery' => app(SocialDorkDiscoveryAdapter::class),
            'web_search' => app(WebSearchApiAdapter::class),
            'assisted_link' => app(AssistedLinkAdapter::class),
            default => $provider->connector_type === ConnectorType::AssistedLink
                ? app(AssistedLinkAdapter::class)
                : app(GenericRestAdapter::class),
        };
    }
}
