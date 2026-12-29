<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Textos frecuentes para llenar una consulta (R18). Nunca incluyen examen, diagnósticos ni signos vitales.
        Schema::create('encounter_templates', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('name', 120);
            $table->json('fields');
            $table->boolean('is_active')->default(true);
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->index(['organization_id', 'is_active', 'name']);
        });

        // Lo traído de una consulta anterior queda señalado hasta que alguien lo cambie.
        Schema::table('clinical_encounters', function (Blueprint $table): void {
            $table->ulid('copied_from_id')->nullable()->after('closing_summary');
            $table->json('copied_fields')->nullable()->after('copied_from_id');
        });
    }

    public function down(): void
    {
        Schema::table('clinical_encounters', fn (Blueprint $table) => $table->dropColumn(['copied_from_id', 'copied_fields']));
        Schema::dropIfExists('encounter_templates');
    }
};
