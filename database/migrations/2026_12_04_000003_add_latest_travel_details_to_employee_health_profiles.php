<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('health_profile_emp', function (Blueprint $table) {
            $table->date('latest_travel_date')->nullable();
            $table->text('latest_travel_date_encrypted')->nullable();
            $table->string('latest_travel_destination', 150)->nullable();
            $table->text('latest_travel_destination_encrypted')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('health_profile_emp', function (Blueprint $table) {
            $table->dropColumn(['latest_travel_date', 'latest_travel_date_encrypted', 'latest_travel_destination', 'latest_travel_destination_encrypted']);
        });
    }
};
