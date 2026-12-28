<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catálogo de medicamentos de la clínica (D09). El principio activo normalizado alimenta el bloqueo por alergia (R4).
        Schema::create('medications', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('active_ingredient', 160);
            $table->string('active_ingredient_key', 160);
            $table->string('form', 40);
            $table->string('concentration', 60)->nullable();
            $table->string('presentation', 100)->nullable();
            $table->boolean('is_controlled')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestampsUtc();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'name', 'form', 'concentration']);
            $table->index(['organization_id', 'active_ingredient_key']);
        });

        // Receta. El número legal se asigna al emitir (los borradores no consumen correlativo) y se conserva si se anula;
        // modificar una emitida crea una versión nueva con el mismo número (R8, C16).
        Schema::create('prescriptions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('branch_id');
            $table->string('code', 30)->nullable();
            $table->unsignedSmallInteger('version')->default(1);
            $table->ulid('replaces_id')->nullable();
            $table->ulid('patient_id');
            $table->ulid('encounter_id')->nullable();
            $table->ulid('staff_id');
            $table->string('status', 15);
            $table->decimal('weight_kg', 6, 2)->nullable();
            $table->dateTime('weight_measured_at', 6)->nullable();
            $table->string('weight_source', 20)->nullable();
            $table->text('instructions')->nullable();
            $table->dateTime('issued_at', 6)->nullable();
            $table->foreignUlid('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('voided_at', 6)->nullable();
            $table->foreignUlid('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 300)->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->lockVersion();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'code', 'version']);
            $table->index(['patient_id', 'status']);
            $table->index('encounter_id');
            $table->foreign(['organization_id', 'branch_id'])->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['organization_id', 'patient_id'])->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
        });

        // Posología estructurada: cantidades y unidades del catálogo, nunca texto libre en la dosis (R4).
        Schema::create('prescription_items', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('prescription_id');
            $table->ulid('medication_id');
            $table->decimal('dose_amount', 10, 3);
            $table->string('dose_unit', 20);
            $table->string('route', 20);
            $table->unsignedSmallInteger('frequency_hours')->nullable();
            $table->unsignedSmallInteger('duration_days')->nullable();
            $table->decimal('quantity', 8, 2)->nullable();
            $table->string('quantity_unit', 20)->nullable();
            $table->string('instructions', 300)->nullable();
            $table->json('calculation')->nullable();
            $table->timestampsUtc();
            $table->index('prescription_id');
            $table->foreign(['organization_id', 'prescription_id'])->references(['organization_id', 'id'])->on('prescriptions')->restrictOnDelete();
            $table->foreign(['organization_id', 'medication_id'])->references(['organization_id', 'id'])->on('medications')->restrictOnDelete();
        });

        // Quien prescribe a pesar de una alergia deja motivo y firma; queda aparte para poder auditarlo (C14).
        Schema::create('allergy_overrides', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('prescription_id');
            $table->ulid('patient_id');
            $table->ulid('allergy_id');
            $table->ulid('medication_id');
            $table->string('reason', 300);
            $table->foreignUlid('overridden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->index(['patient_id', 'created_at']);
            $table->foreign(['organization_id', 'prescription_id'])->references(['organization_id', 'id'])->on('prescriptions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('allergy_overrides');
        Schema::dropIfExists('prescription_items');
        Schema::dropIfExists('prescriptions');
        Schema::dropIfExists('medications');
    }
};
