<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_branch_scopes', function (Blueprint $table): void {
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('organization_id', 26);
            $table->char('branch_id', 26);
            $table->timestampsUtc();

            $table->primary(['user_id', 'branch_id']);
            // La sede debe pertenecer a la misma organización que el alcance: no se puede apuntar a una sede ajena.
            $table->foreign(['organization_id', 'branch_id'])
                ->references(['organization_id', 'id'])
                ->on('branches')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_branch_scopes');
    }
};
