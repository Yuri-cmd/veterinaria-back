<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // El peso es una serie de eventos fechados, no un campo del paciente: la dosis y la evolución dependen del histórico.
        Schema::create('patient_weights', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('patient_id');
            $table->decimal('weight_kg', 7, 3);
            $table->dateTime('measured_at', 6);
            $table->foreignUlid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->timestampsUtc();
            $table->index(['patient_id', 'measured_at']);
            $table->foreign(['organization_id', 'patient_id'])->references(['organization_id', 'id'])->on('patients')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_weights');
    }
};
