<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Nulo solo para el personal de la plataforma (super_admin), que no pertenece a una clínica.
            $table->foreignUlid('organization_id')->nullable()->after('id')->constrained('organizations')->restrictOnDelete();
            $table->boolean('is_platform_admin')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('organization_id');
            $table->dropColumn('is_platform_admin');
        });
    }
};
