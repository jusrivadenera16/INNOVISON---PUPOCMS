<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\EmergencyAuthController;
use App\Models\EmergencyAccount;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class EmergencyAccountDirectoryTest extends TestCase
{
    public function test_login_directory_includes_database_account_and_preserves_environment_primary(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('emergency_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->string('role');
            $table->timestamp('email_verified_at');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        config([
            'services.emergency.email' => 'primary@example.test',
            'services.emergency.password' => '',
            'services.emergency.password_hash' => Hash::make('PrimaryStrongPass#123'),
            'services.emergency.role' => 'superadmin',
        ]);
        EmergencyAccount::create([
            'email' => 'second@example.test',
            'password_hash' => Hash::make('SecondStrongPass#123'),
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $method = new ReflectionMethod(EmergencyAuthController::class, 'emergencyConfig');
        $accounts = $method->invoke(app(EmergencyAuthController::class))['accounts'];

        $this->assertSame(['primary@example.test', 'second@example.test'], array_column($accounts, 'email'));
        $this->assertSame(['superadmin', 'admin'], array_column($accounts, 'role'));
    }
}
