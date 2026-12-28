<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Consulta (§8): contexto, anamnesis, evaluación, plan y cierre. Cerrada es inmutable; se corrige con adenda.
        // `occurred_at` es cuándo pasó y `recorded_at` cuándo se registró, con el reloj del servidor (R3).
        Schema::create('clinical_encounters', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('branch_id');
            $table->string('code', 30);
            $table->ulid('patient_id');
            $table->ulid('client_id')->nullable();
            $table->ulid('admission_id')->nullable();
            $table->ulid('appointment_id')->nullable();
            $table->ulid('staff_id');
            $table->string('kind', 20);
            $table->string('status', 20);
            $table->dateTime('occurred_at', 6);
            $table->dateTime('recorded_at', 6);
            $table->boolean('is_late')->default(false);
            $table->string('late_reason', 300)->nullable();
            $table->string('reason', 500)->nullable();
            // Anamnesis: lo que cuenta quien trae al paciente. Cada dato es «reportado»; lo observado va en el examen.
            $table->string('reported_by', 20)->nullable();
            $table->text('an_onset')->nullable();
            $table->text('an_evolution')->nullable();
            $table->text('an_symptoms')->nullable();
            $table->text('an_diet')->nullable();
            $table->text('an_water')->nullable();
            $table->text('an_elimination')->nullable();
            $table->text('an_behavior')->nullable();
            $table->text('an_exposure')->nullable();
            $table->text('an_previous_meds')->nullable();
            // Evaluación y plan (los diagnósticos estructurados llegan en su propia tabla).
            $table->text('assessment')->nullable();
            $table->string('severity', 20)->nullable();
            $table->string('prognosis', 20)->nullable();
            $table->text('plan')->nullable();
            $table->text('restricted_note')->nullable();
            $table->text('closing_summary')->nullable();
            $table->dateTime('closed_at', 6)->nullable();
            $table->foreignUlid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->lockVersion();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'code']);
            $table->unique('admission_id');
            $table->index(['patient_id', 'occurred_at']);
            $table->index(['organization_id', 'branch_id', 'status']);
            $table->foreign(['organization_id', 'branch_id'])->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['organization_id', 'patient_id'])->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['organization_id', 'client_id'])->references(['organization_id', 'id'])->on('clients')->restrictOnDelete();
        });

        // Examen físico: una fila por ítem. «No evaluado» es el valor inicial y nunca se presume «normal».
        Schema::create('encounter_exam_items', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('encounter_id');
            $table->string('section', 10);
            $table->string('item', 30);
            $table->string('status', 15);
            $table->string('source', 10)->default('observed');
            $table->text('finding')->nullable();
            $table->timestampsUtc();
            $table->unique(['encounter_id', 'section', 'item']);
            $table->foreign(['organization_id', 'encounter_id'])->references(['organization_id', 'id'])->on('clinical_encounters')->restrictOnDelete();
        });

        // Adenda: la única forma de corregir una consulta cerrada. Se conserva quién, cuándo y por qué.
        Schema::create('encounter_addenda', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('encounter_id');
            $table->string('reason', 300);
            $table->text('body');
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->index(['encounter_id', 'created_at']);
            $table->foreign(['organization_id', 'encounter_id'])->references(['organization_id', 'id'])->on('clinical_encounters')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('encounter_addenda');
        Schema::dropIfExists('encounter_exam_items');
        Schema::dropIfExists('clinical_encounters');
    }
};
