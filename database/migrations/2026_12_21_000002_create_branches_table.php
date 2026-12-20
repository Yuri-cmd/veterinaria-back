<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('code', 20);
            $table->string('address', 255)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsUtc();

            $table->unique(['organization_id', 'code']);
            // Segunda barrera multi-tenant (ADR-0002): permite FKs compuestas (organization_id, id) desde las tablas hijas.
            $table->unique(['organization_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
