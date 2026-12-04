<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('health_profile_emp', function (Blueprint $table): void {
            $table->string('emergency_contact_relationship', 120)->nullable()->after('emergency_contact_person');
            $table->text('emergency_contact_relationship_encrypted')->nullable()->after('emergency_contact_relationship');
        });
    }

    public function down(): void
    {
        Schema::table('health_profile_emp', function (Blueprint $table): void {
            $table->dropColumn(['emergency_contact_relationship', 'emergency_contact_relationship_encrypted']);
        });
    }
};
