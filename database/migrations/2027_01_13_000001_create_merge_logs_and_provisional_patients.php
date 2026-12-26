<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Fusión controlada y reversible de clientes y pacientes (R9) y paciente provisional para emergencias.
 * Nada se borra: el registro fusionado queda con estado «merged» y `merged_into_id`, y `merge_logs` guarda lo que se movió.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const GRANTS = [
        'clients.client.merge' => ['clinic_admin', 'medical_director'],
        'patients.patient.merge' => ['clinic_admin', 'medical_director', 'veterinarian', 'specialist'],
    ];

    public function up(): void
    {
        Schema::create('merge_logs', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('entity', 10);
            $table->ulid('survivor_id');
            $table->ulid('merged_id');
            $table->text('reason');
            // Lo que se movió, por tabla y columna: sirve para deshacer la fusión sin perder nada.
            $table->json('moved_json');
            $table->json('removed_json')->nullable();
            $table->json('merged_snapshot_json');
            $table->foreignUlid('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('undone_at', 6)->nullable();
            $table->foreignUlid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->index(['organization_id', 'entity', 'survivor_id']);
            $table->index(['organization_id', 'entity', 'merged_id']);
        });
        DB::statement("ALTER TABLE merge_logs ADD CONSTRAINT merge_logs_entity_check CHECK (entity IN ('client', 'patient'))");

        Schema::table('clients', function (Blueprint $table): void {
            $table->ulid('merged_into_id')->nullable()->after('status');
        });
        DB::statement('ALTER TABLE clients DROP CONSTRAINT clients_status_check');
        DB::statement("ALTER TABLE clients ADD CONSTRAINT clients_status_check CHECK (status IN ('active', 'inactive', 'merged'))");

        Schema::table('patients', function (Blueprint $table): void {
            $table->ulid('merged_into_id')->nullable()->after('status');
            // Paciente de emergencia con datos mínimos, a la espera de fusionarse con su expediente.
            $table->boolean('is_provisional')->default(false)->after('merged_into_id');
        });
        DB::statement('ALTER TABLE patients DROP CONSTRAINT patients_status_check');
        DB::statement("ALTER TABLE patients ADD CONSTRAINT patients_status_check CHECK (status IN ('active', 'inactive', 'deceased', 'merged'))");

        // En una emergencia puede no conocerse al titular: la admisión no lo exige hasta la fusión.
        DB::statement('ALTER TABLE admissions MODIFY client_id CHAR(26) NULL');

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
            DB::table('permissions')->where('name', $permission)->delete();
        }
        Schema::table('patients', function (Blueprint $table): void {
            $table->dropColumn(['merged_into_id', 'is_provisional']);
        });
        Schema::table('clients', function (Blueprint $table): void {
            $table->dropColumn('merged_into_id');
        });
        Schema::dropIfExists('merge_logs');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
