<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Alergias y contraindicaciones. `substance_key` es el nombre normalizado (sin tildes ni mayúsculas): con él se
        // evitan duplicados y, en H03/H05, se cruza contra el principio activo de cada receta (R4).
        Schema::create('patient_allergies', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('patient_id');
            $table->string('category', 20);
            $table->string('substance', 120);
            $table->string('substance_key', 120);
            $table->string('severity', 20);
            $table->text('reaction')->nullable();
            $table->string('source', 20);
            $table->string('status', 20)->default('active');
            $table->string('status_reason', 200)->nullable();
            $table->dateTime('confirmed_at', 6)->nullable();
            $table->foreignUlid('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->lockVersion();
            $table->timestampsUtc();
            $table->index(['patient_id', 'status']);
            $table->index(['organization_id', 'category', 'substance_key']);
            $table->foreign(['organization_id', 'patient_id'])->references(['organization_id', 'id'])->on('patients')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_allergies');
    }
};
