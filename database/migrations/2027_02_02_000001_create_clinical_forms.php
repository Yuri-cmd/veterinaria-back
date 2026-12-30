<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Campos adicionales de la consulta que define la clínica, según especie, especialidad y tipo. No se siembra ninguno.
        Schema::create('clinical_forms', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('name', 80);
            $table->json('species')->nullable();
            $table->json('kinds')->nullable();
            $table->string('specialty_code', 60)->nullable();
            $table->json('fields');
            $table->boolean('is_active')->default(true);
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'id']);
        });

        // Lo respondido. Guarda también la etiqueta y la unidad del momento: cambiar el formulario no reescribe consultas.
        Schema::create('encounter_form_values', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('encounter_id');
            $table->ulid('form_id');
            $table->string('field_key', 40);
            $table->string('form_name', 80);
            $table->string('label', 80);
            $table->string('type', 10);
            $table->string('unit', 20)->nullable();
            $table->text('value');
            $table->timestampsUtc();
            $table->unique(['encounter_id', 'form_id', 'field_key'], 'encounter_form_values_field_unique');
            $table->foreign(['organization_id', 'encounter_id'], 'form_values_encounter_foreign')->references(['organization_id', 'id'])->on('clinical_encounters')->restrictOnDelete();
            $table->foreign(['organization_id', 'form_id'], 'form_values_form_foreign')->references(['organization_id', 'id'])->on('clinical_forms')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('encounter_form_values');
        Schema::dropIfExists('clinical_forms');
    }
};
