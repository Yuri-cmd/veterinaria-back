<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Core\Catalogs\Ubigeo;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UbigeoController extends Controller
{
    /** Sin `parent`: departamentos. Con `parent`: provincias del departamento o distritos de la provincia. */
    public function index(Request $request): JsonResponse
    {
        $parent = $request->query('parent');
        $items = Ubigeo::query()
            ->when(is_string($parent), fn ($query) => $query->where('parent_code', $parent), fn ($query) => $query->where('level', 'department'))
            ->orderBy('name')
            ->get(['code', 'name', 'level', 'parent_code']);

        return response()->json(['data' => $items]);
    }
}
