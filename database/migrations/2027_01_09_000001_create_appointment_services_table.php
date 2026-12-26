<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Servicios que se pueden agendar (consulta, vacunación, baño…): cuánto dura cada uno, cuánto se reserva
        // después para limpiar o preparar y qué tipo de recurso necesita. Se desactivan, no se borran.
        Schema::create('appointment_services', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('name', 80);
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedSmallInteger('buffer_minutes')->default(0);
            $table->string('resource_type', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->lockVersion();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'name']);
            $table->unique(['organization_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_services');
    }
};
