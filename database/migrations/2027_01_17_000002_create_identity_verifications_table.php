<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/** Verificación de identidad antes de dar información (R14): quién pidió qué, cómo se comprobó y si se pudo dar. Solo se agrega. */
return new class extends Migration
{
    private const ROLES = ['clinic_admin', 'medical_director', 'veterinarian', 'specialist', 'nurse_assistant', 'receptionist', 'customer_service'];

    public function up(): void
    {
        Schema::create('identity_verifications', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('patient_id');
            // Quien pidió, si figura como cliente de la clínica; si no, no hay nada que verificar y se deniega.
            $table->ulid('client_id')->nullable();
            $table->string('scope', 30);
            $table->string('channel', 20);
            $table->string('method', 30);
            // Teléfono desde el que se pidió (E.164) y si coincide con alguno registrado en la ficha de esa persona.
            $table->string('caller_phone', 20)->nullable();
            $table->boolean('phone_matches')->nullable();
            $table->string('outcome', 10);
            $table->string('reason', 200)->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignUlid('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->index(['patient_id', 'created_at']);
            $table->index(['client_id', 'created_at']);
            $table->foreign(['organization_id', 'patient_id'])->references(['organization_id', 'id'])->on('patients')->cascadeOnDelete();
            $table->foreign(['organization_id', 'client_id'])->references(['organization_id', 'id'])->on('clients')->restrictOnDelete();
        });

        $now = now()->utc()->format('Y-m-d H:i:s');
        DB::table('permissions')->insertOrIgnore(['name' => 'patients.verification.record', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $permissionId = DB::table('permissions')->where('name', 'patients.verification.record')->where('guard_name', 'web')->value('id');
        $rows = DB::table('roles')->where('guard_name', 'web')->whereIn('name', self::ROLES)->pluck('id')
            ->map(fn ($roleId): array => ['permission_id' => $permissionId, 'role_id' => $roleId])->all();
        DB::table('role_has_permissions')->insertOrIgnore($rows);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('name', 'patients.verification.record')->value('id');
        DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
        DB::table('permissions')->where('name', 'patients.verification.record')->delete();
        Schema::dropIfExists('identity_verifications');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
