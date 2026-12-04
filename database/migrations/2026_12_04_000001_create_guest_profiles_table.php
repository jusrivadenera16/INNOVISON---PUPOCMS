<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateGuestProfilesTable extends Migration
{
    public function up()
    {
        Schema::create('guest_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('idp_user_id')->nullable();
            $table->string('idp_role')->nullable();
            $table->string('id_number')->nullable();
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('suffix_name')->nullable();
            $table->string('email')->nullable();
            $table->date('birthday')->nullable();
            $table->unsignedTinyInteger('age')->nullable();
            $table->string('sex')->nullable();
            $table->string('civil_status')->nullable();
            $table->string('street')->nullable();
            $table->string('barangay')->nullable();
            $table->string('municipality')->nullable();
            $table->string('province')->nullable();
            $table->string('home_address')->nullable();
            $table->string('contact_no')->nullable();
            $table->string('landline')->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_no')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->string('privacy_consent_version')->nullable();
            $table->timestamp('privacy_consent_at')->nullable();
            // Mirror columns keep profile details encrypted when health-data encryption is enabled.
            $table->text('idp_user_id_encrypted')->nullable();
            $table->text('id_number_encrypted')->nullable();
            $table->text('first_name_encrypted')->nullable();
            $table->text('middle_name_encrypted')->nullable();
            $table->text('last_name_encrypted')->nullable();
            $table->text('suffix_name_encrypted')->nullable();
            $table->text('email_encrypted')->nullable();
            $table->text('birthday_encrypted')->nullable();
            $table->text('age_encrypted')->nullable();
            $table->text('sex_encrypted')->nullable();
            $table->text('civil_status_encrypted')->nullable();
            $table->text('street_encrypted')->nullable();
            $table->text('barangay_encrypted')->nullable();
            $table->text('municipality_encrypted')->nullable();
            $table->text('province_encrypted')->nullable();
            $table->text('home_address_encrypted')->nullable();
            $table->text('contact_no_encrypted')->nullable();
            $table->text('landline_encrypted')->nullable();
            $table->text('emergency_contact_name_encrypted')->nullable();
            $table->text('emergency_contact_no_encrypted')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('guest_profiles');
    }
}
