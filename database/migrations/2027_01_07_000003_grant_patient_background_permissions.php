<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Antecedentes y alergias son información clínica: la ve y registra el personal clínico, la confirma un profesional y
 * el auditor solo la consulta. Se concede a los roles que ya existían, sin tocar los demás permisos.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> permiso → roles base que lo reciben */
    private const GRANTS = [
        'patients.background.view' => ['medical_director', 'veterinarian', 'specialist', 'nurse_assistant', 'auditor'],
        'patients.background.manage' => ['medical_director', 'veterinarian', 'specialist', 'nurse_assistant'],
        'patients.background.confirm' => ['medical_director', 'veterinarian', 'specialist'],
    ];

    public function up(): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s');

        foreach (self::GRANTS as $permission => $roles) {
            DB::table('permissions')->insertOrIgnore(['name' => $permission, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            $permissionId = DB::table('permissions')->where('name', $permission)->where('guard_name', 'web')->value('id');

            $rows = DB::table('roles')->where('guard_name', 'web')->whereIn('name', $roles)->pluck('id')
                ->map(fn ($roleId): array => ['permission_id' => $permissionId, 'role_id' => $roleId])
                ->all();
            DB::table('role_has_permissions')->insertOrIgnore($rows);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (array_keys(self::GRANTS) as $permission) {
            $permissionId = DB::table('permissions')->where('name', $permission)->value('id');
            DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
