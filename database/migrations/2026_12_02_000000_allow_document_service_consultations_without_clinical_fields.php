<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultations', function (Blueprint $table) {
            $table->unsignedBigInteger('medical_condition_id')->nullable()->change();
            $table->decimal('temperature', 4, 2)->nullable()->change();
            $table->string('blood_pressure', 20)->nullable()->change();
            $table->unsignedInteger('pulse_rate')->nullable()->change();
            $table->unsignedInteger('respiratory_rate')->nullable()->change();
        });
    }

    public function down(): void
    {
        foreach (['medical_condition_id', 'temperature', 'blood_pressure', 'pulse_rate', 'respiratory_rate'] as $column) {
            if (DB::table('consultations')->whereNull($column)->exists()) {
                throw new RuntimeException('Cannot restore required consultation fields while document-service records contain null clinical values.');
            }
        }

        Schema::table('consultations', function (Blueprint $table) {
            $table->unsignedBigInteger('medical_condition_id')->nullable(false)->change();
            $table->decimal('temperature', 4, 2)->nullable(false)->change();
            $table->string('blood_pressure', 20)->nullable(false)->change();
            $table->unsignedInteger('pulse_rate')->nullable(false)->change();
            $table->unsignedInteger('respiratory_rate')->nullable(false)->change();
        });
    }
};
