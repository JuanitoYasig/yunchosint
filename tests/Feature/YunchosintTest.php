<?php

declare(strict_types=1);

use App\Livewire\Catalog\OpenCompaniesCatalog;
use App\Livewire\Investigations\InvestigationShow;
use App\Livewire\Providers\ProviderManager;
use App\Models\User;
use App\Modules\AI\Models\AiUsageLog;
use App\Modules\AI\Services\McpContextCompactor;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Connectors\Adapters\DomainSecurityAuditAdapter;
use App\Modules\Connectors\Adapters\PhoneIntelAdapter;
use App\Modules\Connectors\Adapters\ScvsCompaniesAdapter;
use App\Modules\Connectors\Adapters\SocialDorkDiscoveryAdapter;
use App\Modules\Connectors\Adapters\WebSearchApiAdapter;
use App\Modules\Connectors\DTOs\ConnectorRequest;
use App\Modules\Connectors\Services\FirecrawlScrapeService;
use App\Modules\Connectors\Services\LinkCheckerService;
use App\Modules\Entities\Models\Entity;
use App\Modules\Entities\Models\EntityAttribute;
use App\Modules\Entities\Models\EntityIdentifier;
use App\Modules\Entities\Models\EntityLink;
use App\Modules\Entities\Models\EntityRelationship;
use App\Modules\Investigations\Actions\CreateInvestigationAction;
use App\Modules\Investigations\Models\Investigation;
use App\Modules\Investigations\Models\InvestigationCandidate;
use App\Modules\Investigations\Services\ExifMetadataExtractor;
use App\Modules\Investigations\Services\TimelineBuilder;
use App\Modules\OpenData\Models\OpenCompany;
use App\Modules\OpenData\Models\RegionalStat;
use App\Modules\OpenData\Services\OpenCompaniesCsvImporter;
use App\Modules\Providers\Models\ApiProvider;
use App\Modules\Providers\Services\UrlSafetyValidator;
use App\Modules\Reporting\Actions\ExportCsvAction;
use App\Modules\Reporting\Actions\ExportJsonAction;
use App\Modules\Reporting\Actions\ExportPdfAction;
use App\Modules\Reporting\Actions\ExportStixAction;
use App\Modules\Scoring\Services\DomainReputationScorer;
use App\Modules\Scoring\Services\EcuadorIdValidator;
use App\Modules\Scoring\Services\EntityResolutionService;
use App\Modules\Scoring\Services\RelationExtractorService;
use App\Modules\Scoring\Services\SnippetIntelExtractor;
use Database\Seeders\ApiProviderSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('ecuador id validator generates and validates modulo 10 cedulas', function () {
    $validator = app(EcuadorIdValidator::class);

    $ced = $validator->generateSyntheticCedula(23, 230418);
    expect($validator->isValidCedula($ced))->toBeTrue();
    expect($validator->isValidRuc($ced.'001'))->toBeTrue();
    expect($validator->isValidCedula('1234567890'))->toBeFalse();
});

test('ssrf validator blocks private and metadata hosts unless explicitly allowed', function () {
    $validator = app(UrlSafetyValidator::class);

    expect($validator->isSafe('https://crt.sh'))->toBeTrue();
    expect($validator->isSafe('http://169.254.169.254/latest/meta-data'))->toBeFalse();
    expect($validator->isSafe('http://169.254.169.254/latest/meta-data', true))->toBeFalse();
    expect($validator->isSafe('http://192.168.1.1'))->toBeFalse();
    expect($validator->isSafe('http://localhost:8080', false))->toBeFalse();
    expect($validator->isSafe('http://localhost:8080', true))->toBeTrue();
});

test('api provider encrypts secrets and hides them from serialization', function () {
    $this->seed(ApiProviderSeeder::class);

    $gemini = ApiProvider::where('slug', 'gemini_ai')->firstOrFail();
    $gemini->update(['api_key' => 'AIzaSyFakePortfolioSecretKey12345']);

    expect($gemini->fresh()->api_key)->toBe('AIzaSyFakePortfolioSecretKey12345');
    expect($gemini->fresh()->toArray())->not->toHaveKey('api_key');
    expect($gemini->fresh()->maskedApiKey())->toContain('AIza')->toContain('2345');
});

test('provider manager allows adding custom api and audits secret reveal', function () {
    $this->seed(ApiProviderSeeder::class);

    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->ensureWorkspace();
    $this->actingAs($user);

    Livewire::test(ProviderManager::class)
        ->call('openCreate')
        ->set('name', 'Custom OSINT API')
        ->set('slug', 'custom_osint_api')
        ->set('base_url', 'https://api.example.com')
        ->set('api_key', 'secret-token-987654')
        ->set('requires_key', true)
        ->call('save')
        ->assertHasNoErrors();

    $provider = ApiProvider::where('slug', 'custom_osint_api')->firstOrFail();
    expect($provider->api_key)->toBe('secret-token-987654');

    Livewire::test(ProviderManager::class)
        ->call('openEdit', $provider->id)
        ->call('toggleRevealApiKey')
        ->assertSet('api_key', 'secret-token-987654');

    expect(AuditLog::where('action', 'provider.secret_revealed')->exists())->toBeTrue();
});

test('phone intel and social dork discovery generate verifiable real lookup links', function () {
    $this->seed(ApiProviderSeeder::class);

    $phoneProvider = ApiProvider::where('slug', 'phone_intel')->firstOrFail();
    $phoneReq = new ConnectorRequest('0978751238', '0978751238', 'person', ['phones' => ['0978751238']]);
    $phoneRes = app(PhoneIntelAdapter::class)->query($phoneProvider, $phoneReq);

    expect($phoneRes->success)->toBeTrue();
    expect($phoneRes->entities)->toHaveCount(1);
    $urls = collect($phoneRes->entities[0]->links)->pluck('url')->implode(' ');
    expect($urls)->toContain('truecaller.com/es-la/search/ec/');
    expect($urls)->toContain('wa.me/593');
    expect($urls)->toContain('yandex.com/search');

    $socialProvider = ApiProvider::where('slug', 'social_discovery')->firstOrFail();
    $socialReq = new ConnectorRequest('Juana Montenegro Santo Domingo', 'Juana Montenegro', 'person', [
        'names' => ['Juana Montenegro'],
        'locations' => ['Santo Domingo'],
        'license_plates' => ['PBA1234'],
    ]);
    $socialRes = app(SocialDorkDiscoveryAdapter::class)->query($socialProvider, $socialReq);
    $socialUrls = collect($socialRes->entities[0]->links)->pluck('url')->implode(' ');
    expect($socialUrls)->toContain('yandex.com/images');
    expect($socialUrls)->toContain('tiktok.com/search');
    expect($socialUrls)->toContain('instagram.com');
    expect($socialUrls)->toContain('facebook.com');
    expect($socialUrls)->toContain('PBA1234');
});

test('investigation ranks candidates, renders svg graph directly, opens detail modal, and exports safely', function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);

    // Sandbox is disabled by default so real searches stay clean
    expect(ApiProvider::where('slug', 'sandbox_ecuador')->firstOrFail()->is_active)->toBeFalse();
    expect(ApiProvider::where('slug', 'gemini_ai')->firstOrFail()->config['model'])->toBe('gemini-3.5-flash-lite');

    $admin = User::where('email', 'admin@yunchosint.test')->firstOrFail();

    // Turn off external network connectors for deterministic local test, keep internal ones
    ApiProvider::whereNotIn('slug', ['phone_intel', 'social_discovery', 'portal_sri'])->update(['is_active' => false]);

    $investigation = app(CreateInvestigationAction::class)->execute(
        user: $admin,
        title: 'Test real pipeline',
        rawInput: 'Carlos Yasig Santo Domingo 0978751238',
        targetType: 'person',
        purpose: 'security_audit',
        runSync: true,
    );

    expect($investigation->candidates()->count())->toBeGreaterThanOrEqual(2);
    $top = $investigation->candidates()->first();
    $second = $investigation->candidates()->skip(1)->first();
    expect($top->match_score)->toBeGreaterThanOrEqual($second->match_score);
    expect($top->score_breakdown)->toHaveKey('factors');

    // Attach a fake secret to verify exports never leak it
    ApiProvider::where('slug', 'gemini_ai')->update(['api_key' => 'SUPER-SECRET-NEVER-EXPORT']);

    $jsonExport = app(ExportJsonAction::class)->execute($investigation, $admin->id);
    $jsonContent = Storage::disk('local')->get($jsonExport->file_path);
    expect($jsonContent)->toContain('"schema_version": "1.1"');
    expect($jsonContent)->toContain('"executive_overview"');
    expect($jsonContent)->toContain('"technical_annex"');
    expect($jsonContent)->not->toContain('SUPER-SECRET-NEVER-EXPORT');

    $pdfExport = app(ExportPdfAction::class)->execute($investigation, $admin->id);
    expect(Storage::disk('local')->exists($pdfExport->file_path))->toBeTrue();
    expect($pdfExport->file_size_bytes)->toBeGreaterThan(500);

    // Other workspace cannot access investigation
    $otherUser = User::factory()->create(['email_verified_at' => now()]);
    $otherUser->ensureWorkspace();
    $this->actingAs($otherUser)
        ->get(route('investigations.show', $investigation))
        ->assertForbidden();

    // Owner sees SVG graph elements directly rendered (not inside <template x-for>) and can open deep-dive modal
    $this->actingAs($admin);
    Livewire::test(InvestigationShow::class, ['investigation' => $investigation])
        ->assertSee($investigation->code)
        ->call('openCandidateModal', $top->id)
        ->assertSee('Desglose completo del KPI')
        ->set('modalNotes', 'Verificado manualmente')
        ->call('saveCandidateNotes')
        ->call('closeCandidateModal')
        ->set('activeTab', 'graph')
        ->assertSee('Mapa interactivo de entidades, relaciones y fuentes')
        ->assertSee('<circle', false);
});

test('scvs csv importer handles semicolon delimiter with bom and powers local adapter', function () {
    $this->seed(ApiProviderSeeder::class);

    $csvPath = tempnam(sys_get_temp_dir(), 'scvs_');
    file_put_contents(
        $csvPath,
        "\xEF\xBB\xBFruc;expediente;razon_social;tipo;situacion_legal;provincia;canton;ciiu\n"
        ."1799988877001;445512;Seguridad Cibernética Andina S.A.S.;SAS;ACTIVA;PICHINCHA;QUITO;J6202 - Ciberseguridad\n"
        ."bad_row;1;Sin Nombre;;;;;\n"
    );

    try {
        $importer = app(OpenCompaniesCsvImporter::class);
        $stats = $importer->importFromPath($csvPath, 'Test SCVS CSV');
    } finally {
        @unlink($csvPath);
    }

    expect($stats['imported'])->toBe(1);
    expect($stats['skipped'])->toBe(1);
    expect($stats['delimiter'])->toBe(';');

    $provider = ApiProvider::where('slug', 'scvs_companies')->firstOrFail();
    $request = new ConnectorRequest('Seguridad Cibernética', 'Seguridad Cibernética', 'company', ['names' => ['Seguridad Cibernética']]);
    $result = app(ScvsCompaniesAdapter::class)->query($provider, $request);

    expect($result->success)->toBeTrue();
    expect($result->entities)->toHaveCount(1);
    expect($result->entities[0]->canonicalName)->toBe('Seguridad Cibernética Andina S.A.S.');
});

test('catalog livewire page loads sample companies and filters results', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->ensureWorkspace();
    $this->actingAs($user);

    Livewire::test(OpenCompaniesCatalog::class)
        ->call('loadSampleData')
        ->set('search', 'Tsáchila')
        ->assertSee('Tsáchila Tech Solutions S.A.S.')
        ->assertDontSee('Manabí Energía Solar S.A.');

    expect(OpenCompany::count())->toBe(8);
});

test('mcp context compactor reduces token payload and dashboard displays ai quota percentage', function () {
    $compactor = app(McpContextCompactor::class);
    $result = $compactor->compactCandidates([
        [
            'rank' => 1,
            'name' => 'Juan Carlos Ejemplo',
            'type' => 'person',
            'score' => 84.5,
            'sources' => ['Wikipedia ES', 'GitHub Public API'],
            'factors' => ['Coincidencia exacta de nombre', 'Ubicación coincidente: Santo Domingo'],
        ],
    ]);

    expect($result['compact_tokens'])->toBeLessThan($result['raw_tokens']);
    expect($result['saved_tokens'])->toBeGreaterThan(0);

    $this->seed(ApiProviderSeeder::class);
    $user = User::factory()->create(['email_verified_at' => now()]);
    $workspace = $user->ensureWorkspace();

    AiUsageLog::create([
        'workspace_id' => $workspace->id,
        'provider_slug' => 'gemini_ai',
        'model' => 'gemini-3.5-flash-lite',
        'operation' => 'plan',
        'prompt_tokens' => 250,
        'completion_tokens' => 150,
        'total_tokens' => 400,
        'compacted_saved_tokens' => 180,
        'http_status' => 200,
        'duration_ms' => 620,
        'created_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Consumo y Tope Diario de IA')
        ->assertSee('400')
        ->assertSee('180');
});

test('firecrawl v2 and serper adapters parse real web, social, knowledge graph and image payloads', function () {
    $this->seed(ApiProviderSeeder::class);

    Http::fake([
        'https://api.firecrawl.dev/v2/search' => Http::response([
            'success' => true,
            'data' => [
                'web' => [
                    [
                        'url' => 'https://example.ec/perfil',
                        'title' => 'Perfil público en Ecuador',
                        'description' => 'Texto limpio ![foto](https://example.ec/img.jpg)',
                        'position' => 1,
                    ],
                ],
                'images' => [
                    ['imageUrl' => 'https://example.ec/galeria.png', 'title' => 'Foto galería'],
                ],
            ],
        ], 200),
        'https://api.firecrawl.dev/v2/scrape' => Http::response([
            'success' => true,
            'data' => [
                'markdown' => "Contacto público: hola@ejemplo.ec\nTeléfono: 099 123 4567",
            ],
        ], 200),
        'https://google.serper.dev/search' => Http::response([
            'knowledgeGraph' => [
                'title' => 'Entidad Verificada EC',
                'type' => 'Organización',
                'description' => 'Descripción pública verificada.',
                'imageUrl' => 'https://example.ec/kg.jpg',
            ],
            'organic' => [
                [
                    'title' => 'Perfil Facebook',
                    'link' => 'https://facebook.com/entidad.ec',
                    'snippet' => 'Página pública en Santo Domingo.',
                ],
            ],
        ], 200),
        'https://google.serper.dev/images' => Http::response([
            'images' => [
                [
                    'title' => 'Foto pública',
                    'imageUrl' => 'https://example.ec/photo.jpg',
                    'source' => 'example.ec',
                    'link' => 'https://example.ec/post',
                ],
            ],
        ], 200),
    ]);

    $fc = ApiProvider::where('slug', 'firecrawl_search')->firstOrFail();
    $fc->update(['api_key' => 'fc-test-key', 'is_active' => true]);
    $req = new ConnectorRequest('Entidad EC Santo Domingo', 'Entidad EC', 'person', ['names' => ['Entidad EC'], 'locations' => ['Santo Domingo']]);
    $fcRes = app(WebSearchApiAdapter::class)->query($fc, $req);

    expect($fcRes->success)->toBeTrue();
    expect($fcRes->entities)->toHaveCount(2);

    $user = User::factory()->create(['email_verified_at' => now()]);
    $ws = $user->ensureWorkspace();
    $scrape = app(FirecrawlScrapeService::class)->scrape('https://example.ec/perfil', $ws->id);
    expect($scrape['ok'])->toBeTrue();
    expect($scrape['emails'])->toContain('hola@ejemplo.ec');
    expect($scrape['phones'])->toContain('099 123 4567');

    // Second scrape should hit cache
    $scrapeCached = app(FirecrawlScrapeService::class)->scrape('https://example.ec/perfil', $ws->id);
    expect($scrapeCached['cached'])->toBeTrue();

    $sp = ApiProvider::where('slug', 'serper_search')->firstOrFail();
    $sp->update(['api_key' => 'sp-test-key', 'is_active' => true]);
    $spRes = app(WebSearchApiAdapter::class)->query($sp, $req);
    expect($spRes->success)->toBeTrue();
    expect(count($spRes->entities))->toBeGreaterThanOrEqual(3);
});

test('snippet intel extractor detects parallel clues and exports exclude dismissed candidates', function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);

    $extractor = app(SnippetIntelExtractor::class);
    $validCed = app(EcuadorIdValidator::class)->generateSyntheticCedula(17, 456789);
    $intel = $extractor->extract("Contacto demo@correo.ec tel 099 555 1234 placa PBA-1234 id {$validCed}");

    $types = collect($intel['identifiers'])->pluck('type')->all();
    expect($types)->toContain('email', 'phone', 'placa', 'cedula');
    expect(collect($intel['links'])->pluck('platform')->all())->toContain('Truecaller EC', 'WhatsApp', 'ANT Citaciones', 'SENESCYT / SNIESE');

    // Verify Exa & Tavily adapters parse cleanly
    Http::fake([
        'https://api.exa.ai/search' => Http::response([
            'results' => [
                [
                    'title' => 'Resultado Exa EC',
                    'url' => 'https://example.ec/exa-item',
                    'publishedDate' => '2026-10-01T00:00:00Z',
                    'highlights' => ['Tel público 098 765 4321 en Santo Domingo'],
                ],
            ],
        ], 200),
        'https://api.tavily.com/search' => Http::response([
            'results' => [
                [
                    'title' => 'Resultado Tavily EC',
                    'url' => 'https://example.ec/tavily-item',
                    'content' => 'Correo contacto@empresa.ec',
                    'score' => 0.91,
                ],
            ],
            'images' => ['https://example.ec/tav-photo.jpg'],
        ], 200),
    ]);

    $exa = ApiProvider::where('slug', 'exa_search')->firstOrFail();
    $exa->update(['api_key' => 'exa-test', 'is_active' => true]);
    $req = new ConnectorRequest('Prueba EC', 'Prueba EC', 'person', ['names' => ['Prueba EC'], 'locations' => ['Santo Domingo']]);
    $exaRes = app(WebSearchApiAdapter::class)->query($exa, $req);
    expect($exaRes->success)->toBeTrue();
    expect($exaRes->entities)->toHaveCount(1);
    expect(collect($exaRes->entities[0]->identifiers)->pluck('type')->all())->toContain('phone');

    $tav = ApiProvider::where('slug', 'tavily_search')->firstOrFail();
    $tav->update(['api_key' => 'tav-test', 'is_active' => true]);
    $tavRes = app(WebSearchApiAdapter::class)->query($tav, $req);
    expect($tavRes->success)->toBeTrue();
    expect($tavRes->entities)->toHaveCount(2);

    // Dismissed candidate must be excluded from JSON & PDF exports
    $admin = User::where('email', 'admin@yunchosint.test')->firstOrFail();
    ApiProvider::whereNotIn('slug', ['phone_intel', 'social_discovery'])->update(['is_active' => false]);
    $inv = app(CreateInvestigationAction::class)->execute(
        user: $admin,
        title: 'Filtro descartados',
        rawInput: 'Carlos Ejemplo 0987654321',
        targetType: 'person',
        purpose: 'portfolio_demo',
        runSync: true,
    );

    $candidates = $inv->candidates()->get();
    expect($candidates->count())->toBeGreaterThanOrEqual(2);
    $dismissed = $candidates->last();
    $dismissed->update(['analyst_status' => 'dismissed']);
    $dismissedName = $dismissed->entity->canonical_name;

    $jsonExport = app(ExportJsonAction::class)->execute($inv, $admin->id);
    $json = json_decode((string) Storage::disk('local')->get($jsonExport->file_path), true);
    expect($json['executive_overview']['dismissed_excluded_count'])->toBe(1);
    expect(collect($json['executive_overview']['matches'])->pluck('name')->all())->not->toContain($dismissedName);

    $pdfExport = app(ExportPdfAction::class)->execute($inv, $admin->id);
    expect(Storage::disk('local')->exists($pdfExport->file_path))->toBeTrue();
});

test('entity resolution merges duplicate candidates across engines and timeline extracts chronological events', function () {
    $this->seed(DatabaseSeeder::class);
    $admin = User::where('email', 'admin@yunchosint.test')->firstOrFail();
    $workspace = $admin->ensureWorkspace();

    $inv = Investigation::create([
        'workspace_id' => $workspace->id,
        'user_id' => $admin->id,
        'code' => 'INV-2026-MERGE',
        'title' => 'Test Entity Resolution',
        'target_type' => 'person',
        'raw_input' => 'Carlos Perez',
        'purpose' => 'portfolio_demo',
        'parsed_plan' => ['names' => ['Carlos Perez'], 'locations' => [], 'keywords' => []],
        'status' => 'completed',
    ]);

    $e1 = Entity::create([
        'workspace_id' => $workspace->id,
        'type' => 'account',
        'canonical_name' => 'Carlos Perez - LinkedIn (Serper)',
        'normalized_name' => 'carlos perez linkedin serper',
    ]);
    EntityLink::create([
        'entity_id' => $e1->id,
        'category' => 'social_profile',
        'platform' => 'linkedin.com',
        'url' => 'https://www.linkedin.com/in/carlos-perez-ec/?utm_source=serper',
        'url_hash' => hash('sha256', 'https://www.linkedin.com/in/carlos-perez-ec/?utm_source=serper'),
        'title' => 'LinkedIn Carlos',
    ]);
    EntityAttribute::create([
        'entity_id' => $e1->id,
        'attr_key' => 'published_date',
        'attr_value' => '2025-06-15',
    ]);

    $e2 = Entity::create([
        'workspace_id' => $workspace->id,
        'type' => 'account',
        'canonical_name' => 'Perfil LinkedIn Carlos (Exa)',
        'normalized_name' => 'perfil linkedin carlos exa',
    ]);
    EntityLink::create([
        'entity_id' => $e2->id,
        'category' => 'social_profile',
        'platform' => 'linkedin.com',
        'url' => 'https://linkedin.com/in/carlos-perez-ec/',
        'url_hash' => hash('sha256', 'https://linkedin.com/in/carlos-perez-ec/'),
        'title' => 'LinkedIn Carlos Exa',
    ]);
    EntityAttribute::create([
        'entity_id' => $e2->id,
        'attr_key' => 'city',
        'attr_value' => 'Santo Domingo',
    ]);

    InvestigationCandidate::create(['investigation_id' => $inv->id, 'entity_id' => $e1->id, 'match_score' => 25, 'rank_position' => 1]);
    InvestigationCandidate::create(['investigation_id' => $inv->id, 'entity_id' => $e2->id, 'match_score' => 20, 'rank_position' => 2]);

    $mergeResult = app(EntityResolutionService::class)->resolve($inv);
    expect($mergeResult['before'])->toBe(2);
    expect($mergeResult['after'])->toBe(1);
    expect($mergeResult['merged_groups'])->toBe(1);

    // Survivor must hold merged city attribute + published_date + merged_count
    $survivor = $inv->candidates()->first();
    expect($survivor->score_breakdown['merged_count'])->toBe(1);
    expect($survivor->entity->attributesList->pluck('attr_key')->all())->toContain('city', 'published_date');

    // Manual clue recalculates KPI live
    $this->actingAs($admin);
    $beforeScore = $survivor->match_score;
    Livewire::test(InvestigationShow::class, ['investigation' => $inv])
        ->set('newClueType', 'location')
        ->set('newClueValue', 'Santo Domingo')
        ->set('newClueNote', 'Confirmado')
        ->call('addManualClue')
        ->assertHasNoErrors();

    expect($survivor->fresh()->match_score)->toBeGreaterThan($beforeScore);

    // Timeline picks up published_date and manual clue
    $events = app(TimelineBuilder::class)->build($inv->fresh()->load('candidates.entity.attributesList.rawEvidence', 'candidates.entity.links'));
    expect(collect($events)->pluck('date_label')->all())->toContain('2025-06-15');

    // 1-click Maltego pivot creates linked child investigation
    ApiProvider::whereNotIn('slug', ['social_discovery'])->update(['is_active' => false]);
    Livewire::test(InvestigationShow::class, ['investigation' => $inv])
        ->call('pivotToInvestigation', 'carlos_ec', 'domain_username', 'USERNAME');

    $child = Investigation::where('parent_investigation_id', $inv->id)->first();
    expect($child)->not->toBeNull();
    expect($child->pivot_clue)->toBe('USERNAME: carlos_ec');
});

test('domain security audit scores headers, files and ip rdap, and stix 2.1 plus csv exports succeed', function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);

    Http::fake([
        'https://seguro.ec' => Http::response('<html>ok</html>', 200, [
            'Strict-Transport-Security' => 'max-age=31536000',
            'Content-Security-Policy' => "default-src 'self'",
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin',
            'Permissions-Policy' => 'camera=()',
        ]),
        'https://seguro.ec/robots.txt' => Http::response("User-agent: *\nDisallow: /admin", 200),
        'https://seguro.ec/.well-known/security.txt' => Http::response('Contact: mailto:sec@seguro.ec', 200),
        'https://rdap.org/ip/*' => Http::response(['name' => 'AS-TEST-EC', 'country' => 'EC', 'handle' => 'NET-1-0-0-0'], 200),
    ]);

    $provider = ApiProvider::where('slug', 'domain_security_audit')->firstOrFail();
    $req = new ConnectorRequest('seguro.ec', 'seguro.ec', 'domain_username', ['domains' => ['seguro.ec']]);
    $res = app(DomainSecurityAuditAdapter::class)->query($provider, $req);

    expect($res->success)->toBeTrue();
    expect($res->entities)->toHaveCount(1);
    $attrMap = collect($res->entities[0]->attributes)->pluck('value', 'key');
    expect($attrMap->get('security_grade'))->toBeIn(['A', 'B', 'C']);
    expect($attrMap->get('file_security_txt'))->toBe('PRESENTE');

    // STIX 2.1 & CSV exports
    $admin = User::where('email', 'admin@yunchosint.test')->firstOrFail();
    $workspace = $admin->ensureWorkspace();
    $inv = Investigation::create([
        'workspace_id' => $workspace->id,
        'user_id' => $admin->id,
        'code' => 'INV-2026-STIX',
        'title' => 'Cyber Audit seguro.ec',
        'target_type' => 'domain_username',
        'raw_input' => 'seguro.ec',
        'purpose' => 'security_audit',
        'status' => 'completed',
    ]);

    $entity = Entity::create([
        'workspace_id' => $workspace->id,
        'type' => 'domain',
        'canonical_name' => 'seguro.ec',
        'normalized_name' => 'seguro.ec',
        'summary' => 'Dominio auditado',
    ]);
    EntityIdentifier::create([
        'entity_id' => $entity->id,
        'type' => 'domain',
        'value_hash' => EntityIdentifier::hashValue('domain', 'seguro.ec'),
        'value_encrypted' => 'seguro.ec',
        'value_masked' => 'seguro.ec',
        'is_verified' => true,
    ]);
    EntityAttribute::create([
        'entity_id' => $entity->id,
        'attr_key' => 'ip_address',
        'attr_value' => '93.184.216.34',
    ]);
    InvestigationCandidate::create([
        'investigation_id' => $inv->id,
        'entity_id' => $entity->id,
        'match_score' => 92,
        'rank_position' => 1,
    ]);

    $stixExport = app(ExportStixAction::class)->execute($inv, $admin->id);
    $stix = json_decode((string) Storage::disk('local')->get($stixExport->file_path), true);
    expect($stix['type'])->toBe('bundle');
    expect(collect($stix['objects'])->pluck('type')->all())->toContain('identity', 'infrastructure', 'domain-name', 'ipv4-addr', 'relationship', 'report');

    $csvExport = app(ExportCsvAction::class)->execute($inv, $admin->id);
    $csvContent = (string) Storage::disk('local')->get($csvExport->file_path);
    expect($csvContent)->toContain('seguro.ec')->toContain('92.0');

    // EXIF extractor gracefully handles plain non-EXIF image
    $exifRes = app(ExifMetadataExtractor::class)->extractFromPath(__FILE__);
    expect($exifRes['available'])->toBeFalse();
});

test('search mode strictly controls paid api dispatch and import-stats cli aggregates cantonal csv', function () {
    $this->seed(DatabaseSeeder::class);
    $admin = User::where('email', 'admin@yunchosint.test')->firstOrFail();

    // Activate all 4 metered search providers with encrypted test keys + 1 free provider
    ApiProvider::whereIn('slug', ['serper_search', 'exa_search', 'firecrawl_search', 'tavily_search'])
        ->get()
        ->each(fn (ApiProvider $p) => $p->update(['is_active' => true, 'api_key' => 'test-key-123']));
    ApiProvider::whereNotIn('slug', ['social_discovery', 'serper_search', 'exa_search', 'firecrawl_search', 'tavily_search'])->update([
        'is_active' => false,
    ]);

    Http::fake(['*' => Http::response(['results' => [], 'organic' => [], 'data' => ['web' => []]], 200)]);

    $quick = app(CreateInvestigationAction::class)->execute($admin, 'Quick', 'Santo Domingo', 'person', 'portfolio_demo', null, true, null, null, 'quick');
    expect($quick->queries()->pluck('provider_slug')->all())->toBe(['social_discovery']);

    $std = app(CreateInvestigationAction::class)->execute($admin, 'Std', 'Santo Domingo', 'person', 'portfolio_demo', null, true, null, null, 'standard');
    $stdSlugs = $std->queries()->pluck('provider_slug')->all();
    expect($stdSlugs)->toContain('serper_search', 'exa_search');
    expect($stdSlugs)->not->toContain('firecrawl_search', 'tavily_search');

    $deep = app(CreateInvestigationAction::class)->execute($admin, 'Deep', 'Santo Domingo', 'person', 'portfolio_demo', null, true, null, null, 'deep');
    expect($deep->queries()->pluck('provider_slug')->all())->toContain('serper_search', 'exa_search', 'firecrawl_search', 'tavily_search');

    // Test streaming CLI importer for MDI/INEC/MSP CSVs
    $csvPath = tempnam(sys_get_temp_dir(), 'stats_');
    file_put_contents(
        $csvPath,
        "\xEF\xBB\xBFprovincia;canton;anio;presunta_infraccion\n"
        ."SANTO DOMINGO DE LOS TSÁCHILAS;SANTO DOMINGO;2024;ROBO\n"
        ."SANTO DOMINGO DE LOS TSÁCHILAS;SANTO DOMINGO;2024;ROBO\n"
        ."PICHINCHA;QUITO;2024;TRANSITO\n"
    );

    try {
        $this->artisan('yunchosint:import-stats', ['file' => $csvPath, '--dataset' => 'mdi_detenidos'])
            ->assertExitCode(0);
    } finally {
        @unlink($csvPath);
    }

    $totalSantoDomingo = RegionalStat::where('dataset', 'mdi_detenidos')
        ->where('canton', 'santo domingo')
        ->where('category', 'total')
        ->value('metric_count');
    expect($totalSantoDomingo)->toBe(2);

    $this->actingAs($admin);
    Livewire::test(InvestigationShow::class, ['investigation' => $quick])
        ->assertSee('Contexto estadístico cantonal')
        ->assertSee('mdi_detenidos');
});

test('all six result polishing features work: reputation, homonyms, compare, link checker, relations, grouping', function () {
    $this->seed(DatabaseSeeder::class);

    // 1. Domain reputation scorer
    $rep = app(DomainReputationScorer::class);
    expect($rep->scoreHost('www.sri.gob.ec')['points'])->toBe(12.0);
    expect($rep->scoreHost('elcomercio.com')['points'])->toBe(10.0);
    expect($rep->scoreHost('linkedin.com')['points'])->toBe(7.0);
    expect($rep->scoreHost('kids.kiddle.co')['points'])->toBe(-12.0);

    $admin = User::where('email', 'admin@yunchosint.test')->firstOrFail();
    $ws = $admin->ensureWorkspace();
    $inv = Investigation::create([
        'workspace_id' => $ws->id,
        'user_id' => $admin->id,
        'code' => 'INV-2026-POLISH',
        'title' => 'Test Polish 6',
        'target_type' => 'person',
        'raw_input' => 'Juan Prueba ESPE Quito',
        'purpose' => 'portfolio_demo',
        'parsed_plan' => ['names' => ['Juan Prueba'], 'locations' => ['Quito'], 'keywords' => []],
        'status' => 'completed',
    ]);

    $e1 = Entity::create([
        'workspace_id' => $ws->id,
        'type' => 'person',
        'canonical_name' => 'Juan Prueba (Prensa EC)',
        'normalized_name' => 'juan prueba prensa ec',
        'summary' => 'Estudiante de la ESPE en Quito. Trabaja en Andes Tech. Esposo de María López.',
    ]);
    $l1 = EntityLink::create([
        'entity_id' => $e1->id,
        'category' => 'news',
        'platform' => 'elcomercio.com',
        'url' => 'https://elcomercio.com/nota-juan',
        'url_hash' => hash('sha256', 'https://elcomercio.com/nota-juan'),
        'title' => 'Nota El Comercio',
    ]);

    $e2 = Entity::create([
        'workspace_id' => $ws->id,
        'type' => 'person',
        'canonical_name' => 'Juan Prueba Kiddle',
        'normalized_name' => 'juan prueba kiddle',
        'summary' => 'Resultado genérico de enciclopedia.',
    ]);
    $l2 = EntityLink::create([
        'entity_id' => $e2->id,
        'category' => 'news',
        'platform' => 'kids.kiddle.co',
        'url' => 'https://kids.kiddle.co/dead-page',
        'url_hash' => hash('sha256', 'https://kids.kiddle.co/dead-page'),
        'title' => 'Página caída',
    ]);

    $c1 = InvestigationCandidate::create(['investigation_id' => $inv->id, 'entity_id' => $e1->id, 'match_score' => 70, 'rank_position' => 1]);
    $c2 = InvestigationCandidate::create(['investigation_id' => $inv->id, 'entity_id' => $e2->id, 'match_score' => 30, 'rank_position' => 2]);

    // 2. Spanish NER Relation Extractor
    $relCount = app(RelationExtractorService::class)->extractForInvestigation($inv);
    expect($relCount)->toBeGreaterThanOrEqual(2);
    expect(EntityRelationship::where('source_entity_id', $e1->id)->pluck('relation_type')->all())
        ->toContain('studied_at', 'works_at', 'relative_declared');

    // 3. Link Checker + Wayback rescue
    Http::fake([
        'https://elcomercio.com/nota-juan' => Http::response('', 200),
        'https://kids.kiddle.co/dead-page' => Http::response('', 404),
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [
                ['content' => ['parts' => [['text' => json_encode([
                    ['id' => $c1->id, 'tag' => 'high', 'reason' => 'Coincide ciudad y universidad'],
                    ['id' => $c2->id, 'tag' => 'noise', 'reason' => 'Agregador genérico'],
                ])]]]],
            ],
            'usageMetadata' => ['promptTokenCount' => 80, 'candidatesTokenCount' => 40, 'totalTokenCount' => 120],
        ], 200),
    ]);

    $checkStats = app(LinkCheckerService::class)->checkForInvestigation($inv);
    expect($checkStats['alive'])->toBe(1);
    expect($checkStats['dead'])->toBe(1);
    expect($l1->fresh()->http_status)->toBe(200);
    expect($l2->fresh()->http_status)->toBe(404);

    // 4. Gemini anti-homonym classifier (MCP compacted)
    $gemini = ApiProvider::where('slug', 'gemini_ai')->firstOrFail();
    $gemini->update(['api_key' => 'fake-gem-key', 'is_active' => true]);

    $this->actingAs($admin);
    Livewire::test(InvestigationShow::class, ['investigation' => $inv])
        ->call('detectHomonyms')
        ->assertSee('Alta afinidad IA')
        ->assertSee('Ruido IA')
        // 5. Compare modal (2 candidates side by side)
        ->call('toggleCompare', $c1->id)
        ->call('toggleCompare', $c2->id)
        ->call('openCompareModal')
        ->assertSee('Comparador lado a lado')
        ->call('closeCompareModal')
        // 6. Group links by domain + Wayback rescue on 404 link
        ->set('activeTab', 'links')
        ->set('linkViewMode', 'grouped')
        ->assertSee('elcomercio.com')
        ->assertSee('kids.kiddle.co')
        ->assertSee('Rescatar en Wayback');

    expect($c1->fresh()->score_breakdown['relevance_tag'])->toBe('high');
    expect($c2->fresh()->score_breakdown['relevance_tag'])->toBe('noise');
});

test('temporary signed share link works read-only without login, excludes dismissed, and rejects unsigned requests', function () {
    $this->seed(DatabaseSeeder::class);
    $admin = User::where('email', 'admin@yunchosint.test')->firstOrFail();
    $ws = $admin->ensureWorkspace();

    $inv = Investigation::create([
        'workspace_id' => $ws->id,
        'user_id' => $admin->id,
        'code' => 'INV-2026-SHARE',
        'title' => 'Caso compartible',
        'target_type' => 'person',
        'raw_input' => 'Publico EC',
        'purpose' => 'portfolio_demo',
        'ai_executive_summary' => 'Resumen seguro compartido.',
        'status' => 'completed',
    ]);

    $eKeep = Entity::create(['workspace_id' => $ws->id, 'type' => 'person', 'canonical_name' => 'Candidato Visible', 'normalized_name' => 'candidato visible']);
    $eDrop = Entity::create(['workspace_id' => $ws->id, 'type' => 'person', 'canonical_name' => 'Candidato Descartado', 'normalized_name' => 'candidato descartado']);
    InvestigationCandidate::create(['investigation_id' => $inv->id, 'entity_id' => $eKeep->id, 'match_score' => 88, 'rank_position' => 1, 'analyst_status' => 'confirmed']);
    InvestigationCandidate::create(['investigation_id' => $inv->id, 'entity_id' => $eDrop->id, 'match_score' => 15, 'rank_position' => 2, 'analyst_status' => 'dismissed']);

    // Unsigned link must be forbidden
    $this->get(route('investigations.shared', $inv))->assertForbidden();

    // Generate temporary signed URL via Livewire
    $this->actingAs($admin);
    $component = Livewire::test(InvestigationShow::class, ['investigation' => $inv])
        ->call('generateShareLink');
    $signedUrl = $component->get('shareUrl');
    expect($signedUrl)->toContain('signature=');

    // Guest can view signed read-only report, sees visible candidate, does NOT see dismissed
    auth()->logout();
    $this->get($signedUrl)
        ->assertOk()
        ->assertSee('Candidato Visible')
        ->assertSee('Resumen seguro compartido.')
        ->assertDontSee('Candidato Descartado');

    expect(AuditLog::where('action', 'investigation.share_link_created')->exists())->toBeTrue();
    expect(AuditLog::where('action', 'investigation.shared_link_viewed')->exists())->toBeTrue();
});

test('owasp hardening: security headers, ssrf bypasses, global provider rbac, url scheme, and csv neutralization', function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);

    // 1. A05: Baseline HTTP security headers present on responses
    $this->get('/')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

    // 2. A10: Hardened SSRF validator blocks non-standard IPs, IPv6-mapped IPv4, CGNAT, and non-HTTP schemes
    $validator = app(UrlSafetyValidator::class);
    expect($validator->isSafe('http://127.0.0.1/'))->toBeFalse();
    expect($validator->isSafe('http://[::1]/'))->toBeFalse();
    expect($validator->isSafe('http://[::ffff:127.0.0.1]/'))->toBeFalse();
    expect($validator->isSafe('http://2130706433/'))->toBeFalse();
    expect($validator->isSafe('http://0x7f000001/'))->toBeFalse();
    expect($validator->isSafe('http://100.64.0.1/'))->toBeFalse();
    expect($validator->isSafe('http://0.0.0.0/'))->toBeFalse();
    expect($validator->isSafe('file:///etc/passwd'))->toBeFalse();
    expect($validator->isSafe('javascript:alert(1)'))->toBeFalse();
    expect($validator->isSafe('https://api.example.com/v1'))->toBeTrue();

    // 3. A01: Non-primary workspace user cannot edit/reveal/toggle global providers (workspace_id IS NULL)
    $admin = User::where('email', 'admin@yunchosint.test')->firstOrFail();
    $gemini = ApiProvider::where('slug', 'gemini_ai')->firstOrFail();
    $gemini->update(['api_key' => 'ADMIN-GLOBAL-SECRET-KEY-999']);

    $otherUser = User::factory()->create(['email_verified_at' => now()]);
    $otherUser->ensureWorkspace();
    $this->actingAs($otherUser);

    Livewire::test(ProviderManager::class)
        ->call('openEdit', $gemini->id)
        ->assertForbidden();

    Livewire::test(ProviderManager::class)
        ->call('toggleActive', $gemini->id)
        ->assertForbidden();

    // Admin (primary workspace owner) still retains full control
    $this->actingAs($admin);
    Livewire::test(ProviderManager::class)
        ->call('openEdit', $gemini->id)
        ->assertSet('editingId', $gemini->id);

    // 4. A03: EntityLink::safeUrl() neutralizes non-http/https schemes and ExportCsvAction neutralizes formulas
    $ws = $admin->ensureWorkspace();
    $inv = Investigation::create([
        'workspace_id' => $ws->id,
        'user_id' => $admin->id,
        'code' => 'INV-2026-SEC01',
        'title' => 'Test seguridad CSV',
        'target_type' => 'person',
        'raw_input' => 'Test',
        'purpose' => 'security_audit',
        'status' => 'completed',
    ]);
    $entity = Entity::create([
        'workspace_id' => $ws->id,
        'type' => 'person',
        'canonical_name' => '=CMD|"/C calc"!A0',
        'normalized_name' => 'cmd calc',
        'summary' => '+SUM(A1:A2)',
    ]);
    $badLink = EntityLink::create([
        'entity_id' => $entity->id,
        'category' => 'official_record',
        'url' => 'javascript:alert(1)',
        'url_hash' => hash('sha256', 'javascript:alert(1)'),
    ]);
    expect($badLink->safeUrl())->toBe('#');

    InvestigationCandidate::create([
        'investigation_id' => $inv->id,
        'entity_id' => $entity->id,
        'match_score' => 50,
        'rank_position' => 1,
        'analyst_status' => 'pending',
        'analyst_notes' => '@HYPERLINK("http://evil.example")',
    ]);

    $csvExport = app(ExportCsvAction::class)->execute($inv, $admin->id);
    $csvContent = Storage::disk('local')->get($csvExport->file_path);
    expect($csvContent)->toContain("'=CMD|");
    expect($csvContent)->toContain("'+SUM(A1:A2)");
    expect($csvContent)->toContain("'@HYPERLINK(");
});
