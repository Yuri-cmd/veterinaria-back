<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ficha del personal (§27). Puede o no tener usuario de acceso; la baja nunca borra la ficha (C12). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUlid('user_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->string('full_name', 150);
            $table->string('document_type', 60);
            $table->string('document_number', 20);
            $table->string('job_title', 100)->nullable();
            $table->string('status', 20)->default('active');
            $table->date('hired_at')->nullable();
            $table->dateTime('terminated_at', 6)->nullable();
            $table->string('termination_note', 500)->nullable();
            $table->foreignUlid('terminated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->lockVersion();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'document_type', 'document_number']);
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff');
    }
};
