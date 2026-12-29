<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dosis máxima por especie, definida por la clínica (R4). El sistema no trae valores: son criterio médico.
        Schema::create('medication_dose_limits', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('medication_id');
            $table->string('species', 40);
            $table->string('unit', 20);
            $table->decimal('max_per_dose', 10, 3);
            $table->decimal('max_per_day', 10, 3)->nullable();
            $table->timestampsUtc();
            $table->unique(['medication_id', 'species']);
            $table->foreign(['organization_id', 'medication_id'], 'meddose_medication_fk')->references(['organization_id', 'id'])->on('medications')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medication_dose_limits');
    }
};
