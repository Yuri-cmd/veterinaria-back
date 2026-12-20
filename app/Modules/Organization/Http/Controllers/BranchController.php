<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Modules\Organization\Models\Branch;
use Illuminate\Http\JsonResponse;

final class BranchController
{
    /**
     * Sedes de la organización activa (el filtro lo aplica el global scope, no este controlador).
     */
    public function index(): JsonResponse
    {
        $branches = Branch::query()
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'address', 'status']);

        return response()->json(['data' => $branches]);
    }
}
