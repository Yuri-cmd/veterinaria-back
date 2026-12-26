<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Admisión: la llegada física del paciente, con cita o sin ella. Nada se borra: se cancela con motivo.
        Schema::create('admissions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('branch_id');
            $table->string('code', 30);
            $table->ulid('patient_id');
            $table->ulid('client_id');
            $table->ulid('appointment_id')->nullable();
            $table->ulid('service_id')->nullable();
            $table->ulid('staff_id')->nullable();
            $table->string('status', 20);
            $table->string('priority', 12);
            $table->string('visit_reason', 500)->nullable();
            $table->string('destination', 20)->nullable();
            $table->string('destination_note', 300)->nullable();
            $table->foreignUlid('destination_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('destination_at', 3)->nullable();
            $table->string('status_reason', 300)->nullable();
            $table->dateTime('arrived_at', 3);
            $table->dateTime('care_started_at', 3)->nullable();
            $table->dateTime('ended_at', 3)->nullable();
            $table->foreignUlid('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->lockVersion();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'code']);
            $table->unique('appointment_id');
            $table->index(['organization_id', 'branch_id', 'arrived_at']);
            $table->index(['patient_id', 'status']);
            $table->foreign(['organization_id', 'branch_id'])->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['organization_id', 'patient_id'])->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['organization_id', 'client_id'])->references(['organization_id', 'id'])->on('clients')->restrictOnDelete();
        });

        // Cada cambio de prioridad conserva su historial (quién, cuándo y por qué).
        Schema::create('admission_priority_changes', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('admission_id');
            $table->string('from_priority', 12)->nullable();
            $table->string('to_priority', 12);
            $table->string('note', 300)->nullable();
            $table->foreignUlid('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->index(['admission_id', 'created_at']);
            $table->foreign(['organization_id', 'admission_id'])->references(['organization_id', 'id'])->on('admissions')->restrictOnDelete();
        });

        // Signos vitales en unidades fijas (kg, °C, lpm, rpm, mmHg, %): reutilizables por la consulta y la hospitalización.
        Schema::create('vital_signs', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('patient_id');
            $table->ulid('admission_id')->nullable();
            $table->dateTime('measured_at', 3);
            $table->decimal('weight_kg', 6, 2)->nullable();
            $table->decimal('temperature_c', 4, 1)->nullable();
            $table->unsignedSmallInteger('heart_rate')->nullable();
            $table->unsignedSmallInteger('respiratory_rate')->nullable();
            $table->unsignedSmallInteger('bp_systolic')->nullable();
            $table->unsignedSmallInteger('bp_diastolic')->nullable();
            $table->unsignedTinyInteger('spo2')->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignUlid('measured_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->index(['patient_id', 'measured_at']);
            $table->index('admission_id');
            $table->foreign(['organization_id', 'patient_id'])->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
        });

        // Hoja de triaje: quién evaluó y cuándo. No diagnostica; solo ordena la atención.
        Schema::create('triage_assessments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('admission_id');
            $table->string('consciousness', 20)->nullable();
            $table->string('hydration', 20)->nullable();
            $table->string('mucous', 20)->nullable();
            $table->string('capillary_refill', 20)->nullable();
            $table->unsignedTinyInteger('pain')->nullable();
            $table->string('mobility', 20)->nullable();
            $table->string('breathing', 20)->nullable();
            $table->json('flags')->nullable();
            $table->string('observation', 1000)->nullable();
            $table->foreignUlid('assessed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('assessed_at', 3);
            $table->timestampsUtc();
            $table->index(['admission_id', 'assessed_at']);
            $table->foreign(['organization_id', 'admission_id'])->references(['organization_id', 'id'])->on('admissions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('triage_assessments');
        Schema::dropIfExists('vital_signs');
        Schema::dropIfExists('admission_priority_changes');
        Schema::dropIfExists('admissions');
    }
};
