<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/** Todo rol consulta catálogos (los formularios los necesitan). Se agrega a los roles existentes sin tocar lo demás. */
return new class extends Migration
{
    private const PERMISSION = 'catalogs.catalog.view';

    public function up(): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s');
        DB::table('permissions')->insertOrIgnore(['name' => self::PERMISSION, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id');

        $rows = DB::table('roles')->where('guard_name', 'web')->pluck('id')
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
