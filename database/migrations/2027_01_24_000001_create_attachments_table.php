<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Archivos del paciente en disco privado. No se borran: se anulan con motivo.
        Schema::create('attachments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('branch_id');
            $table->ulid('patient_id');
            $table->ulid('encounter_id')->nullable();
            $table->string('category', 20);
            $table->string('original_name', 160);
            $table->string('mime', 60);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->string('path', 200);
            $table->string('scan_status', 10);
            $table->string('note', 300)->nullable();
            $table->foreignUlid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('voided_at', 6)->nullable();
            $table->foreignUlid('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 300)->nullable();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'id']);
            $table->index(['patient_id', 'encounter_id']);
            $table->foreign(['organization_id', 'branch_id'])->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['organization_id', 'patient_id'])->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
    }
};
