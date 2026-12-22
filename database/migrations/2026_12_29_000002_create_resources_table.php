<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Recursos reservables de una sede: consultorios, quirófanos, camas, jaulas, equipos. Exclusivo = una reserva a la vez. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resources', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('branch_id');
            $table->ulid('area_id')->nullable();
            $table->string('name', 100);
            $table->string('code', 20);
            $table->string('type', 30);
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->boolean('is_exclusive')->default(true);
            $table->boolean('is_active')->default(true);
            $table->lockVersion();
            $table->timestampsUtc();
            $table->foreign(['organization_id', 'branch_id'])->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['organization_id', 'area_id'])->references(['organization_id', 'id'])->on('areas')->restrictOnDelete();
            $table->unique(['branch_id', 'code']);
            $table->index(['branch_id', 'type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resources');
    }
};
