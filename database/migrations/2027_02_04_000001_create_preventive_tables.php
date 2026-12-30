<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Vacunas y desparasitación (§12). La clínica define productos y protocolos: no se siembra ninguna periodicidad. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('preventive_products', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('kind', 20);
            $table->json('species');
            $table->string('manufacturer', 120)->nullable();
            $table->string('route', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsUtc();
            $table->unique(['organization_id', 'name'], 'prevproduct_name_uq');
            $table->unique(['organization_id', 'id'], 'prevproduct_org_uq');
        });

        Schema::create('preventive_protocols', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('product_id');
            $table->string('name', 120);
            $table->string('species', 20);
            $table->unsignedSmallInteger('min_age_weeks')->nullable();
            $table->unsignedTinyInteger('series_doses')->default(1);
            $table->unsignedSmallInteger('dose_interval_days')->nullable();
            $table->unsignedSmallInteger('booster_interval_days')->nullable();
            $table->string('condition_note', 200)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsUtc();
            $table->unique(['organization_id', 'id'], 'prevprotocol_org_uq');
            $table->foreign(['organization_id', 'product_id'], 'prevprotocol_product_fk')->references(['organization_id', 'id'])->on('preventive_products')->restrictOnDelete();
        });

        Schema::create('preventive_applications', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->ulid('patient_id');
            $table->ulid('product_id');
            $table->foreignUlid('protocol_id')->nullable()->constrained('preventive_protocols')->restrictOnDelete();
            $table->string('product_name', 120);
            $table->string('kind', 20);
            $table->date('applied_on');
            $table->unsignedTinyInteger('dose_number');
            $table->string('dose', 40)->nullable();
            $table->string('route', 40)->nullable();
            $table->string('site', 80)->nullable();
            $table->string('lot', 60)->nullable();
            $table->date('expires_on')->nullable();
            $table->decimal('weight_kg', 7, 3)->nullable();
            // Aplicada en otro lugar (antecedente declarado): no la firma la clínica.
            $table->boolean('is_external')->default(false);
            $table->foreignUlid('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->dateTime('voided_at', 6)->nullable();
            $table->foreignUlid('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 200)->nullable();
            $table->timestampsUtc();
            $table->index(['patient_id', 'product_id', 'applied_on'], 'prevapp_patient_idx');
            $table->foreign(['organization_id', 'patient_id'], 'prevapp_patient_fk')->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['organization_id', 'product_id'], 'prevapp_product_fk')->references(['organization_id', 'id'])->on('preventive_products')->restrictOnDelete();
        });

        Schema::create('preventive_schedules', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->ulid('patient_id');
            $table->ulid('product_id');
            $table->date('due_on');
            $table->dateTime('confirmed_at', 6)->nullable();
            $table->string('status', 12)->default('pending');
            $table->foreignUlid('source_application_id')->nullable()->constrained('preventive_applications')->restrictOnDelete();
            $table->foreignUlid('closed_by_application_id')->nullable()->constrained('preventive_applications')->restrictOnDelete();
            $table->string('reason', 200)->nullable();
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            // Un solo refuerzo pendiente por paciente y producto.
            $table->string('open_key', 60)->nullable()->storedAs("IF(status = 'pending', CONCAT(patient_id, ':', product_id), NULL)");
            $table->unique('open_key', 'prevschedule_open_uq');
            $table->index(['branch_id', 'status', 'due_on'], 'prevschedule_due_idx');
            $table->foreign(['organization_id', 'patient_id'], 'prevschedule_patient_fk')->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['organization_id', 'product_id'], 'prevschedule_product_fk')->references(['organization_id', 'id'])->on('preventive_products')->restrictOnDelete();
        });

        Schema::create('preventive_reactions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('patient_id');
            $table->foreignUlid('application_id')->constrained('preventive_applications')->restrictOnDelete();
            $table->string('severity', 20);
            $table->text('description');
            $table->text('management')->nullable();
            $table->date('occurred_on');
            $table->foreignUlid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->foreign(['organization_id', 'patient_id'], 'prevreaction_patient_fk')->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['preventive_reactions', 'preventive_schedules', 'preventive_applications', 'preventive_protocols', 'preventive_products'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
