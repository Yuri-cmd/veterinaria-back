<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Solo en pruebas: un registro de ejemplo para probar las piezas del Core sin depender de un módulo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_documents', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('title', 150);
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('draft');
            $table->lockVersion();
            $table->timestampsUtc();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_documents');
    }
};
