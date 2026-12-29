<?php

declare(strict_types=1);

namespace App\Modules\Scoring\Services;

use App\Modules\Entities\Models\Entity;

/**
 * Prioritizes high-signal Ecuadorian, official, academic, press, and social profile domains
 * while downranking generic aggregators and low-value noise.
 */
class DomainReputationScorer
{
    /** @var list<string> */
    private const ECUADOR_PRESS = [
        'elcomercio.com', 'eluniverso.com', 'expreso.ec', 'primicias.ec',
        'lahora.com.ec', 'ecuavisa.com', 'teleamazonas.com', 'eldiario.ec',
        'extra.ec', 'elmercurio.com.ec', 'telegrafo.com.ec', 'radiopichincha.com',
        'planv.com.ec', 'vistazo.com', 'eltiempo.com.ec',
    ];

    /** @var list<string> */
    private const IDENTITY_PLATFORMS = [
        'linkedin.com', 'github.com', 'gitlab.com', 'facebook.com',
        'instagram.com', 'tiktok.com', 'youtube.com', 'x.com',
        'twitter.com', 'scholar.google.com', 'orcid.org', 'researchgate.net',
        'keybase.io', 'gravatar.com',
    ];

    /** @var list<string> */
    private const NOISE_HOSTS = [
        'kiddle.co', 'pinterest.com', 'pinterest.es', 'fandom.com',
        'tripadvisor.com', 'tripadvisor.es', 'aliexpress.com', 'temu.com',
        'amazon.com', 'mercadolibre.com.ec', 'etsy.com', 'shutterstock.com',
        'dreamstime.com', 'istockphoto.com', 'gettyimages.com', 'alamy.com',
        'vecteezy.com', 'freepik.com',
    ];

    /**
     * Returns the single best reputation signal for an entity's non-manual links.
     *
     * @return array{points: float, label: string, tier: string, host: string}|null
     */
    public function scoreEntity(Entity $entity): ?array
    {
        $entity->loadMissing('links');

        $best = null;
        foreach ($entity->links as $link) {
            if ($link->is_manual_verification || $link->category === 'image') {
                continue;
            }
            $host = strtolower((string) parse_url($link->url, PHP_URL_HOST));
            $host = preg_replace('/^www\./', '', $host) ?? $host;
            if ($host === '') {
                continue;
            }

            $signal = $this->scoreHost($host);
            if ($signal === null) {
                continue;
            }

            if ($best === null || $signal['points'] > $best['points']) {
                $best = $signal;
            }
        }

        return $best;
    }

    /**
     * @return array{points: float, label: string, tier: string, host: string}|null
     */
    public function scoreHost(string $host): ?array
    {
        $clean = strtolower(trim(preg_replace('/^www\./', '', $host) ?? $host));
        if ($clean === '') {
            return null;
        }

        if (str_ends_with($clean, '.gob.ec')) {
            return ['points' => 12.0, 'label' => "Fuente oficial Ecuador ({$clean})", 'tier' => 'official_ec', 'host' => $clean];
        }

        if (str_ends_with($clean, '.edu.ec')) {
            return ['points' => 10.0, 'label' => "Fuente académica Ecuador ({$clean})", 'tier' => 'academic_ec', 'host' => $clean];
        }

        foreach (self::ECUADOR_PRESS as $press) {
            if ($clean === $press || str_ends_with($clean, '.'.$press)) {
                return ['points' => 10.0, 'label' => "Prensa nacional Ecuador ({$clean})", 'tier' => 'press_ec', 'host' => $clean];
            }
        }

        foreach (self::IDENTITY_PLATFORMS as $platform) {
            if ($clean === $platform || str_ends_with($clean, '.'.$platform)) {
                return ['points' => 7.0, 'label' => "Perfil / red relevante ({$clean})", 'tier' => 'identity', 'host' => $clean];
            }
        }

        if (str_ends_with($clean, '.ec')) {
            return ['points' => 6.0, 'label' => "Dominio de Ecuador ({$clean})", 'tier' => 'domain_ec', 'host' => $clean];
        }

        foreach (self::NOISE_HOSTS as $noise) {
            if ($clean === $noise || str_ends_with($clean, '.'.$noise)) {
                return ['points' => -12.0, 'label' => "Agregador / ruido genérico ({$clean})", 'tier' => 'noise', 'host' => $clean];
            }
        }

        return null;
    }
}
