<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Texto propio de una sede: apunta a una versión de la plantilla. Quitarlo vuelve al texto general y no borra versiones.
        Schema::create('document_template_variants', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('template_id');
            $table->ulid('branch_id');
            $table->unsignedSmallInteger('current_version');
            $table->timestampsUtc();
            $table->unique(['template_id', 'branch_id']);
            $table->foreign(['organization_id', 'template_id'], 'doctplvar_template_fk')->references(['organization_id', 'id'])->on('document_templates')->restrictOnDelete();
            $table->foreign(['organization_id', 'branch_id'], 'doctplvar_branch_fk')->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_template_variants');
    }
};
