<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ubigeo INEI: dato nacional, sin organización. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ubigeos', function (Blueprint $table): void {
            $table->char('code', 6)->primary();
            $table->string('name', 120);
            $table->string('level', 12);
            $table->char('parent_code', 6)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ubigeos');
    }
};
