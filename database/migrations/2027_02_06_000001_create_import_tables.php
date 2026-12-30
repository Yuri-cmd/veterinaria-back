<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Importador de datos (R16): cada lote y lo que creó. `import_records` es la marca de origen «migración». */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUlid('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->string('type', 20);
            $table->string('file_name', 200);
            $table->string('status', 20);
            $table->unsignedInteger('imported_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('error_count')->default(0);
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'id'], 'importbatch_org_uq');
        });

        Schema::create('import_records', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('batch_id');
            $table->unsignedInteger('row_number');
            $table->string('entity_type', 30);
            $table->ulid('entity_id');
            $table->dateTime('reverted_at', 6)->nullable();
            $table->timestampsUtc();
            $table->index(['entity_type', 'entity_id'], 'importrec_entity_idx');
            $table->foreign(['organization_id', 'batch_id'], 'importrec_batch_fk')->references(['organization_id', 'id'])->on('import_batches')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_records');
        Schema::dropIfExists('import_batches');
    }
};
