<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Antecedentes del paciente con su fuente y, cuando un profesional los verifica, quién y cuándo los confirmó.
        // Nunca se borran: lo registrado por error pasa a «entered_in_error» con su motivo.
        Schema::create('patient_history_items', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('patient_id');
            $table->string('kind', 20);
            $table->string('title', 200);
            $table->text('detail')->nullable();
            $table->date('occurred_on')->nullable();
            $table->string('source', 20);
            $table->string('status', 20)->default('active');
            $table->string('status_reason', 200)->nullable();
            $table->dateTime('confirmed_at', 6)->nullable();
            $table->foreignUlid('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->lockVersion();
            $table->timestampsUtc();
            $table->index(['patient_id', 'status']);
            $table->foreign(['organization_id', 'patient_id'])->references(['organization_id', 'id'])->on('patients')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_history_items');
    }
};
