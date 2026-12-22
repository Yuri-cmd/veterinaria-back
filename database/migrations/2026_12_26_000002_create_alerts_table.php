<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Alertas con severidad, origen y acuse de recibo (R7). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUlid('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->string('subject_type', 100)->nullable();
            $table->char('subject_id', 26)->nullable();
            $table->string('type', 60);
            $table->string('source', 60);
            $table->string('severity', 10)->default('info');
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->foreignUlid('recipient_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('recipient_role', 60)->nullable();
            $table->boolean('requires_ack')->default(true);
            $table->dateTime('acknowledged_at', 6)->nullable();
            $table->foreignUlid('acknowledged_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('expires_at', 6)->nullable();
            $table->string('dedupe_key', 150)->nullable();
            $table->timestampsUtc();
            $table->index(['organization_id', 'acknowledged_at', 'recipient_user_id']);
            $table->index(['organization_id', 'acknowledged_at', 'recipient_role']);
            $table->index(['organization_id', 'dedupe_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
