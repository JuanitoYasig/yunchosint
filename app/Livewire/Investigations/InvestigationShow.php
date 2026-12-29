<?php

declare(strict_types=1);

namespace App\Livewire\Investigations;

use App\Modules\AI\Services\GeminiClient;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Connectors\Services\FirecrawlScrapeService;
use App\Modules\Connectors\Services\LinkCheckerService;
use App\Modules\Investigations\Actions\CreateInvestigationAction;
use App\Modules\Investigations\Enums\InvestigationStatus;
use App\Modules\Investigations\Models\Investigation;
use App\Modules\Investigations\Models\InvestigationCandidate;
use App\Modules\Investigations\Services\TimelineBuilder;
use App\Modules\OpenData\Models\RegionalStat;
use App\Modules\Providers\Models\ApiProvider;
use App\Modules\Reporting\Actions\ExportCsvAction;
use App\Modules\Reporting\Actions\ExportJsonAction;
use App\Modules\Reporting\Actions\ExportPdfAction;
use App\Modules\Reporting\Actions\ExportStixAction;
use App\Modules\Scoring\Services\CandidateScoringService;
use App\Modules\Scoring\Services\EntityResolutionService;
use App\Modules\Scoring\Services\RelationExtractorService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Informe de Investigación — yunchosint')]
class InvestigationShow extends Component
{
    public Investigation $investigation;

    public string $activeTab = 'candidates';

    public string $linkCategoryFilter = 'all';

    public string $linkViewMode = 'flat';

    /** @var list<int> */
    public array $selectedForCompare = [];

    public bool $showCompareModal = false;

    public ?string $actionNotice = null;

    public ?string $shareUrl = null;

    // Deep-dive modal state
    public ?int $selectedCandidateId = null;

    public bool $revealModalIdentifiers = false;

    public string $modalNotes = '';

    /** @var array<string, mixed>|null */
    public ?array $scrapeResult = null;

    // Manual clues for live KPI recalculation
    public string $newClueType = 'keyword';

    public string $newClueValue = '';

    public string $newClueNote = '';

    public function mount(Investigation $investigation): void
    {
        $workspaceId = Auth::user()->ensureWorkspace()->id;
        abort_if($investigation->workspace_id !== $workspaceId, 403);
        $this->investigation = $investigation;
    }

    public function openCandidateModal(int $candidateId): void
    {
        $candidate = InvestigationCandidate::where('investigation_id', $this->investigation->id)
            ->findOrFail($candidateId);

        $this->selectedCandidateId = $candidate->id;
        $this->modalNotes = (string) ($candidate->analyst_notes ?? '');
        $this->revealModalIdentifiers = false;
    }

    public function closeCandidateModal(): void
    {
        $this->selectedCandidateId = null;
        $this->revealModalIdentifiers = false;
        $this->scrapeResult = null;
    }

    public function toggleRevealIdentifiers(AuditLogger $auditLogger): void
    {
        $this->revealModalIdentifiers = ! $this->revealModalIdentifiers;
        if ($this->revealModalIdentifiers && $this->selectedCandidateId) {
            $auditLogger->log('candidate.identifiers_revealed', null, [
                'investigation_code' => $this->investigation->code,
                'candidate_id' => $this->selectedCandidateId,
            ], $this->investigation->workspace_id);
        }
    }

    public function scrapeLinkWithFirecrawl(string $url, FirecrawlScrapeService $scraper, AuditLogger $auditLogger): void
    {
        if (! $this->allowRateLimitedAction('firecrawl-scrape', 10)) {
            return;
        }

        $result = $scraper->scrape($url, $this->investigation->workspace_id);
        $this->scrapeResult = ['url' => $url, ...$result];

        $auditLogger->log('firecrawl.scrape', $this->investigation, [
            'url' => $url,
            'ok' => $result['ok'],
            'cached' => $result['cached'],
            'emails_found' => count($result['emails']),
            'phones_found' => count($result['phones']),
        ], $this->investigation->workspace_id);
    }

    public function saveCandidateNotes(AuditLogger $auditLogger): void
    {
        if (! $this->selectedCandidateId) {
            return;
        }
        $candidate = InvestigationCandidate::where('investigation_id', $this->investigation->id)
            ->findOrFail($this->selectedCandidateId);

        $candidate->update(['analyst_notes' => trim($this->modalNotes)]);
        $auditLogger->log('candidate.notes_updated', $candidate, [
            'investigation_code' => $this->investigation->code,
        ], $this->investigation->workspace_id);

        $this->actionNotice = 'Notas del analista guardadas.';
    }

    public function updateCandidateStatus(int $candidateId, string $status, AuditLogger $auditLogger): void
    {
        abort_unless(in_array($status, ['pending', 'confirmed', 'needs_review', 'dismissed'], true), 422);

        $candidate = InvestigationCandidate::where('investigation_id', $this->investigation->id)
            ->findOrFail($candidateId);

        $candidate->update(['analyst_status' => $status]);
        $auditLogger->log('candidate.status_updated', $candidate, [
            'investigation_code' => $this->investigation->code,
            'status' => $status,
        ], $this->investigation->workspace_id);

        $this->actionNotice = 'Estado del candidato actualizado.';
    }

    /**
     * Toggle candidate into the side-by-side comparison tray (max 3).
     */
    public function toggleCompare(int $candidateId): void
    {
        if (in_array($candidateId, $this->selectedForCompare, true)) {
            $this->selectedForCompare = array_values(array_diff($this->selectedForCompare, [$candidateId]));

            return;
        }

        if (count($this->selectedForCompare) >= 3) {
            $this->actionNotice = 'Puedes comparar hasta 3 candidatos al mismo tiempo.';

            return;
        }

        $this->selectedForCompare[] = $candidateId;
    }

    public function openCompareModal(): void
    {
        if (count($this->selectedForCompare) >= 2) {
            $this->showCompareModal = true;
        }
    }

    public function closeCompareModal(): void
    {
        $this->showCompareModal = false;
    }

    public function clearCompare(): void
    {
        $this->selectedForCompare = [];
        $this->showCompareModal = false;
    }

    /**
     * Live HTTP Link Checker (HEAD + GET fallback, anti-SSRF guarded).
     */
    public function checkLinks(LinkCheckerService $checker, AuditLogger $auditLogger): void
    {
        if (! $this->allowRateLimitedAction('check-links', 5)) {
            return;
        }

        $stats = $checker->checkForInvestigation($this->investigation, 20);
        $auditLogger->log('investigation.links_checked', $this->investigation, $stats, $this->investigation->workspace_id);

        $this->actionNotice = "Enlaces verificados ({$stats['checked']}): {$stats['alive']} activos, {$stats['redirects']} redirecciones, {$stats['dead']} caídos/sin respuesta.";
    }

    /**
     * On-demand Spanish NER relation extractor to enrich the Relationship Graph.
     */
    public function extractRelations(RelationExtractorService $extractor, AuditLogger $auditLogger): void
    {
        $created = $extractor->extractForInvestigation($this->investigation);
        $auditLogger->log('investigation.relations_extracted', $this->investigation, ['created' => $created], $this->investigation->workspace_id);

        $this->actionNotice = $created > 0
            ? "Se detectaron {$created} nueva(s) relación(es) automática(s). Revisa la pestaña Grafo de Relaciones."
            : 'No se detectaron nuevas relaciones textuales adicionales.';
    }

    /**
     * Compact MCP Gemini classification: tags each candidate as high / homonym / noise
     * without changing the deterministic KPI percentage.
     */
    public function detectHomonyms(GeminiClient $gemini, AuditLogger $auditLogger): void
    {
        if (! $this->allowRateLimitedAction('detect-homonyms', 10)) {
            return;
        }

        $provider = ApiProvider::visibleToWorkspace($this->investigation->workspace_id)
            ->where('slug', 'gemini_ai')
            ->where('is_active', true)
            ->first();

        if (! $provider || ! $provider->isConfigured()) {
            $this->actionNotice = 'Configura y activa Google Gemini AI en Proveedores y APIs para detectar homónimos.';

            return;
        }

        $this->investigation->loadMissing('candidates.entity.links');
        $items = [];
        foreach ($this->investigation->candidates->take(15) as $cand) {
            $firstUrl = (string) ($cand->entity->links->first()->url ?? '');
            $host = $firstUrl !== '' ? (string) parse_url($firstUrl, PHP_URL_HOST) : '';
            $items[] = [
                'id' => $cand->id,
                'title' => $cand->entity->canonical_name,
                'host' => $host,
                'snippet' => (string) ($cand->entity->summary ?? ''),
            ];
        }

        $labels = $gemini->classifyHomonyms(
            $this->investigation->raw_input,
            $items,
            $provider,
            $this->investigation->workspace_id,
            $this->investigation->id,
        );

        $tagged = 0;
        foreach ($labels as $candId => $meta) {
            $cand = InvestigationCandidate::where('investigation_id', $this->investigation->id)->find($candId);
            if (! $cand) {
                continue;
            }
            $bd = (array) ($cand->score_breakdown ?? []);
            $bd['relevance_tag'] = $meta['tag'];
            $bd['relevance_reason'] = $meta['reason'];
            $cand->forceFill(['score_breakdown' => $bd])->save();
            $tagged++;
        }

        $auditLogger->log('investigation.homonyms_checked', $this->investigation, ['tagged' => $tagged], $this->investigation->workspace_id);

        $this->actionNotice = $tagged > 0
            ? "Clasificación anti-homónimos completada en {$tagged} candidato(s)."
            : 'No se pudo obtener respuesta de clasificación en este momento.';
    }

    /**
     * Entity Resolution 2.0 on-demand trigger: merges duplicates and recalculates KPI scores.
     */
    public function mergeDuplicates(
        EntityResolutionService $resolver,
        CandidateScoringService $scorer,
        AuditLogger $auditLogger,
    ): void {
        $result = $resolver->resolve($this->investigation);
        $this->recalculateScores($scorer);

        $auditLogger->log('investigation.entities_merged', $this->investigation, $result, $this->investigation->workspace_id);

        $this->actionNotice = $result['merged_groups'] > 0
            ? "Fusión completada: {$result['merged_groups']} grupo(s) consolidado(s) ({$result['before']} → {$result['after']} resultados) y KPI recalculado."
            : "No se detectaron duplicados adicionales para fusionar ({$result['after']} resultados únicos).";
    }

    /**
     * Adds a manual clue discovered by the analyst and immediately recalculates all candidate KPIs.
     */
    public function addManualClue(CandidateScoringService $scorer, AuditLogger $auditLogger): void
    {
        $this->validate([
            'newClueType' => ['required', 'in:name,location,age,keyword,phone,email,placa,username,domain'],
            'newClueValue' => ['required', 'string', 'min:2', 'max:160'],
            'newClueNote' => ['nullable', 'string', 'max:200'],
        ]);

        $clues = (array) ($this->investigation->manual_clues ?? []);
        $clue = [
            'type' => $this->newClueType,
            'value' => trim($this->newClueValue),
            'note' => trim($this->newClueNote),
            'added_at' => now()->toIso8601String(),
        ];
        $clues[] = $clue;

        $this->investigation->forceFill(['manual_clues' => $clues])->save();
        $topScore = $this->recalculateScores($scorer);

        $auditLogger->log('investigation.manual_clue_added', $this->investigation, [
            'type' => $clue['type'],
            'value' => $clue['value'],
            'top_score_after' => $topScore,
        ], $this->investigation->workspace_id);

        $this->newClueValue = '';
        $this->newClueNote = '';
        $this->actionNotice = "Pista agregada y KPI recalculado (mejor coincidencia actual: {$topScore}%).";
    }

    public function removeManualClue(int $index, CandidateScoringService $scorer, AuditLogger $auditLogger): void
    {
        $clues = (array) ($this->investigation->manual_clues ?? []);
        if (! isset($clues[$index])) {
            return;
        }
        $removed = $clues[$index];
        array_splice($clues, $index, 1);

        $this->investigation->forceFill(['manual_clues' => $clues])->save();
        $topScore = $this->recalculateScores($scorer);

        $auditLogger->log('investigation.manual_clue_removed', $this->investigation, [
            'type' => $removed['type'] ?? '',
            'top_score_after' => $topScore,
        ], $this->investigation->workspace_id);

        $this->actionNotice = "Pista eliminada y KPI recalculado (mejor coincidencia: {$topScore}%).";
    }

    /**
     * Maltego-style 1-click pivot: launches a linked child investigation from any clue/identifier.
     */
    public function pivotToInvestigation(
        string $value,
        string $targetType,
        string $label,
        CreateInvestigationAction $action,
    ): void {
        $cleanValue = trim($value);
        if ($cleanValue === '') {
            return;
        }

        $allowedType = in_array($targetType, ['auto', 'person', 'company', 'domain_username'], true)
            ? $targetType
            : 'auto';

        $child = $action->execute(
            user: Auth::user(),
            title: "Pivote ({$label}): ".Str::limit($cleanValue, 60),
            rawInput: $cleanValue,
            targetType: $allowedType,
            purpose: $this->investigation->purpose,
            runSync: true,
            parentInvestigationId: $this->investigation->id,
            pivotClue: "{$label}: {$cleanValue}",
        );

        $this->redirectRoute('investigations.show', $child, navigate: true);
    }

    public function generateShareLink(AuditLogger $auditLogger): void
    {
        if (! $this->allowRateLimitedAction('share-link', 10)) {
            return;
        }

        $this->shareUrl = URL::temporarySignedRoute(
            'investigations.shared',
            now()->addHours(24),
            ['investigation' => $this->investigation->id],
        );

        $auditLogger->log('investigation.share_link_created', $this->investigation, [
            'code' => $this->investigation->code,
            'expires_in_hours' => 24,
        ], $this->investigation->workspace_id);

        $this->actionNotice = 'Enlace temporal de solo lectura generado (expira en 24h, excluye descartados y claves).';
    }

    public function exportJson(ExportJsonAction $exporter): void
    {
        $export = $exporter->execute($this->investigation, (int) Auth::id());
        $this->activeTab = 'exports';
        $this->actionNotice = "Exportación JSON generada ({$export->humanFileSize()}).";
    }

    public function exportPdf(ExportPdfAction $exporter): void
    {
        $export = $exporter->execute($this->investigation, (int) Auth::id());
        $this->activeTab = 'exports';
        $this->actionNotice = "Informe PDF generado ({$export->humanFileSize()}).";
    }

    public function exportStix(ExportStixAction $exporter): void
    {
        $export = $exporter->execute($this->investigation, (int) Auth::id());
        $this->activeTab = 'exports';
        $this->actionNotice = "Bundle STIX 2.1 (Threat Intelligence) generado ({$export->humanFileSize()}).";
    }

    public function exportCsv(ExportCsvAction $exporter): void
    {
        $export = $exporter->execute($this->investigation, (int) Auth::id());
        $this->activeTab = 'exports';
        $this->actionNotice = "Exportación CSV generada ({$export->humanFileSize()}).";
    }

    public function rerun(CreateInvestigationAction $action): void
    {
        if (! $this->allowRateLimitedAction('investigation-rerun', 5)) {
            return;
        }

        $this->investigation->queries()->delete();
        $this->investigation->candidates()->delete();
        $action->dispatchQueries($this->investigation, runSync: true);
        $this->investigation->refresh();
        $this->actionNotice = 'Investigación re-ejecutada con los conectores activos.';
    }

    private function allowRateLimitedAction(string $bucket, int $maxPerMinute): bool
    {
        $key = "{$bucket}:".Auth::id();
        if (RateLimiter::tooManyAttempts($key, $maxPerMinute)) {
            $seconds = RateLimiter::availableIn($key);
            $this->actionNotice = "Demasiadas solicitudes. Espera {$seconds}s antes de reintentar.";

            return false;
        }
        RateLimiter::hit($key, 60);

        return true;
    }

    private function recalculateScores(CandidateScoringService $scorer): float
    {
        $this->investigation->refresh();
        $this->investigation->load([
            'candidates.entity.attributesList.rawEvidence',
            'candidates.entity.identifiers.rawEvidence',
            'candidates.entity.links.rawEvidence',
        ]);

        $plan = $this->investigation->effectivePlan();
        $scored = [];

        foreach ($this->investigation->candidates as $candidate) {
            $prev = (array) ($candidate->score_breakdown ?? []);
            $mergedNames = (array) ($prev['merged_names'] ?? []);
            $result = $scorer->score($candidate->entity, $plan, $this->investigation->raw_input);
            $breakdown = $result['breakdown'];
            if (! empty($mergedNames)) {
                $breakdown['merged_names'] = $mergedNames;
                $breakdown['merged_count'] = count($mergedNames);
            }
            if (! empty($prev['relevance_tag'])) {
                $breakdown['relevance_tag'] = $prev['relevance_tag'];
                $breakdown['relevance_reason'] = $prev['relevance_reason'] ?? '';
            }
            $candidate->forceFill([
                'match_score' => $result['score'],
                'score_breakdown' => $breakdown,
            ])->save();
            $scored[] = $candidate;
        }

        usort($scored, fn ($a, $b): int => $b->match_score <=> $a->match_score);
        foreach ($scored as $i => $cand) {
            $cand->forceFill(['rank_position' => $i + 1])->save();
        }

        return ! empty($scored) ? round((float) $scored[0]->match_score, 1) : 0.0;
    }

    /**
     * Build deterministic SVG radial graph payload rendered directly via Blade inside <svg>.
     *
     * @return array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>}
     */
    private function buildGraphData(): array
    {
        $cx = 440;
        $cy = 260;

        $nodes = [
            [
                'id' => 'root',
                'candidate_id' => null,
                'label' => Str::limit($this->investigation->code, 18),
                'fullName' => $this->investigation->title,
                'kind' => 'query',
                'score' => null,
                'synthetic' => false,
                'color' => '#06b6d4',
                'x' => $cx,
                'y' => $cy,
                'r' => 30,
                'details' => [
                    'Consulta: '.$this->investigation->raw_input,
                    'Planificador: '.($this->investigation->ai_provider_used ?: 'local'),
                ],
                'url' => null,
            ],
        ];

        $edges = [];
        $seenNodeIds = ['root' => true];

        $candidates = $this->investigation->candidates->take(10)->values();
        $total = max(1, $candidates->count());
        $innerRadius = 140;
        $outerRadius = 225;

        foreach ($candidates as $i => $candidate) {
            $entity = $candidate->entity;

            $angle = (2 * M_PI * $i / $total) - (M_PI / 2);
            $x = (int) round($cx + $innerRadius * cos($angle));
            $y = (int) round($cy + $innerRadius * sin($angle));

            $nodeId = 'entity_'.$entity->id;
            $score = (float) $candidate->match_score;
            $color = match (true) {
                $candidate->analyst_status === 'dismissed' => '#ef4444',
                $score >= 75 => '#10b981',
                $score >= 50 => '#06b6d4',
                $score >= 30 => '#f59e0b',
                default => '#94a3b8',
            };

            $details = [];
            if ($entity->summary) {
                $details[] = $entity->summary;
            }
            foreach ($entity->identifiers->take(4) as $id) {
                $details[] = strtoupper($id->type).': '.$id->value_masked;
            }
            foreach ($entity->attributesList->take(4) as $attr) {
                $details[] = $attr->attr_key.': '.Str::limit($attr->attr_value, 48);
            }

            $nodes[] = [
                'id' => $nodeId,
                'candidate_id' => $candidate->id,
                'label' => Str::limit($entity->canonical_name, 16),
                'fullName' => $entity->canonical_name,
                'kind' => $entity->type,
                'score' => $score,
                'synthetic' => $entity->is_synthetic,
                'color' => $color,
                'x' => $x,
                'y' => $y,
                'r' => 19 + (int) round(($score / 100) * 10),
                'details' => $details,
                'url' => $entity->links->first()?->url,
            ];
            $seenNodeIds[$nodeId] = true;

            $edges[] = [
                'x1' => $cx,
                'y1' => $cy,
                'x2' => $x,
                'y2' => $y,
                'label' => number_format($score, 0).'%',
                'color' => $color,
            ];

            $rels = $entity->outgoingRelationships->take(2)->values();
            foreach ($rels as $ri => $rel) {
                $relId = 'entity_'.$rel->target->id;
                $offsetAngle = $angle + (($ri === 0 ? -1 : 1) * 0.24);
                $rx = (int) round($cx + $outerRadius * cos($offsetAngle));
                $ry = (int) round($cy + $outerRadius * sin($offsetAngle));

                if (! isset($seenNodeIds[$relId])) {
                    $nodes[] = [
                        'id' => $relId,
                        'candidate_id' => null,
                        'label' => Str::limit($rel->target->canonical_name, 14),
                        'fullName' => $rel->target->canonical_name,
                        'kind' => $rel->target->type,
                        'score' => null,
                        'synthetic' => $rel->target->is_synthetic,
                        'color' => '#a855f7',
                        'x' => $rx,
                        'y' => $ry,
                        'r' => 15,
                        'details' => [
                            'Relación: '.$rel->relation_type,
                            $rel->notes ?: 'Vínculo extraído de evidencia',
                        ],
                        'url' => null,
                    ];
                    $seenNodeIds[$relId] = true;

                    $edges[] = [
                        'x1' => $x,
                        'y1' => $y,
                        'x2' => $rx,
                        'y2' => $ry,
                        'label' => $rel->relation_type,
                        'color' => '#a855f7',
                    ];
                }
            }

            $sourceName = $entity->attributesList->first()?->rawEvidence->source_name
                ?? $entity->links->first()?->platform;
            if ($sourceName) {
                $srcId = 'src_'.Str::slug($sourceName, '_');
                if (! isset($seenNodeIds[$srcId])) {
                    $srcAngle = $angle + 0.35;
                    $sx = (int) round($cx + $outerRadius * cos($srcAngle));
                    $sy = (int) round($cy + $outerRadius * sin($srcAngle));

                    $nodes[] = [
                        'id' => $srcId,
                        'candidate_id' => null,
                        'label' => Str::limit($sourceName, 14),
                        'fullName' => $sourceName,
                        'kind' => 'source',
                        'score' => null,
                        'synthetic' => false,
                        'color' => '#38bdf8',
                        'x' => $sx,
                        'y' => $sy,
                        'r' => 13,
                        'details' => ['Fuente pública verificable de evidencia'],
                        'url' => null,
                    ];
                    $seenNodeIds[$srcId] = true;

                    $edges[] = [
                        'x1' => $x,
                        'y1' => $y,
                        'x2' => $sx,
                        'y2' => $sy,
                        'label' => '',
                        'color' => '#475569',
                    ];
                }
            }
        }

        return ['nodes' => $nodes, 'edges' => $edges];
    }

    public function render(TimelineBuilder $timelineBuilder): View
    {
        $this->investigation->refresh();
        $this->investigation->load([
            'parent',
            'pivots',
            'queries',
            'exports.user',
            'candidates.entity.identifiers.rawEvidence',
            'candidates.entity.attributesList.rawEvidence',
            'candidates.entity.links.rawEvidence',
            'candidates.entity.outgoingRelationships.target',
        ]);

        $allLinks = $this->investigation->candidates
            ->flatMap(function ($candidate) {
                $entityName = $candidate->entity->canonical_name;

                return $candidate->entity->links->map(function ($link) use ($entityName, $candidate) {
                    return [
                        'link' => $link,
                        'entity_name' => $entityName,
                        'match_score' => $candidate->match_score,
                    ];
                });
            });

        if ($this->linkCategoryFilter !== 'all') {
            $allLinks = $allLinks->filter(fn ($row): bool => $row['link']->category === $this->linkCategoryFilter);
        }

        $imageLinks = $this->investigation->candidates
            ->flatMap(fn ($c) => $c->entity->links->where('category', 'image')->map(fn ($l): array => [
                'link' => $l,
                'entity_name' => $c->entity->canonical_name,
            ]))
            ->filter(fn ($row): bool => (bool) filter_var($row['link']->url, FILTER_VALIDATE_URL))
            ->filter(fn ($row): bool => ! str_contains($row['link']->url, 'yandex.com/images') && ! str_contains($row['link']->url, 'tbm=isch'))
            ->values();

        $selectedCandidate = $this->selectedCandidateId
            ? $this->investigation->candidates->firstWhere('id', $this->selectedCandidateId)
            : null;

        $statusOrder = ['confirmed' => 0, 'needs_review' => 1, 'pending' => 2, 'dismissed' => 3];
        $orderedCandidates = $this->investigation->candidates
            ->sortBy(fn ($c): string => ($statusOrder[$c->analyst_status] ?? 2).'-'.str_pad((string) (10000 - (int) round($c->match_score * 100)), 5, '0', STR_PAD_LEFT))
            ->values();

        $timelineEvents = $timelineBuilder->build($this->investigation);

        $planLocations = array_values(array_map('strval', (array) ($this->investigation->effectivePlan()['locations'] ?? [])));
        $regionalStats = ! empty($planLocations)
            ? RegionalStat::forLocations($planLocations)->orderByDesc('year')->orderByDesc('metric_count')->limit(12)->get()
            : collect();

        $groupedLinks = $allLinks
            ->groupBy(function (array $row): string {
                $host = strtolower((string) parse_url($row['link']->url, PHP_URL_HOST));

                return preg_replace('/^www\./', '', $host) ?: ($row['link']->platform ?: 'otros');
            })
            ->sortByDesc(fn ($group): int => $group->count());

        $compareCandidates = $this->showCompareModal && ! empty($this->selectedForCompare)
            ? $this->investigation->candidates->whereIn('id', $this->selectedForCompare)->values()
            : collect();

        return view('livewire.investigations.investigation-show', [
            'isRunning' => $this->investigation->status === InvestigationStatus::Running,
            'orderedCandidates' => $orderedCandidates,
            'compareCandidates' => $compareCandidates,
            'allLinks' => $allLinks->values(),
            'groupedLinks' => $groupedLinks,
            'imageLinks' => $imageLinks,
            'timelineEvents' => $timelineEvents,
            'regionalStats' => $regionalStats,
            'selectedCandidate' => $selectedCandidate,
            'purposes' => config('yunchosint.purposes', []),
            'graphData' => $this->buildGraphData(),
        ]);
    }
}
