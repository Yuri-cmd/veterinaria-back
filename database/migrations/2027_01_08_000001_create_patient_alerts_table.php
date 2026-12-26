<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Alertas manuales: riesgos de manejo y restricciones que el personal debe ver antes de atender al paciente.
        // Las alertas de alergia y de enfermedad crónica NO se guardan aquí: se derivan de las alergias y antecedentes
        // vigentes, para que no puedan quedar desactualizadas. Nada se borra: lo erróneo se marca con su motivo.
        Schema::create('patient_alerts', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('patient_id');
            $table->string('kind', 20);
            $table->string('severity', 10);
            $table->string('title', 120);
            $table->string('detail', 500)->nullable();
            $table->string('status', 20)->default('active');
            $table->string('status_reason', 200)->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->lockVersion();
            $table->timestampsUtc();
            $table->index(['patient_id', 'status']);
            $table->foreign(['organization_id', 'patient_id'])->references(['organization_id', 'id'])->on('patients')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_alerts');
    }
};
