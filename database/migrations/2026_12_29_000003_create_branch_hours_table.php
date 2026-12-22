<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Horario de atención por sede: uno o más tramos por día (1 = lunes … 7 = domingo), en hora local de la clínica. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_hours', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('branch_id');
            $table->unsignedTinyInteger('weekday');
            $table->time('opens_at');
            $table->time('closes_at');
            $table->foreign(['organization_id', 'branch_id'])->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
            $table->unique(['branch_id', 'weekday', 'opens_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_hours');
    }
};
