<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/** Admisión y triaje: ver la cola, registrar llegadas y hacer el triaje se reparten por rol. */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const GRANTS = [
        'admission.admission.view' => ['clinic_admin', 'medical_director', 'veterinarian', 'specialist', 'nurse_assistant', 'receptionist', 'customer_service', 'auditor', 'groomer', 'boarding_keeper'],
        'admission.admission.manage' => ['medical_director', 'veterinarian', 'specialist', 'nurse_assistant', 'receptionist', 'customer_service'],
        'admission.triage.perform' => ['medical_director', 'veterinarian', 'specialist', 'nurse_assistant'],
    ];

    public function up(): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s');
        foreach (self::GRANTS as $permission => $roles) {
            DB::table('permissions')->insertOrIgnore(['name' => $permission, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            $permissionId = DB::table('permissions')->where('name', $permission)->where('guard_name', 'web')->value('id');
            $rows = DB::table('roles')->where('guard_name', 'web')->whereIn('name', $roles)->pluck('id')
                ->map(fn ($roleId): array => ['permission_id' => $permissionId, 'role_id' => $roleId])->all();
            DB::table('role_has_permissions')->insertOrIgnore($rows);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (array_keys(self::GRANTS) as $permission) {
            $permissionId = DB::table('permissions')->where('name', $permission)->value('id');
            DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
        }
        DB::table('permissions')->whereIn('name', ['admission.admission.view', 'admission.admission.manage'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
