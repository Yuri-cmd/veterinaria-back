<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_addresses', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('client_id');
            $table->string('label', 60)->nullable();
            $table->string('line', 250);
            $table->char('ubigeo_code', 6)->nullable();
            $table->string('reference', 200)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestampsUtc();
            $table->foreign(['organization_id', 'client_id'])->references(['organization_id', 'id'])->on('clients')->cascadeOnDelete();
            $table->index('client_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_addresses');
    }
};
