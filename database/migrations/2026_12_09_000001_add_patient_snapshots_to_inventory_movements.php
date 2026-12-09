<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('inventory_movements')) {
            return;
        }

        Schema::table('inventory_movements', function (Blueprint $table): void {
            if (!Schema::hasColumn('inventory_movements', 'patient_type')) {
                $table->text('patient_type')->nullable();
            }
            if (!Schema::hasColumn('inventory_movements', 'patient_name')) {
                $table->text('patient_name')->nullable();
            }
            if (!Schema::hasColumn('inventory_movements', 'patient_identifier_type')) {
                $table->text('patient_identifier_type')->nullable();
            }
            if (!Schema::hasColumn('inventory_movements', 'patient_identifier')) {
                $table->text('patient_identifier')->nullable();
            }
            if (!Schema::hasColumn('inventory_movements', 'appointment_reference')) {
                $table->text('appointment_reference')->nullable();
            }
            if (!Schema::hasColumn('inventory_movements', 'request_token')) {
                $table->uuid('request_token')->nullable()->unique('inventory_movements_request_token_unique');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('inventory_movements')) {
            return;
        }

        Schema::table('inventory_movements', function (Blueprint $table): void {
            $columns = ['patient_type', 'patient_name', 'patient_identifier_type', 'patient_identifier', 'appointment_reference', 'request_token'];
            foreach ($columns as $column) {
                if (Schema::hasColumn('inventory_movements', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
