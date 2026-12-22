<?php

namespace App\Modules\Organization\Http\Controllers\Concerns;

use App\Core\Tenancy\TenantContext;
use App\Modules\Organization\Models\Branch;
use Illuminate\Database\Eloquent\ModelNotFoundException;

trait FindsBranch
{
    /** Sede de la clínica activa a la que el usuario tiene acceso; si no, no existe para él (404). */
    private function branch(string $id): Branch
    {
        $branch = Branch::query()->whereKey($id)->firstOrFail();
        $allowed = app(TenantContext::class)->allowedBranchIds();
        if ($allowed !== null && ! in_array($branch->id, $allowed, true)) {
            throw (new ModelNotFoundException)->setModel(Branch::class, [$id]);
        }

        return $branch;
    }
}
