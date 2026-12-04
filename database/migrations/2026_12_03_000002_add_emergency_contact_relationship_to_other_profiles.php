<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('health_profiles', function (Blueprint $table) {
            $table->string('emergency_contact_relationship', 120)->nullable()->after('guardian_name');
            $table->text('emergency_contact_relationship_encrypted')->nullable()->after('emergency_contact_relationship');
        });

        Schema::table('dependents_profiles', function (Blueprint $table) {
            $table->string('emergency_contact_relationship', 120)->nullable()->after('emergency_contact_name');
            $table->text('emergency_contact_relationship_encrypted')->nullable()->after('emergency_contact_relationship');
        });
    }

    public function down(): void
    {
        Schema::table('dependents_profiles', function (Blueprint $table) {
            $table->dropColumn(['emergency_contact_relationship', 'emergency_contact_relationship_encrypted']);
        });

        Schema::table('health_profiles', function (Blueprint $table) {
            $table->dropColumn(['emergency_contact_relationship', 'emergency_contact_relationship_encrypted']);
        });
    }
};
