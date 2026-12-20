<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Cifrados con la clave de la aplicación (cast `encrypted`): nunca se guardan en claro.
            $table->text('mfa_secret')->nullable()->after('remember_token');
            // Nulo mientras el alta está pendiente de confirmar con un primer código.
            $table->dateTime('mfa_enabled_at', 6)->nullable()->after('mfa_secret');
            // Huellas (HMAC) de los códigos de recuperación aún sin usar.
            $table->text('mfa_recovery_codes')->nullable()->after('mfa_enabled_at');
            // Último intervalo TOTP aceptado: impide reutilizar un código (reproducción).
            $table->unsignedBigInteger('mfa_last_timestep')->nullable()->after('mfa_recovery_codes');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['mfa_secret', 'mfa_enabled_at', 'mfa_recovery_codes', 'mfa_last_timestep']);
        });
    }
};
