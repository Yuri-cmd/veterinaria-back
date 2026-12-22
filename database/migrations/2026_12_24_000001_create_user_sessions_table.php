<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de sesiones abiertas por usuario. Las sesiones viven en Redis, que no permite listarlas por usuario:
 * esta tabla es solo el índice para mostrarlas y revocarlas. El id real de la sesión se guarda cifrado y se busca
 * por su huella.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_sessions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('session_hash', 64)->unique();
            $table->text('session_token');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('last_seen_at', 6);

            $table->index(['user_id', 'last_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_sessions');
    }
};
