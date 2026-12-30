<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PDF archivado de un documento: uno al emitirlo y otro al firmarlo. Solo se agregan, nunca se reemplazan (D02).
        Schema::create('document_files', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('document_id');
            $table->string('kind', 10);
            $table->string('path', 200);
            $table->char('sha256', 64);
            $table->unsignedInteger('size');
            $table->timestampsUtc();
            $table->unique(['document_id', 'kind']);
            $table->foreign(['organization_id', 'document_id'], 'docfiles_document_fk')->references(['organization_id', 'id'])->on('documents')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_files');
    }
};
