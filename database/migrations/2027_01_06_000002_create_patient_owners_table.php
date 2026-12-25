<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_owners', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('patient_id');
            $table->ulid('client_id');
            // Titular: quien responde por el paciente. Los demás vínculos (familiar, cuidador…) tienen permisos propios.
            $table->boolean('is_primary')->default(false);
            $table->string('relationship', 30)->default('owner');
            // Recoger ≠ recibir información ≠ recibir resultados ≠ autorizar procedimientos.
            $table->boolean('can_pick_up')->default(false);
            $table->boolean('can_receive_info')->default(false);
            $table->boolean('can_receive_results')->default(false);
            $table->boolean('can_authorize_procedures')->default(false);
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->timestampsUtc();
            $table->unique(['patient_id', 'client_id']);
            $table->foreign(['organization_id', 'patient_id'])->references(['organization_id', 'id'])->on('patients')->cascadeOnDelete();
            $table->foreign(['organization_id', 'client_id'])->references(['organization_id', 'id'])->on('clients')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_owners');
    }
};
