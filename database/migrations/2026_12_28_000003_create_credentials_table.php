<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Credenciales profesionales (colegiatura CMVP). Prescribir, diagnosticar y firmar exigen una verificada y vigente
 * además del rol (§27).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credentials', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUlid('staff_id')->constrained('staff')->restrictOnDelete();
            $table->string('type', 20)->default('cmvp');
            $table->string('number', 30);
            $table->string('status', 20)->default('pending');
            $table->date('expires_at')->nullable();
            $table->dateTime('verified_at', 6)->nullable();
            $table->foreignUlid('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('verification_note', 500)->nullable();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'type', 'number']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credentials');
    }
};
