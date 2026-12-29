<?php

use App\Http\Controllers\ExportDownloadController;
use App\Http\Controllers\InvestigationImageController;
use App\Http\Controllers\SharedInvestigationController;
use App\Livewire\Audit\AuditLogIndex;
use App\Livewire\Catalog\OpenCompaniesCatalog;
use App\Livewire\Dashboard\Overview;
use App\Livewire\Investigations\InvestigationCreate;
use App\Livewire\Investigations\InvestigationIndex;
use App\Livewire\Investigations\InvestigationShow;
use App\Livewire\Providers\ProviderManager;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

// Temporary signed read-only report link (no login required, expires automatically)
Route::get('share/investigations/{investigation}', SharedInvestigationController::class)
    ->middleware('signed')
    ->name('investigations.shared');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', Overview::class)->name('dashboard');

    Route::get('investigations', InvestigationIndex::class)->name('investigations.index');
    Route::get('investigations/new', InvestigationCreate::class)->name('investigations.create');
    Route::get('investigations/{investigation}', InvestigationShow::class)->name('investigations.show');
    Route::get('investigations/{investigation}/image', InvestigationImageController::class)->name('investigations.image');

    Route::get('providers', ProviderManager::class)->name('providers.index');
    Route::get('catalog', OpenCompaniesCatalog::class)->name('catalog.index');
    Route::get('audit', AuditLogIndex::class)->name('audit.index');

    Route::get('exports/{export}/download', ExportDownloadController::class)->name('exports.download');
});

require __DIR__.'/settings.php';
