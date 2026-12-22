<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Especialidades del personal: códigos del catálogo `specialty`. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_specialties', function (Blueprint $table): void {
            $table->foreignUlid('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('specialty_code', 60);
            $table->primary(['staff_id', 'specialty_code']);
            $table->index(['organization_id', 'specialty_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_specialties');
    }
};
