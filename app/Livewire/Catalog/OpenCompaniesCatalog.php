<?php

declare(strict_types=1);

namespace App\Livewire\Catalog;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\OpenData\Models\OpenCompany;
use App\Modules\OpenData\Services\OpenCompaniesCsvImporter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts::app')]
#[Title('Catálogo SCVS — yunchosint')]
class OpenCompaniesCatalog extends Component
{
    use WithFileUploads, WithPagination;

    public string $search = '';

    public string $provinceFilter = 'all';

    public mixed $csv_file = null;

    public string $dataset_label = 'SCVS CSV Oficial';

    public ?string $flashMessage = null;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function importCsv(OpenCompaniesCsvImporter $importer, AuditLogger $auditLogger): void
    {
        $this->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:25600'],
            'dataset_label' => ['required', 'string', 'max:120'],
        ]);

        $path = $this->csv_file->getRealPath();
        $result = $importer->importFromPath($path, $this->dataset_label);

        $auditLogger->log('catalog.csv_imported', null, [
            'dataset' => $this->dataset_label,
            'imported' => $result['imported'],
            'skipped' => $result['skipped'],
            'delimiter' => $result['delimiter'],
        ]);

        $this->csv_file = null;
        $this->resetPage();

        $this->flashMessage = $result['imported'] > 0
            ? "Importación completada: {$result['imported']} empresa(s) procesada(s), {$result['skipped']} fila(s) omitida(s)."
            : 'No se importaron registros. Verifica que el CSV contenga columnas de RUC y nombre/razón social.';
    }

    public function loadSampleData(OpenCompaniesCsvImporter $importer, AuditLogger $auditLogger): void
    {
        $count = $importer->seedSampleCompanies();
        $auditLogger->log('catalog.sample_loaded', null, ['count' => $count]);
        $this->resetPage();
        $this->flashMessage = "Se cargaron {$count} empresas sintéticas de muestra en el catálogo local.";
    }

    public function clearCatalog(AuditLogger $auditLogger): void
    {
        $count = OpenCompany::count();
        OpenCompany::query()->delete();
        $auditLogger->log('catalog.cleared', null, ['deleted_count' => $count]);
        $this->resetPage();
        $this->flashMessage = "Catálogo vaciado ({$count} registros eliminados).";
    }

    public function render(): View
    {
        $query = OpenCompany::query()->orderBy('legal_name');

        if ($this->search !== '') {
            $query->search($this->search);
        }

        if ($this->provinceFilter !== 'all') {
            $query->where('province', $this->provinceFilter);
        }

        $provinces = OpenCompany::query()
            ->whereNotNull('province')
            ->distinct()
            ->orderBy('province')
            ->pluck('province');

        return view('livewire.catalog.open-companies-catalog', [
            'companies' => $query->paginate(15),
            'provinces' => $provinces,
            'stats' => [
                'total' => OpenCompany::count(),
                'active' => OpenCompany::where('status', 'ACTIVA')->count(),
                'synthetic' => OpenCompany::where('is_synthetic', true)->count(),
                'provinces' => $provinces->count(),
            ],
        ]);
    }
}
