<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Áreas de una sede (consulta, hospitalización, quirófano…). La FK compuesta impide apuntar a la sede de otra clínica. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('areas', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('branch_id');
            $table->string('name', 100);
            $table->string('code', 20);
            $table->string('kind', 30);
            $table->boolean('is_active')->default(true);
            $table->lockVersion();
            $table->timestampsUtc();
            $table->foreign(['organization_id', 'branch_id'])->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
            $table->unique(['branch_id', 'code']);
            $table->unique(['organization_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('areas');
    }
};
