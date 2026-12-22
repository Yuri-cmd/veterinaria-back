<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Catálogo genérico (§29). Sin organización = elemento del sistema. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_items', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->char('org_key', 26)->storedAs("coalesce(`organization_id`, '')");
            $table->string('catalog', 40);
            $table->string('code', 60);
            $table->string('name', 150);
            $table->string('parent_code', 60)->nullable();
            $table->json('attributes_json')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->lockVersion();
            $table->timestampsUtc();
            $table->unique(['org_key', 'catalog', 'code']);
            $table->index(['catalog', 'parent_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_items');
    }
};
