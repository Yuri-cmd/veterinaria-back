<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_contacts', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('client_id');
            $table->string('type', 10);
            $table->string('value', 190);
            // Teléfonos en E.164 (+51987654321) y correos en minúsculas: con esto se detectan duplicados y se busca.
            $table->string('normalized_value', 190);
            $table->string('label', 60)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestampsUtc();
            $table->foreign(['organization_id', 'client_id'])->references(['organization_id', 'id'])->on('clients')->cascadeOnDelete();
            $table->index(['organization_id', 'normalized_value']);
            $table->index('client_id');
        });

        DB::statement("ALTER TABLE client_contacts ADD CONSTRAINT client_contacts_type_check CHECK (type IN ('phone', 'whatsapp', 'email'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('client_contacts');
    }
};
