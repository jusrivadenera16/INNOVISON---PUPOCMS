<?php

namespace Tests\Feature;

use App\Http\Controllers\EmergencyAccountController;
use App\Http\Middleware\EnsureIdpSessionIsActive;
use App\Models\EmergencyAccount;
use App\Models\EmergencyPasswordChangeRequest;
use App\Models\User;
use App\Services\EmergencyAccountOtpService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class EmergencyAccountManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Cache::flush();
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->unique();
            $table->string('name')->nullable();
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('user_role');
            $table->string('password');
            $table->string('status')->default('active');
            $table->timestamps();
        });
        Schema::create('emergency_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->string('role');
            $table->timestamp('email_verified_at');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('user_role')->nullable();
            $table->string('action');
            $table->string('module')->nullable();
            $table->text('description')->nullable();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->integer('status_code')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });
        Schema::create('emergency_password_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('emergency_account_id');
            $table->string('status');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
        config(['app.system_developer_email' => 'developer@example.test', 'services.emergency.email' => 'primary@example.test']);
    }

    public function test_only_developer_can_add_an_email_verified_emergency_account(): void
    {
        $developer = User::forceCreate([
            'email' => 'developer@example.test',
            'name' => 'Developer',
            'user_role' => User::ROLE_SUPERADMIN,
            'password' => Hash::make('developer-pass'),
        ]);
        Auth::guard('admin')->login($developer);

        $mailBody = '';
        Mail::shouldReceive('raw')->once()->andReturnUsing(function (string $body) use (&$mailBody): void {
            $mailBody = $body;
        });
        $controller = app(EmergencyAccountController::class);
        $controller->sendOtp(Request::create('/admin/emergency-accounts/otp', 'POST', [
            'action' => 'add', 'target' => 'new@example.test',
        ]), app(EmergencyAccountOtpService::class));
        preg_match('/code is (\d{6})/', $mailBody, $matches);

        $controller->store(Request::create('/admin/emergency-accounts', 'POST', [
            'email' => 'new@example.test',
            'password' => 'NewStrongPassword#123',
            'password_confirmation' => 'NewStrongPassword#123',
            'otp' => $matches[1] ?? '',
        ]), app(EmergencyAccountOtpService::class));

        $account = EmergencyAccount::query()->where('email', 'new@example.test')->firstOrFail();
        $this->assertSame(User::ROLE_ADMIN, $account->role);
        $this->assertTrue(Hash::check('NewStrongPassword#123', $account->password_hash));
        $this->assertNotNull($account->email_verified_at);

        $otherAdmin = User::forceCreate([
            'email' => 'other@example.test',
            'name' => 'Other',
            'user_role' => User::ROLE_SUPERADMIN,
            'password' => Hash::make('other-pass'),
        ]);
        Auth::guard('admin')->login($otherAdmin);
        $this->expectException(HttpException::class);
        $controller->sendOtp(Request::create('/admin/emergency-accounts/otp', 'POST', [
            'action' => 'add', 'target' => 'another@example.test',
        ]), app(EmergencyAccountOtpService::class));
    }

    public function test_owner_cannot_change_password_until_developer_approves_and_owner_verifies_email(): void
    {
        $developer = User::forceCreate([
            'email' => 'developer@example.test', 'name' => 'Developer',
            'user_role' => User::ROLE_SUPERADMIN, 'password' => Hash::make('developer-pass'),
        ]);
        $owner = User::forceCreate([
            'email' => 'owner@example.test', 'name' => 'Owner',
            'user_role' => User::ROLE_ADMIN, 'password' => Hash::make('CurrentPassword#123'),
        ]);
        $account = EmergencyAccount::create([
            'email' => $owner->email,
            'password_hash' => Hash::make('CurrentPassword#123'),
            'role' => User::ROLE_ADMIN,
            'email_verified_at' => now(),
            'created_by' => $developer->id,
        ]);
        $controller = app(EmergencyAccountController::class);
        Auth::guard('admin')->login($owner);
        $controller->requestPasswordChange();
        $changeRequest = EmergencyPasswordChangeRequest::query()->firstOrFail();
        $this->assertSame('pending', $changeRequest->status);

        try {
            $controller->updateOwnPassword(Request::create('/admin/settings/personal-information/emergency-password', 'PUT'), app(EmergencyAccountOtpService::class));
            $this->fail('A pending request must not permit a password change.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $developerCode = '';
        $ownerCode = '';
        Mail::shouldReceive('raw')->times(4)->andReturnUsing(function (string $body) use (&$developerCode, &$ownerCode): void {
            if (preg_match('/code is (\d{6})/', $body, $matches)) {
                if ($developerCode === '') {
                    $developerCode = $matches[1];
                } else {
                    $ownerCode = $matches[1];
                }
            }
        });
        Auth::guard('admin')->login($developer);
        $controller->sendOtp(Request::create('/admin/emergency-accounts/otp', 'POST', [
            'action' => 'approve', 'target' => (string) $changeRequest->id,
        ]), app(EmergencyAccountOtpService::class));
        $controller->approve(Request::create('/admin/emergency-accounts/requests/' . $changeRequest->id . '/approve', 'PUT', [
            'otp' => $developerCode,
        ]), $changeRequest, app(EmergencyAccountOtpService::class));
        $this->assertSame('approved', $changeRequest->fresh()->status);

        Auth::guard('admin')->login($owner);
        $controller->sendOwnOtp(app(EmergencyAccountOtpService::class));
        $session = app('session.store');
        $session->start();
        $update = Request::create('/admin/settings/personal-information/emergency-password', 'PUT', [
            'current_password' => 'CurrentPassword#123',
            'password' => 'ReplacementPassword#123',
            'password_confirmation' => 'ReplacementPassword#123',
            'otp' => $ownerCode,
        ]);
        $update->setLaravelSession($session);
        $controller->updateOwnPassword($update, app(EmergencyAccountOtpService::class));

        $this->assertSame('completed', $changeRequest->fresh()->status);
        $this->assertTrue(Hash::check('ReplacementPassword#123', $account->fresh()->password_hash));
        $this->assertTrue(Hash::check('ReplacementPassword#123', $owner->fresh()->password));
    }

    public function test_password_reset_invalidates_an_existing_emergency_session(): void
    {
        $owner = User::forceCreate([
            'email' => 'owner@example.test', 'name' => 'Owner',
            'user_role' => User::ROLE_ADMIN, 'password' => Hash::make('CurrentPassword#123'),
        ]);
        $account = EmergencyAccount::create([
            'email' => $owner->email,
            'password_hash' => Hash::make('CurrentPassword#123'),
            'role' => User::ROLE_ADMIN,
            'email_verified_at' => now(),
        ]);
        Auth::guard('admin')->login($owner);
        $session = app('session.store');
        $session->start();
        $session->put('emergency_login_source', 'database');
        $session->put('emergency_login_email', $account->email);
        $session->put('emergency_login_credential_fingerprint', hash('sha256', $account->password_hash));
        $request = Request::create('/admin/dashboard', 'GET');
        $request->setLaravelSession($session);
        $middleware = new EnsureIdpSessionIsActive();

        $this->assertSame('okay', $middleware->handle($request, fn () => response('okay'))->getContent());
        $account->update(['password_hash' => Hash::make('ReplacementPassword#123')]);
        $response = $middleware->handle($request, fn () => response('should not pass'));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertFalse(Auth::guard('admin')->check());
    }
}
