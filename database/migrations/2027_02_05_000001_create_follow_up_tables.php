<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Seguimientos (§19): ligados a lo que los originó, con responsable, fecha y el registro de cada contacto. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_ups', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->ulid('patient_id');
            $table->string('type', 60);
            $table->string('reason', 300);
            $table->string('priority', 10)->default('normal');
            $table->date('due_on');
            $table->foreignUlid('assignee_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assignee_role', 60)->nullable();
            $table->string('status', 12)->default('pending');
            $table->string('source_type', 30)->nullable();
            $table->ulid('source_id')->nullable();
            $table->string('result', 30)->nullable();
            $table->dateTime('closed_at', 6)->nullable();
            $table->foreignUlid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'id'], 'followup_org_uq');
            $table->index(['branch_id', 'status', 'due_on'], 'followup_due_idx');
            $table->foreign(['organization_id', 'patient_id'], 'followup_patient_fk')->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
        });

        Schema::create('follow_up_events', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('follow_up_id');
            $table->string('kind', 20);
            $table->string('channel', 20)->nullable();
            $table->boolean('reached')->nullable();
            $table->text('note')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->foreign(['organization_id', 'follow_up_id'], 'followevent_followup_fk')->references(['organization_id', 'id'])->on('follow_ups')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_events');
        Schema::dropIfExists('follow_ups');
    }
};
