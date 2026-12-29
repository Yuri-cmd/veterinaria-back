<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/** Registrar la entrega (dispensación) de medicamentos lo hace la dirección médica. */
return new class extends Migration
{
    private const PERMISSION = 'pharmacy.dispensation.record';

    private const ROLES = ['medical_director', 'veterinarian', 'specialist', 'nurse_assistant'];

    public function up(): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s');
        DB::table('permissions')->insertOrIgnore(['name' => self::PERMISSION, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id');

        $rows = DB::table('roles')->where('guard_name', 'web')->whereIn('name', self::ROLES)->pluck('id')
            ->map(fn ($roleId): array => ['permission_id' => $permissionId, 'role_id' => $roleId])
            ->all();
        DB::table('role_has_permissions')->insertOrIgnore($rows);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->value('id');
        DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
        DB::table('permissions')->where('id', $permissionId)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
