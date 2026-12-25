<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('kind', 10);
            $table->string('full_name', 200);
            $table->string('trade_name', 200)->nullable();
            $table->string('document_type', 60);
            $table->string('document_number', 20);
            // Nombre normalizado (sin tildes, minúsculas, palabras ordenadas): "Pérez, José" y "Jose Perez" dan la misma clave.
            $table->string('name_key', 200);
            // Texto de búsqueda normalizado (nombre, documento, teléfonos, correos). Sin tildes y con FULLTEXT ngram (R9).
            $table->text('search_text')->collation('utf8mb4_0900_ai_ci');
            $table->string('status', 20)->default('active');
            $table->string('preferred_channel', 20)->nullable();
            $table->string('preferred_schedule', 200)->nullable();
            // El consentimiento para avisos operativos (citas, resultados) es independiente del de marketing.
            $table->boolean('operational_opt_in')->default(true);
            $table->boolean('marketing_opt_in')->default(false);
            $table->dateTime('marketing_opt_in_at', 6)->nullable();
            $table->lockVersion();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'document_type', 'document_number']);
            $table->index(['organization_id', 'name_key']);
            $table->index(['organization_id', 'status']);
        });

        DB::statement("ALTER TABLE clients ADD CONSTRAINT clients_kind_check CHECK (kind IN ('person', 'company'))");
        DB::statement("ALTER TABLE clients ADD CONSTRAINT clients_status_check CHECK (status IN ('active', 'inactive'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('clients');
    }
};
