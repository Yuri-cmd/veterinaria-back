<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Citas. `starts_at`/`ends_at` en UTC; `blocks_until` = fin + tiempo de preparación del servicio: hasta ahí
        // quedan ocupados el profesional y el recurso. Una cita nunca se borra: se cancela, se reprograma o queda como
        // inasistencia, con su motivo.
        Schema::create('appointments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('branch_id');
            $table->string('code', 30);
            $table->ulid('patient_id');
            $table->ulid('client_id');
            $table->ulid('service_id');
            $table->ulid('staff_id')->nullable();
            $table->ulid('resource_id')->nullable();
            $table->dateTime('starts_at', 3);
            $table->dateTime('ends_at', 3);
            $table->dateTime('blocks_until', 3);
            $table->string('status', 20);
            $table->string('status_reason', 300)->nullable();
            $table->string('visit_reason', 500)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->string('priority', 10)->default('normal');
            $table->string('channel', 20)->default('phone');
            $table->ulid('rescheduled_from_id')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->lockVersion();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'branch_id', 'starts_at']);
            $table->index(['staff_id', 'starts_at']);
            $table->index(['resource_id', 'starts_at']);
            $table->index(['patient_id', 'starts_at']);
            $table->foreign(['organization_id', 'branch_id'])->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['organization_id', 'patient_id'])->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['organization_id', 'client_id'])->references(['organization_id', 'id'])->on('clients')->restrictOnDelete();
            $table->foreign(['organization_id', 'service_id'])->references(['organization_id', 'id'])->on('appointment_services')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
