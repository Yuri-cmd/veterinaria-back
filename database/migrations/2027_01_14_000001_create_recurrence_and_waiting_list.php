<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Recurrencia simple: las citas de una serie comparten `series_id` y guardan su posición ("3 de 6"). Cada una
        // es una cita normal e independiente (se confirma, cancela o reprograma sola).
        Schema::table('appointments', function (Blueprint $table): void {
            $table->ulid('series_id')->nullable()->after('rescheduled_from_id');
            $table->unsignedTinyInteger('series_position')->nullable()->after('series_id');
            $table->unsignedTinyInteger('series_total')->nullable()->after('series_position');
            $table->index(['series_id', 'starts_at']);
        });

        // Lista de espera: quien quiere cita y aún no hay horario. Al agendar se convierte en cita (`appointment_id`).
        Schema::create('waiting_list_entries', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('branch_id');
            $table->ulid('patient_id');
            $table->ulid('client_id');
            $table->ulid('service_id');
            $table->ulid('staff_id')->nullable();
            $table->date('preferred_from');
            $table->date('preferred_to')->nullable();
            $table->string('time_of_day', 10)->default('any');
            $table->string('priority', 10)->default('normal');
            $table->string('notes', 500)->nullable();
            $table->string('status', 10)->default('waiting');
            $table->string('status_reason', 300)->nullable();
            $table->ulid('appointment_id')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->lockVersion();
            $table->timestampsUtc();
            $table->index(['organization_id', 'branch_id', 'status', 'created_at'], 'waiting_list_branch_status_idx');
            $table->index(['patient_id', 'status']);
            $table->foreign(['organization_id', 'branch_id'])->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['organization_id', 'patient_id'])->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['organization_id', 'client_id'])->references(['organization_id', 'id'])->on('clients')->restrictOnDelete();
            $table->foreign(['organization_id', 'service_id'])->references(['organization_id', 'id'])->on('appointment_services')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waiting_list_entries');
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropIndex(['series_id', 'starts_at']);
            $table->dropColumn(['series_id', 'series_position', 'series_total']);
        });
    }
};
