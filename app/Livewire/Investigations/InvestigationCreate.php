<?php

declare(strict_types=1);

namespace App\Livewire\Investigations;

use App\Modules\Investigations\Actions\CreateInvestigationAction;
use App\Modules\Providers\Enums\ProviderCategory;
use App\Modules\Providers\Models\ApiProvider;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts::app')]
#[Title('Nueva Investigación — yunchosint')]
class InvestigationCreate extends Component
{
    use WithFileUploads;

    public string $title = '';

    public string $raw_input = '';

    public string $target_type = 'auto';

    public string $search_mode = 'standard';

    public string $purpose = 'portfolio_demo';

    public bool $run_immediately = true;

    public mixed $evidence_image = null;

    public function applyExample(string $example): void
    {
        match ($example) {
            'person' => [
                $this->title = 'Búsqueda persona — Santo Domingo',
                $this->raw_input = 'Juan, 22 años, vive en Santo Domingo, tiene una moto',
                $this->target_type = 'person',
                $this->purpose = 'portfolio_demo',
            ],
            'company' => [
                $this->title = 'Debida diligencia — Constructora Quito',
                $this->raw_input = 'Constructora Andina Quito obras civiles',
                $this->target_type = 'company',
                $this->purpose = 'due_diligence',
            ],
            'domain' => [
                $this->title = 'Auditoría pasiva — github.com',
                $this->raw_input = 'github.com',
                $this->target_type = 'domain_username',
                $this->purpose = 'security_audit',
                $this->search_mode = 'quick',
            ],
            default => null,
        };
    }

    public function launch(CreateInvestigationAction $action): void
    {
        $rateKey = 'investigation-launch:'.Auth::id();
        if (RateLimiter::tooManyAttempts($rateKey, 10)) {
            $seconds = RateLimiter::availableIn($rateKey);
            $this->addError('raw_input', "Has alcanzado el límite temporal de búsquedas. Intenta nuevamente en {$seconds}s.");

            return;
        }
        RateLimiter::hit($rateKey, 60);

        $this->validate([
            'title' => ['nullable', 'string', 'max:180'],
            'raw_input' => ['required', 'string', 'min:3', 'max:1500'],
            'target_type' => ['required', 'in:auto,person,company,domain_username'],
            'search_mode' => ['required', 'in:quick,standard,deep'],
            'purpose' => ['required', 'string', 'max:120'],
            'evidence_image' => ['nullable', 'image', 'max:4096'],
        ]);

        $imagePath = null;
        if ($this->evidence_image) {
            $imagePath = $this->evidence_image->store('investigations/images', 'local');
        }

        $user = Auth::user();
        $user->ensureWorkspace();

        $investigation = $action->execute(
            user: $user,
            title: $this->title,
            rawInput: $this->raw_input,
            targetType: $this->target_type,
            purpose: $this->purpose,
            imagePath: $imagePath ?: null,
            runSync: $this->run_immediately,
            searchMode: $this->search_mode,
        );

        $this->redirectRoute('investigations.show', $investigation, navigate: true);
    }

    public function render(): View
    {
        $workspaceId = Auth::user()->ensureWorkspace()->id;

        $paidStandard = ['serper_search', 'exa_search'];
        $paidDeep = ['firecrawl_search', 'tavily_search'];

        $allActive = ApiProvider::visibleToWorkspace($workspaceId)
            ->active()
            ->where('category', '!=', ProviderCategory::Ai->value)
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (ApiProvider $p): bool => $p->isConfigured());

        $activeProviders = $allActive->filter(function (ApiProvider $p) use ($paidStandard, $paidDeep): bool {
            if ($this->search_mode === 'quick') {
                return ! in_array($p->slug, [...$paidStandard, ...$paidDeep], true);
            }
            if ($this->search_mode === 'standard') {
                return ! in_array($p->slug, $paidDeep, true);
            }

            return true;
        })->values();

        $geminiReady = ApiProvider::visibleToWorkspace($workspaceId)
            ->active()
            ->where('slug', 'gemini_ai')
            ->get()
            ->contains(fn (ApiProvider $p): bool => $p->isConfigured());

        return view('livewire.investigations.investigation-create', [
            'activeProviders' => $activeProviders,
            'geminiReady' => $geminiReady,
            'purposes' => config('yunchosint.purposes', []),
        ]);
    }
}
