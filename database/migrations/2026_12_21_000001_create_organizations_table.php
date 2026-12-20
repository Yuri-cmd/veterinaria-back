<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('legal_name', 200);
            $table->string('trade_name', 200)->nullable();
            $table->char('ruc', 11)->unique();
            $table->string('timezone', 64)->default('America/Lima');
            $table->char('currency', 3)->default('PEN');
            $table->string('locale', 10)->default('es-PE');
            $table->string('status', 20)->default('active');
            $table->timestampsUtc();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
