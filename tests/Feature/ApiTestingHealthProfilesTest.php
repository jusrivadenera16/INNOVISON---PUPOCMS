<?php

namespace Tests\Feature;

use App\Http\Controllers\AdminController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ApiTestingHealthProfilesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'app.system_developer_email' => 'developer@example.test',
            'health_data_encryption.enabled' => false,
        ]);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('status')->nullable();
        });
        Schema::create('health_profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('home_address')->nullable();
            $table->string('student_photo')->nullable();
            $table->timestamps();
        });
        Schema::create('health_form_submissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('category')->nullable();
            $table->string('status');
            $table->text('profile_snapshot')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();
        });
        DB::table('users')->insert(['id' => 10, 'email' => 'patient@example.test', 'status' => 'active']);
        DB::table('health_profiles')->insert([
            'user_id' => 10, 'home_address' => 'Sample address', 'student_photo' => 'private/photo.jpg',
        ]);
        DB::table('health_form_submissions')->insert([
            'user_id' => 10, 'category' => 'Student', 'status' => 'approved',
            'profile_snapshot' => json_encode(['profile' => [
                'home_address' => 'Earlier address', 'medical_history' => ['Asthma'],
                'student_photo' => 'private/old-photo.jpg', 'user_id' => 10,
            ]]),
            'submitted_at' => '2026-12-01 10:00:00', 'created_at' => '2026-12-01 10:00:00',
        ]);
    }

    public function test_developer_superadmin_sees_form_fields_without_private_paths(): void
    {
        Auth::setUser(new User(['email' => 'developer@example.test', 'user_role' => User::ROLE_SUPERADMIN]));

        $response = app(AdminController::class)->apiTestingUserHealthProfiles(Request::create('/health-profiles'), 10);
        $data = $response->getData(true);

        $this->assertCount(1, $data['profiles']);
        $this->assertCount(1, $data['versions']);
        $this->assertSame('Version 1', $data['versions'][0]['label']);
        $this->assertContains('Sample address', array_column($data['profiles'][0]['fields'], 'value'));
        $this->assertContains('Earlier address', array_column($data['versions'][0]['fields'], 'value'));
        $this->assertStringNotContainsString('private/', $response->getContent());
        $this->assertStringNotContainsString('User Id', $response->getContent());
    }

    public function test_other_accounts_cannot_read_profiles(): void
    {
        Auth::setUser(new User(['email' => 'other@example.test', 'user_role' => User::ROLE_SUPERADMIN]));

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(AdminController::class)->apiTestingUserHealthProfiles(Request::create('/health-profiles'), 10);
    }

    public function test_developer_without_superadmin_role_cannot_read_profiles(): void
    {
        Auth::setUser(new User(['email' => 'developer@example.test', 'user_role' => User::ROLE_ADMIN]));

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(AdminController::class)->apiTestingUserHealthProfiles(Request::create('/health-profiles'), 10);
    }
}
