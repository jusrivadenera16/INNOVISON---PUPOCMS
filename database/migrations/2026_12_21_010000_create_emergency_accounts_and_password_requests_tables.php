<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emergency_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->string('role', 30)->default('admin');
            $table->timestamp('email_verified_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('emergency_password_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('emergency_account_id')->constrained('emergency_accounts')->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_password_change_requests');
        Schema::dropIfExists('emergency_accounts');
    }
};
