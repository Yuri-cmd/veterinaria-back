<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/** Bloqueos de recursos (mantenimiento, limpieza profunda, equipo averiado): un recurso deja de ofrecerse en un tramo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resource_blocks', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('resource_id')->constrained('resources')->cascadeOnDelete();
            $table->dateTime('starts_at', 6);
            $table->dateTime('ends_at', 6);
            $table->string('reason', 160);
            $table->string('status', 12)->default('active');
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->ulid('created_by')->nullable();
            $table->lockVersion();
            $table->timestampsUtc();

            $table->index(['resource_id', 'status', 'starts_at'], 'resource_blocks_lookup_idx');
            $table->index(['branch_id', 'status', 'ends_at'], 'resource_blocks_branch_idx');
        });

        $now = now()->utc()->format('Y-m-d H:i:s');
        DB::table('permissions')->insertOrIgnore(['name' => 'scheduling.resource_block.manage', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $permissionId = DB::table('permissions')->where('name', 'scheduling.resource_block.manage')->where('guard_name', 'web')->value('id');
        $rows = DB::table('roles')->where('guard_name', 'web')->whereIn('name', ['clinic_admin', 'medical_director'])->pluck('id')
            ->map(fn ($roleId): array => ['permission_id' => $permissionId, 'role_id' => $roleId])->all();
        DB::table('role_has_permissions')->insertOrIgnore($rows);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('name', 'scheduling.resource_block.manage')->value('id');
        DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
        DB::table('permissions')->where('name', 'scheduling.resource_block.manage')->delete();
        Schema::dropIfExists('resource_blocks');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
