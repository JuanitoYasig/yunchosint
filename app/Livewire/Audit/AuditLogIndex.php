<?php

declare(strict_types=1);

namespace App\Livewire\Audit;

use App\Modules\Audit\Models\AuditLog;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts::app')]
#[Title('Auditoría — yunchosint')]
class AuditLogIndex extends Component
{
    use WithPagination;

    public string $actionFilter = '';

    public function render(): View
    {
        $workspaceId = Auth::user()->ensureWorkspace()->id;

        $query = AuditLog::with('user')
            ->where('workspace_id', $workspaceId)
            ->latest('created_at');

        if ($this->actionFilter !== '') {
            $query->where('action', 'like', '%'.$this->actionFilter.'%');
        }

        return view('livewire.audit.audit-log-index', [
            'logs' => $query->paginate(20),
        ]);
    }
}
