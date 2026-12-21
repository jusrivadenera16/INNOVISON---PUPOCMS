<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultations', function (Blueprint $table): void {
            $table->string('laboratory_imaging_type', 20)->nullable()->after('referral_details');
            $table->string('laboratory_imaging_request', 500)->nullable()->after('laboratory_imaging_type');
        });
    }

    public function down(): void
    {
        Schema::table('consultations', function (Blueprint $table): void {
            $table->dropColumn(['laboratory_imaging_type', 'laboratory_imaging_request']);
        });
    }
};
