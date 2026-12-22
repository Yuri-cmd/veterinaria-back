<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Numeradores (R8). `branch_key` (sede o vacío) existe para que el índice único funcione también sin sede:
 * MySQL no compara NULL en los índices únicos. `year` 0 = serie que no se reinicia cada año.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sequences', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUlid('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->char('branch_key', 26)->storedAs("coalesce(`branch_id`, '')");
            $table->string('type', 30);
            $table->unsignedSmallInteger('year')->default(0);
            $table->unsignedInteger('last_value')->default(0);
            $table->timestampsUtc();
            $table->unique(['organization_id', 'branch_key', 'type', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sequences');
    }
};
