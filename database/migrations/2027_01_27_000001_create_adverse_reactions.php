<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Farmacovigilancia interna: no se borran, una anotada por error se anula con motivo.
        Schema::create('adverse_reactions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('patient_id');
            $table->ulid('medication_id');
            $table->foreignUlid('prescription_id')->nullable()->constrained('prescriptions')->restrictOnDelete();
            $table->string('severity', 20);
            $table->text('description');
            $table->date('occurred_on');
            $table->foreignUlid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('voided_at', 6)->nullable();
            $table->foreignUlid('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 200)->nullable();
            $table->timestampsUtc();
            $table->index(['patient_id', 'voided_at'], 'reaction_patient_idx');
            $table->foreign(['organization_id', 'patient_id'], 'reaction_patient_fk')->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['organization_id', 'medication_id'], 'reaction_medication_fk')->references(['organization_id', 'id'])->on('medications')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adverse_reactions');
    }
};
