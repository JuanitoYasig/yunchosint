<?php

declare(strict_types=1);

namespace App\Livewire\Investigations;

use App\Modules\Investigations\Enums\InvestigationStatus;
use App\Modules\Investigations\Enums\InvestigationType;
use App\Modules\Investigations\Models\Investigation;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts::app')]
#[Title('Investigaciones — yunchosint')]
class InvestigationIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public string $typeFilter = 'all';

    public string $statusFilter = 'all';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function deleteInvestigation(int $id): void
    {
        $workspaceId = Auth::user()->ensureWorkspace()->id;
        $inv = Investigation::forWorkspace($workspaceId)->findOrFail($id);
        $inv->delete();
    }

    public function render(): View
    {
        $workspaceId = Auth::user()->ensureWorkspace()->id;

        $query = Investigation::forWorkspace($workspaceId)
            ->withCount('candidates')
            ->with(['candidates' => fn ($q) => $q->orderByDesc('match_score')->limit(1)])
            ->latest();

        if ($this->search !== '') {
            $term = '%'.$this->search.'%';
            $query->where(function ($q) use ($term): void {
                $q->where('title', 'like', $term)
                    ->orWhere('code', 'like', $term)
                    ->orWhere('raw_input', 'like', $term);
            });
        }

        if ($this->typeFilter !== 'all') {
            $query->where('target_type', $this->typeFilter);
        }

        if ($this->statusFilter !== 'all') {
            $query->where('status', $this->statusFilter);
        }

        return view('livewire.investigations.investigation-index', [
            'investigations' => $query->paginate(10),
            'types' => InvestigationType::cases(),
            'statuses' => InvestigationStatus::cases(),
        ]);
    }
}
