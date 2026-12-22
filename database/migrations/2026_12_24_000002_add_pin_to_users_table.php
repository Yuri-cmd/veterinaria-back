<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PIN personal para desbloquear la pantalla en estaciones compartidas (R13). Se guarda solo su hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('pin_hash')->nullable()->after('mfa_last_timestep');
            $table->dateTime('pin_set_at', 6)->nullable()->after('pin_hash');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['pin_hash', 'pin_set_at']);
        });
    }
};
