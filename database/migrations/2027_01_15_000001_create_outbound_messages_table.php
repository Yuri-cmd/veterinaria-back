<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bandeja de salida (outbox): todo mensaje a un cliente se registra aquí antes de enviarse. `idempotency_key`
        // es único por clínica, así que reintentar o correr dos veces el mismo proceso nunca duplica el mensaje (C09).
        // Un mensaje que no debe salir (paciente fallecido, sin consentimiento, sin correo) queda «suprimido» con su
        // motivo: se ve por qué no llegó. Nunca se borra.
        Schema::create('outbound_messages', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('branch_id')->nullable();
            $table->string('channel', 10);
            $table->string('template', 40);
            $table->string('idempotency_key', 160);
            $table->ulid('client_id')->nullable();
            $table->ulid('patient_id')->nullable();
            $table->string('subject_type', 60)->nullable();
            $table->ulid('subject_id')->nullable();
            $table->string('to_address', 190)->nullable();
            $table->string('to_name', 200)->nullable();
            $table->string('subject_line', 200)->nullable();
            $table->text('body')->nullable();
            $table->string('status', 12)->default('queued');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at', 3)->nullable();
            $table->dateTime('sent_at', 3)->nullable();
            $table->string('last_error', 300)->nullable();
            $table->string('suppression_reason', 40)->nullable();
            $table->boolean('is_manual')->default(false);
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['status', 'next_attempt_at']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbound_messages');
    }
};
