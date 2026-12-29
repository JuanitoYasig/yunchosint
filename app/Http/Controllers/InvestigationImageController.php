<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\Investigations\Models\Investigation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InvestigationImageController extends Controller
{
    public function __invoke(Investigation $investigation): BinaryFileResponse
    {
        $user = Auth::user();
        abort_if(! $user || $investigation->workspace_id !== $user->current_workspace_id, 403);
        abort_if(blank($investigation->image_path) || ! Storage::disk('local')->exists($investigation->image_path), 404);

        return response()->file(Storage::disk('local')->path($investigation->image_path));
    }
}
