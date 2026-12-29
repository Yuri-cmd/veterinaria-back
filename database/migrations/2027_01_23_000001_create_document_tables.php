<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Plantilla vigente de la clínica; cada cambio de texto crea una versión y las anteriores no se tocan.
        Schema::create('document_templates', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('category', 20);
            $table->boolean('requires_signature')->default(false);
            $table->boolean('requires_credential')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('current_version')->default(1);
            $table->timestampsUtc();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'name']);
        });

        Schema::create('document_template_versions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('template_id');
            $table->unsignedSmallInteger('version');
            $table->text('body');
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->unique(['template_id', 'version']);
            $table->foreign(['organization_id', 'template_id'], 'doctplver_template_fk')->references(['organization_id', 'id'])->on('document_templates')->restrictOnDelete();
        });

        // Documento emitido: guarda el texto tal como salió (copia exacta) y su huella SHA-256.
        Schema::create('documents', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('branch_id');
            $table->string('code', 30)->nullable();
            $table->ulid('template_id');
            $table->unsignedSmallInteger('template_version');
            $table->ulid('patient_id');
            $table->string('title', 160);
            $table->text('body');
            $table->string('status', 15);
            $table->char('content_hash', 64)->nullable();
            $table->ulid('replaces_id')->nullable();
            $table->dateTime('issued_at', 6)->nullable();
            $table->foreignUlid('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('voided_at', 6)->nullable();
            $table->foreignUlid('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 300)->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->lockVersion();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'code']);
            $table->index(['patient_id', 'status']);
            $table->foreign(['organization_id', 'branch_id'])->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['organization_id', 'template_id'])->references(['organization_id', 'id'])->on('document_templates')->restrictOnDelete();
            $table->foreign(['organization_id', 'patient_id'])->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
        });

        // Firma simple en pantalla con su evidencia; no es una firma digital (D08).
        Schema::create('document_signatures', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('document_id');
            $table->ulid('client_id');
            $table->string('signer_name', 160);
            $table->string('signer_document', 40);
            $table->string('relationship', 40);
            $table->mediumText('image');
            $table->char('content_hash', 64);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 300)->nullable();
            $table->dateTime('signed_at', 6);
            $table->foreignUlid('captured_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->unique('document_id');
            $table->foreign(['organization_id', 'document_id'], 'docsig_document_fk')->references(['organization_id', 'id'])->on('documents')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_signatures');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('document_template_versions');
        Schema::dropIfExists('document_templates');
    }
};
