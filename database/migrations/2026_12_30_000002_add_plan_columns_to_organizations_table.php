<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Edición contratada y sus límites (null = sin límite). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->string('plan', 30)->nullable()->after('status');
            $table->unsignedSmallInteger('max_branches')->nullable()->after('plan');
            $table->unsignedInteger('max_users')->nullable()->after('max_branches');
            $table->unsignedInteger('storage_quota_mb')->nullable()->after('max_users');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropColumn(['plan', 'max_branches', 'max_users', 'storage_quota_mb']);
        });
    }
};
