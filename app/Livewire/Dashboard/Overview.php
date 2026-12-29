<?php

declare(strict_types=1);

namespace App\Livewire\Dashboard;

use App\Modules\AI\Models\AiUsageLog;
use App\Modules\Entities\Models\Entity;
use App\Modules\Investigations\Models\Investigation;
use App\Modules\Investigations\Models\InvestigationCandidate;
use App\Modules\Investigations\Models\RawEvidence;
use App\Modules\Providers\Models\ApiProvider;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Dashboard — yunchosint')]
class Overview extends Component
{
    public function render(): View
    {
        $user = Auth::user();
        $workspace = $user->ensureWorkspace();
        $workspaceId = $workspace->id;

        $totalInvestigations = Investigation::forWorkspace($workspaceId)->count();
        $runningInvestigations = Investigation::forWorkspace($workspaceId)->where('status', 'running')->count();
        $totalEntities = Entity::forWorkspace($workspaceId)->count();
        $totalEvidences = RawEvidence::forWorkspace($workspaceId)->count();

        $activeProviders = ApiProvider::visibleToWorkspace($workspaceId)->active()->count();
        $totalProviders = ApiProvider::visibleToWorkspace($workspaceId)->count();
        $configuredKeys = ApiProvider::visibleToWorkspace($workspaceId)
            ->get()
            ->filter(fn (ApiProvider $p): bool => $p->hasSecret())
            ->count();

        $avgTopScore = InvestigationCandidate::whereHas(
            'investigation',
            fn ($q) => $q->where('workspace_id', $workspaceId)
        )->where('rank_position', 1)->avg('match_score');

        // Live AI consumption & daily free-tier percentage tracking
        $geminiProvider = ApiProvider::visibleToWorkspace($workspaceId)
            ->where('slug', 'gemini_ai')
            ->first();

        $dailyRequestLimit = max(1, (int) ($geminiProvider?->config['daily_request_limit'] ?? 500));
        $dailyTokenLimit = max(1000, (int) ($geminiProvider?->config['daily_token_limit'] ?? 250000));

        $todayLogs = AiUsageLog::where('workspace_id', $workspaceId)
            ->whereDate('created_at', today());

        $aiRequestsToday = (clone $todayLogs)->count();
        $aiTokensToday = (int) (clone $todayLogs)->sum('total_tokens');
        $aiSavedTokensToday = (int) (clone $todayLogs)->sum('compacted_saved_tokens');
        $aiTotalSavedAllTime = (int) AiUsageLog::where('workspace_id', $workspaceId)->sum('compacted_saved_tokens');

        $aiRequestPct = min(100.0, round(($aiRequestsToday / $dailyRequestLimit) * 100, 1));
        $aiTokenPct = min(100.0, round(($aiTokensToday / $dailyTokenLimit) * 100, 1));

        $recentInvestigations = Investigation::forWorkspace($workspaceId)
            ->withCount('candidates')
            ->with(['candidates' => fn ($q) => $q->orderByDesc('match_score')->limit(1)])
            ->latest()
            ->limit(6)
            ->get();

        $providersHealth = ApiProvider::visibleToWorkspace($workspaceId)
            ->orderBy('sort_order')
            ->limit(8)
            ->get();

        return view('livewire.dashboard.overview', [
            'workspace' => $workspace,
            'stats' => [
                'total_investigations' => $totalInvestigations,
                'running_investigations' => $runningInvestigations,
                'total_entities' => $totalEntities,
                'total_evidences' => $totalEvidences,
                'active_providers' => $activeProviders,
                'total_providers' => $totalProviders,
                'configured_keys' => $configuredKeys,
                'avg_top_score' => $avgTopScore !== null ? round((float) $avgTopScore, 1) : 0.0,
            ],
            'aiUsage' => [
                'model' => (string) ($geminiProvider?->config['model'] ?? config('yunchosint.default_gemini_model', 'gemini-3.5-flash-lite')),
                'configured' => (bool) $geminiProvider?->isConfigured(),
                'requests_today' => $aiRequestsToday,
                'request_limit' => $dailyRequestLimit,
                'request_pct' => $aiRequestPct,
                'tokens_today' => $aiTokensToday,
                'token_limit' => $dailyTokenLimit,
                'token_pct' => $aiTokenPct,
                'saved_today' => $aiSavedTokensToday,
                'saved_total' => $aiTotalSavedAllTime,
            ],
            'recentInvestigations' => $recentInvestigations,
            'providersHealth' => $providersHealth,
        ]);
    }
}
