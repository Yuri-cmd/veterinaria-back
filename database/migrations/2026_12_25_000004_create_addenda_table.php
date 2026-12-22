<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Adendas polimórficas: correcciones de registros cerrados con motivo, autor y fecha. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addenda', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('addendable_type', 100);
            $table->char('addendable_id', 26);
            $table->foreignUlid('reason_code_id')->constrained('reason_codes')->restrictOnDelete();
            $table->text('body');
            $table->foreignUlid('author_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('created_at', 6);
            $table->index(['addendable_type', 'addendable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addenda');
    }
};
