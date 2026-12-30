<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Qué principio activo no va con qué condición crónica. Lo define un médico de la clínica: no se siembra nada.
        Schema::create('medication_contraindications', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('active_ingredient', 120);
            $table->string('active_ingredient_key', 120);
            $table->string('condition', 120);
            $table->json('aliases')->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->index(['organization_id', 'active_ingredient_key'], 'contraindications_org_ingredient_index');
        });

        // Se guarda el texto de la regla y de la condición: la regla puede quitarse y el registro debe seguir entendiéndose.
        Schema::create('contraindication_overrides', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('prescription_id');
            $table->ulid('patient_id');
            $table->ulid('medication_id');
            $table->ulid('contraindication_id');
            $table->string('condition', 120);
            $table->string('matched', 200);
            $table->string('reason', 300);
            $table->foreignUlid('overridden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->index(['patient_id', 'created_at']);
            $table->foreign(['organization_id', 'prescription_id'], 'contra_overrides_prescription_foreign')
                ->references(['organization_id', 'id'])->on('prescriptions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contraindication_overrides');
        Schema::dropIfExists('medication_contraindications');
    }
};
