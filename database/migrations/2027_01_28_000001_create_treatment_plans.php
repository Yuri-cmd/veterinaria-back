<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('treatment_plans', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('patient_id');
            $table->foreignUlid('encounter_id')->nullable()->constrained('clinical_encounters')->restrictOnDelete();
            $table->foreignUlid('prescription_id')->nullable()->constrained('prescriptions')->restrictOnDelete();
            $table->string('title', 160);
            $table->text('instructions')->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->date('next_control_on')->nullable();
            $table->string('status', 20);
            $table->string('status_reason', 200)->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestampsUtc();
            $table->unique(['organization_id', 'id']);
            $table->index(['patient_id', 'status'], 'plan_patient_idx');
            $table->foreign(['organization_id', 'patient_id'], 'plan_patient_fk')->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
        });

        // Historial del plan: seguimientos, cambios de estado y modificaciones. Solo se agrega.
        Schema::create('treatment_plan_events', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('treatment_plan_id');
            $table->string('kind', 20);
            $table->string('status', 20)->nullable();
            $table->string('adherence', 10)->nullable();
            $table->text('note')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->foreign(['organization_id', 'treatment_plan_id'], 'plan_event_plan_fk')->references(['organization_id', 'id'])->on('treatment_plans')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('treatment_plan_events');
        Schema::dropIfExists('treatment_plans');
    }
};
