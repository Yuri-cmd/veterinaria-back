<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catálogo de diagnósticos de la clínica (§10). Se desactiva o se sustituye, nunca se borra si alguien lo usó.
        Schema::create('diagnoses', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('name', 160);
            $table->json('synonyms')->nullable();
            $table->string('classification', 20);
            $table->json('species')->nullable();
            $table->boolean('is_zoonotic')->default(false);
            $table->string('risk', 10)->default('low');
            $table->boolean('is_active')->default(true);
            $table->ulid('replaced_by')->nullable();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'name']);
            $table->index(['organization_id', 'is_active']);
        });

        // Diagnóstico dentro de una consulta: presuntivo, diferencial o confirmado. Seleccionarlo no genera receta.
        Schema::create('encounter_diagnoses', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('encounter_id');
            $table->ulid('diagnosis_id');
            $table->string('type', 15);
            $table->boolean('is_primary')->default(false);
            $table->string('note', 300)->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->unique(['encounter_id', 'diagnosis_id']);
            $table->foreign(['organization_id', 'encounter_id'])->references(['organization_id', 'id'])->on('clinical_encounters')->restrictOnDelete();
            $table->foreign(['organization_id', 'diagnosis_id'])->references(['organization_id', 'id'])->on('diagnoses')->restrictOnDelete();
        });

        // Lista de problemas del paciente: lo confirmado queda activo hasta que alguien lo resuelve.
        Schema::create('patient_diagnoses', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('patient_id');
            $table->ulid('diagnosis_id');
            $table->string('status', 10);
            $table->date('onset_date');
            $table->date('resolved_on')->nullable();
            $table->ulid('source_encounter_id')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->index(['patient_id', 'status']);
            $table->foreign(['organization_id', 'patient_id'])->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['organization_id', 'diagnosis_id'])->references(['organization_id', 'id'])->on('diagnoses')->restrictOnDelete();
        });

        // Los signos vitales de la consulta se guardan con la misma tabla que los del triaje.
        Schema::table('vital_signs', function (Blueprint $table): void {
            $table->ulid('encounter_id')->nullable()->after('admission_id');
            $table->index('encounter_id');
        });
    }

    public function down(): void
    {
        Schema::table('vital_signs', function (Blueprint $table): void {
            $table->dropIndex(['encounter_id']);
            $table->dropColumn('encounter_id');
        });
        Schema::dropIfExists('patient_diagnoses');
        Schema::dropIfExists('encounter_diagnoses');
        Schema::dropIfExists('diagnoses');
    }
};
