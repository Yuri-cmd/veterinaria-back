<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sin llaves foráneas a propósito: la bitácora debe sobrevivir a la baja de usuarios, sedes u organizaciones.
        // old_values/new_values son texto (no JSON) para conservar los bytes exactos que entran al hash: el tipo JSON
        // de MySQL reordena las claves y rompería la verificación.
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('chain', 26);
            $table->unsignedBigInteger('seq');
            $table->char('organization_id', 26)->nullable();
            $table->char('branch_id', 26)->nullable();
            $table->char('user_id', 26)->nullable();
            $table->string('action', 100);
            $table->string('auditable_type', 150)->nullable();
            $table->string('auditable_id', 64)->nullable();
            $table->longText('old_values')->nullable();
            $table->longText('new_values')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('request_id', 64)->nullable();
            $table->dateTime('occurred_at', 6);
            $table->char('prev_hash', 64);
            $table->char('hash', 64);

            $table->unique(['chain', 'seq']);
            $table->index(['organization_id', 'occurred_at']);
            $table->index(['organization_id', 'auditable_type', 'auditable_id']);
            $table->index(['organization_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
