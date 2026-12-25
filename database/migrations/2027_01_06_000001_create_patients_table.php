<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            // Código legible por clínica (PAC-000123), emitido por el numerador (R8).
            $table->string('code', 20);
            $table->string('name', 120)->collation('utf8mb4_0900_ai_ci');
            $table->string('species', 60);
            $table->string('breed', 60)->nullable();
            $table->string('sex', 30)->nullable();
            $table->string('reproductive_status', 30)->nullable();
            // Nacimiento exacto, solo mes, solo año o desconocido (R20). Con mes o año, la fecha guarda el día 1.
            $table->date('birth_date')->nullable();
            $table->string('birth_precision', 10)->default('unknown');
            $table->boolean('birth_estimated')->default(false);
            $table->string('color', 100)->nullable();
            $table->string('microchip', 20)->nullable();
            $table->string('tattoo', 60)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active');
            // Fallecimiento (R1): el expediente no se borra; el estado bloquea citas, recetas y recordatorios.
            $table->dateTime('deceased_at', 6)->nullable();
            $table->string('death_type', 20)->nullable();
            $table->string('death_cause', 255)->nullable();
            $table->string('death_place', 120)->nullable();
            $table->foreignUlid('death_registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->lockVersion();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'code']);
            $table->unique(['organization_id', 'microchip']);
            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'name']);
        });

        DB::statement("ALTER TABLE patients ADD CONSTRAINT patients_status_check CHECK (status IN ('active', 'inactive', 'deceased'))");
        DB::statement("ALTER TABLE patients ADD CONSTRAINT patients_birth_precision_check CHECK (birth_precision IN ('day', 'month', 'year', 'unknown'))");
        DB::statement("ALTER TABLE patients ADD CONSTRAINT patients_death_type_check CHECK (death_type IS NULL OR death_type IN ('natural', 'euthanasia', 'accident', 'unknown'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};
