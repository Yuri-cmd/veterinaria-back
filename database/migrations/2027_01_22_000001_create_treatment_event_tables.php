<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lo recetado, lo entregado y lo efectivamente administrado son tres hechos distintos (C04): cada uno tiene su tabla
        // y registrar uno nunca crea los otros. Los registros solo se agregan; un error se anula con motivo.
        Schema::create('medication_dispensations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('branch_id');
            $table->ulid('prescription_id');
            $table->ulid('prescription_item_id');
            $table->ulid('patient_id');
            $table->decimal('quantity', 10, 2);
            $table->string('quantity_unit', 20);
            $table->string('note', 300)->nullable();
            $table->dateTime('dispensed_at', 6);
            $table->foreignUlid('dispensed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->index(['prescription_id', 'dispensed_at']);
            $table->index('prescription_item_id');
            $table->foreign(['organization_id', 'branch_id'], 'meddisp_branch_fk')->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['organization_id', 'prescription_id'], 'meddisp_prescription_fk')->references(['organization_id', 'id'])->on('prescriptions')->restrictOnDelete();
            $table->foreign(['organization_id', 'patient_id'], 'meddisp_patient_fk')->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
        });

        Schema::create('medication_administrations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('branch_id');
            $table->ulid('prescription_id');
            $table->ulid('prescription_item_id');
            $table->ulid('patient_id');
            $table->ulid('encounter_id')->nullable();
            $table->string('status', 10);
            $table->dateTime('administered_at', 6);
            $table->decimal('dose_amount', 10, 3)->nullable();
            $table->string('dose_unit', 20)->nullable();
            $table->string('route', 20)->nullable();
            $table->string('reason', 300)->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignUlid('administered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('voided_at', 6)->nullable();
            $table->foreignUlid('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 300)->nullable();
            $table->timestampsUtc();
            $table->index(['prescription_id', 'administered_at']);
            $table->index('prescription_item_id');
            $table->index(['patient_id', 'administered_at']);
            $table->foreign(['organization_id', 'branch_id'], 'medadm_branch_fk')->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['organization_id', 'prescription_id'], 'medadm_prescription_fk')->references(['organization_id', 'id'])->on('prescriptions')->restrictOnDelete();
            $table->foreign(['organization_id', 'patient_id'], 'medadm_patient_fk')->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medication_administrations');
        Schema::dropIfExists('medication_dispensations');
    }
};
