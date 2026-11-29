<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['consultations' => 'medicine_unit', 'consultation_medicines' => 'unit'] as $name => $column) {
            if (Schema::hasTable($name) && !Schema::hasColumn($name, $column)) {
                Schema::table($name, fn (Blueprint $table) => $table->string($column, 50)->nullable());
            }
        }
    }

    public function down(): void
    {
        // Intentionally retain historical units: rolling back code must not erase issued details.
    }
};
