<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/** Administrar los servicios agendables (duración, preparación, recurso) lo hacen la administración y la dirección médica. */
return new class extends Migration
{
    private const PERMISSION = 'scheduling.service.manage';

    private const ROLES = ['clinic_admin', 'medical_director'];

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
