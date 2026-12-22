<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Módulos contratados por organización (R5). `enabled = false` = contratado antes y ahora en solo lectura. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_features', function (Blueprint $table): void {
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('feature', 40);
            $table->boolean('enabled')->default(true);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->primary(['organization_id', 'feature']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_features');
    }
};
