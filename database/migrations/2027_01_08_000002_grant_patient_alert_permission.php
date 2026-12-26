<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/** Quien atiende o maneja al animal puede avisar de un riesgo de manejo o una restricción. Se concede a los roles que ya existían. */
return new class extends Migration
{
    private const PERMISSION = 'patients.alert.manage';

    private const ROLES = ['medical_director', 'veterinarian', 'specialist', 'nurse_assistant', 'receptionist', 'groomer', 'boarding_keeper'];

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
