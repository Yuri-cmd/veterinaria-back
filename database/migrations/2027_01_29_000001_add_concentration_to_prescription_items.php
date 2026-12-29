<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // La concentración usada al recetar: si después cambia en el catálogo, la receta emitida conserva la suya.
        Schema::table('prescription_items', function (Blueprint $table): void {
            $table->string('concentration', 60)->nullable()->after('medication_id');
        });
    }

    public function down(): void
    {
        Schema::table('prescription_items', function (Blueprint $table): void {
            $table->dropColumn('concentration');
        });
    }
};
