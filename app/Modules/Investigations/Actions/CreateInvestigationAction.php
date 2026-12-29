<?php

declare(strict_types=1);

namespace App\Modules\Investigations\Actions;

use App\Models\User;
use App\Modules\AI\Services\GeminiClient;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Connectors\DTOs\ConnectorRequest;
use App\Modules\Connectors\Registry\ConnectorResolver;
use App\Modules\Entities\Models\Entity;
use App\Modules\Entities\Models\EntityAttribute;
use App\Modules\Entities\Models\EntityLink;
use App\Modules\Investigations\Enums\InvestigationStatus;
use App\Modules\Investigations\Enums\InvestigationType;
use App\Modules\Investigations\Jobs\FinalizeInvestigationJob;
use App\Modules\Investigations\Jobs\RunConnectorQueryJob;
use App\Modules\Investigations\Models\Investigation;
use App\Modules\Investigations\Models\InvestigationCandidate;
use App\Modules\Investigations\Models\SearchQuery;
use App\Modules\Investigations\Services\ExifMetadataExtractor;
use App\Modules\Providers\Enums\ProviderCategory;
use App\Modules\Providers\Models\ApiProvider;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;

class CreateInvestigationAction
{
    public function __construct(
        private readonly GeminiClient $geminiClient,
        private readonly ConnectorResolver $connectorResolver,
        private readonly AuditLogger $auditLogger,
        private readonly ExifMetadataExtractor $exifExtractor,
    ) {}

    public function execute(
        User $user,
        string $title,
        string $rawInput,
        string $targetType = 'auto',
        string $purpose = 'portfolio_demo',
        ?string $imagePath = null,
        bool $runSync = false,
        ?int $parentInvestigationId = null,
        ?string $pivotClue = null,
        string $searchMode = 'standard',
    ): Investigation {
        $workspaceId = (int) $user->current_workspace_id;

        $geminiProvider = ApiProvider::visibleToWorkspace($workspaceId)
            ->where('slug', 'gemini_ai')
            ->where('is_active', true)
            ->first();

        // Extract native PHP EXIF & GPS metadata BEFORE calling Gemini (zero API cost)
        $exifData = $imagePath ? $this->exifExtractor->extractFromStorage($imagePath) : null;

        $plan = $this->geminiClient->buildSearchPlan(
            $rawInput,
            $targetType,
            $geminiProvider,
            $imagePath,
            $workspaceId,
            null,
        );
        if ($exifData && $exifData['available']) {
            $plan['exif'] = $exifData;
        }
        $resolvedType = InvestigationType::tryFrom((string) ($plan['target_type'] ?? $targetType))
            ?? InvestigationType::Auto;

        $code = 'INV-'.now()->format('Y').'-'.Str::upper(Str::random(5));

        $resolvedMode = in_array($searchMode, ['quick', 'standard', 'deep'], true) ? $searchMode : 'standard';

        $investigation = Investigation::create([
            'workspace_id' => $workspaceId,
            'user_id' => $user->id,
            'parent_investigation_id' => $parentInvestigationId,
            'code' => $code,
            'title' => trim($title) !== '' ? trim($title) : Str::limit(trim($rawInput), 80),
            'target_type' => $resolvedType,
            'search_mode' => $resolvedMode,
            'raw_input' => trim($rawInput),
            'image_path' => $imagePath,
            'purpose' => $purpose,
            'pivot_clue' => $pivotClue,
            'parsed_plan' => $plan,
            'ai_provider_used' => (string) ($plan['planner'] ?? 'deterministic_fallback'),
            'status' => InvestigationStatus::Running,
            'started_at' => now(),
        ]);

        $this->auditLogger->log('investigation.created', $investigation, [
            'code' => $code,
            'target_type' => $resolvedType->value,
            'purpose' => $purpose,
            'ai_provider' => $investigation->ai_provider_used,
            'exif_gps' => ! empty($exifData['coordinates']),
        ], $workspaceId, $user->id);

        // If uploaded image contains GPS EXIF coordinates, attach immediately for OpenStreetMap rendering
        if ($exifData && ! empty($exifData['coordinates'])) {
            $gpsEntity = Entity::firstOrCreate(
                [
                    'workspace_id' => $workspaceId,
                    'type' => 'domain',
                    'normalized_name' => Entity::normalizeName('GPS EXIF '.$code),
                ],
                [
                    'canonical_name' => 'Coordenadas EXIF — Imagen adjunta',
                    'summary' => 'Ubicación GPS extraída directamente de los metadatos EXIF de la imagen subida (sin usar APIs externas).',
                ]
            );
            EntityAttribute::firstOrCreate(
                ['entity_id' => $gpsEntity->id, 'attr_key' => 'coordinates', 'attr_value' => $exifData['coordinates']],
                ['confidence' => 0.99, 'observed_at' => now()]
            );
            if (! empty($exifData['taken_at'])) {
                EntityAttribute::firstOrCreate(
                    ['entity_id' => $gpsEntity->id, 'attr_key' => 'published_date', 'attr_value' => $exifData['taken_at']],
                    ['confidence' => 0.95, 'observed_at' => now()]
                );
            }
            EntityLink::firstOrCreate(
                ['entity_id' => $gpsEntity->id, 'url_hash' => hash('sha256', 'https://www.openstreetmap.org/?mlat='.$exifData['latitude'].'&mlon='.$exifData['longitude'])],
                [
                    'category' => 'official_record',
                    'platform' => 'EXIF GPS / OSM',
                    'url' => 'https://www.openstreetmap.org/?mlat='.$exifData['latitude'].'&mlon='.$exifData['longitude'].'#map=15/'.$exifData['latitude'].'/'.$exifData['longitude'],
                    'title' => 'Ubicación GPS exacta ('.$exifData['coordinates'].')',
                    'snippet' => 'Extraída nativamente mediante exif_read_data() en PHP.',
                    'http_status' => 200,
                ]
            );
            InvestigationCandidate::firstOrCreate(
                ['investigation_id' => $investigation->id, 'entity_id' => $gpsEntity->id],
                ['match_score' => 95, 'rank_position' => 1]
            );
        }

        $this->dispatchQueries($investigation, $runSync);

        return $investigation;
    }

    public function dispatchQueries(Investigation $investigation, bool $runSync = false): void
    {
        $plan = (array) ($investigation->parsed_plan ?? []);
        $primaryTerm = (string) ($plan['domains'][0] ?? $plan['usernames'][0] ?? $plan['names'][0] ?? $investigation->raw_input);

        $providers = ApiProvider::visibleToWorkspace($investigation->workspace_id)
            ->active()
            ->where('category', '!=', ProviderCategory::Ai->value)
            ->orderBy('sort_order')
            ->get();

        $request = new ConnectorRequest(
            rawInput: $investigation->raw_input,
            queryText: $primaryTerm,
            targetType: $investigation->target_type->value,
            plan: $plan,
        );

        $jobs = [];

        $mode = $investigation->search_mode ?: 'standard';
        $paidSlugsStandard = ['serper_search', 'exa_search'];
        $paidSlugsDeep = ['firecrawl_search', 'tavily_search'];

        foreach ($providers as $provider) {
            if ($provider->requires_key && ! $provider->isConfigured()) {
                continue;
            }

            // Respect credit-saving search modes
            if ($mode === 'quick' && in_array($provider->slug, [...$paidSlugsStandard, ...$paidSlugsDeep], true)) {
                continue;
            }
            if ($mode === 'standard' && in_array($provider->slug, $paidSlugsDeep, true)) {
                continue;
            }

            $adapter = $this->connectorResolver->resolve($provider);
            if (! $adapter->supports($investigation->target_type->value, $request)) {
                continue;
            }

            $queryText = match ($provider->slug) {
                'crt_sh', 'dns_rdap', 'wayback_cdx', 'urlscan_io' => (string) ($plan['domains'][0] ?? $primaryTerm),
                'username_probe' => (string) ($plan['usernames'][0] ?? $primaryTerm),
                'gravatar_public' => (string) ($plan['emails'][0] ?? $primaryTerm),
                'phone_intel' => (string) ($plan['phones'][0] ?? $primaryTerm),
                'nominatim_geo' => (string) ($plan['locations'][0] ?? $primaryTerm),
                default => $primaryTerm,
            };

            $searchQuery = SearchQuery::create([
                'workspace_id' => $investigation->workspace_id,
                'investigation_id' => $investigation->id,
                'api_provider_id' => $provider->id,
                'provider_slug' => $provider->slug,
                'provider_name' => $provider->name,
                'query_text' => mb_substr($queryText, 0, 490),
                'request_params' => [
                    'target_type' => $investigation->target_type->value,
                    'locations' => $plan['locations'] ?? [],
                    'keywords' => $plan['keywords'] ?? [],
                ],
                'status' => 'pending',
            ]);

            $jobs[] = new RunConnectorQueryJob($investigation->id, $searchQuery->id, $provider->id);
        }

        $investigation->forceFill([
            'status' => InvestigationStatus::Running,
            'total_queries' => count($jobs),
            'completed_queries' => 0,
            'started_at' => now(),
            'completed_at' => null,
        ])->save();

        if (empty($jobs)) {
            FinalizeInvestigationJob::dispatchSync($investigation->id);

            return;
        }

        if ($runSync || config('queue.default') === 'sync') {
            foreach ($jobs as $job) {
                app()->call([$job, 'handle']);
            }
            app()->call([new FinalizeInvestigationJob($investigation->id), 'handle']);

            return;
        }

        $invId = $investigation->id;
        $batch = Bus::batch($jobs)
            ->name('yunchosint:'.$investigation->code)
            ->allowFailures()
            ->finally(function (Batch $batch) use ($invId): void {
                FinalizeInvestigationJob::dispatch($invId);
            })
            ->dispatch();

        $investigation->forceFill(['batch_id' => $batch->id])->save();
    }
}
