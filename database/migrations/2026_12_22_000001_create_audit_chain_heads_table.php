<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Una fila por cadena (una por organización, más "platform"). Sirve para serializar las escrituras
        // (SELECT ... FOR UPDATE) y para detectar que alguien recortó el final de la bitácora.
        Schema::create('audit_chain_heads', function (Blueprint $table): void {
            $table->string('chain', 26)->primary();
            $table->unsignedBigInteger('last_seq')->default(0);
            $table->char('last_hash', 64);
            $table->dateTime('updated_at', 6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_chain_heads');
    }
};
