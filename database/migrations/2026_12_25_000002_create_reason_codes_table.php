<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Motivos de catálogo (R15). Sin organización = motivo del sistema. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reason_codes', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->char('org_key', 26)->storedAs("coalesce(`organization_id`, '')");
            $table->string('category', 40);
            $table->string('code', 40);
            $table->string('label', 150);
            $table->boolean('requires_note')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestampsUtc();
            $table->unique(['org_key', 'category', 'code']);
            $table->index(['category', 'organization_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reason_codes');
    }
};
