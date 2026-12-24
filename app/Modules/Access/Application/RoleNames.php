<?php

namespace App\Modules\Access\Application;

use App\Modules\Auth\Domain\PermissionCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El nombre de un perfil personalizado es el que ve la gente («Auxiliar de farmacia»): también es su identificador
 * dentro de la clínica. Debe ser único y no puede confundirse con un perfil base.
 */
final class RoleNames
{
    public const PATTERN = '/^[\pL\pN][\pL\pN \-]*$/u';

    public static function normalize(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    /** Un perfil es base (lo crea el sistema con cada clínica) o personalizado (lo crea la clínica). */
    public static function isCustom(string $name): bool
    {
        return ! in_array($name, PermissionCatalog::roleNames(), true);
    }

    public function assertAvailable(string $name, string $organizationId, ?string $ignoreRoleId = null): void
    {
        $reserved = array_map('mb_strtolower', PermissionCatalog::roleNames());
        $taken = DB::table('roles')
            ->where('organization_id', $organizationId)
            ->when($ignoreRoleId !== null, fn ($query) => $query->where('id', '!=', $ignoreRoleId))
            ->pluck('name')
            ->map(fn (string $existing): string => mb_strtolower($existing))
            ->all();

        if (in_array(mb_strtolower($name), [...$reserved, ...$taken], true)) {
            throw ValidationException::withMessages(['name' => ['Ya existe un perfil con ese nombre. Usa otro.']]);
        }
    }
}
