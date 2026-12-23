<?php

namespace Tests\Feature;

use App\Http\Controllers\EmergencyAccountController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\Auth\EmergencyAuthController;
use App\Http\Middleware\EnsureIdpSessionIsActive;
use App\Models\EmergencyAccount;
use App\Models\EmergencyPasswordChangeRequest;
use App\Models\User;
use App\Services\EmergencyAccountOtpService;
use App\Services\EmergencyTwoFactorService;
use App\Mail\EmergencyPasswordResetOtpMail;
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
            $table->boolean('must_change_password')->default(false);
            $table->string('role');
            $table->timestamp('email_verified_at');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('system_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->boolean('encrypted')->default(false);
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

    public function test_manage_modals_render_account_identity_without_reset_or_backup_code_cards(): void
    {
        $manage = view('admin.partials.emergency-account-manage-modal', [
            'modalId' => 'primaryModal',
            'modalTitleId' => 'primaryTitle',
            'email' => 'primary@example.test',
            'accountTitle' => 'Clinic Developer',
            'accountSubtitle' => 'Environment Fallback',
            'statusText' => 'Configured',
            'authenticator' => ['name' => 'Google Authenticator', 'added_at' => now()],
            'authenticatorTarget' => 'primary',
            'removeModalId' => null,
            'primary' => true,
        ])->render();

        $this->assertStringContainsString('Clinic Developer', $manage);
        $this->assertStringContainsString('primary@example.test', $manage);
        $this->assertStringContainsString('Authenticators', $manage);
        $this->assertStringContainsString('Google Authenticator', $manage);
        $this->assertStringContainsString('Added ', $manage);
        $this->assertStringNotContainsString('Backup Codes', $manage);

        $emptyManage = view('admin.partials.emergency-account-manage-modal', [
            'modalId' => 'unconfiguredModal', 'modalTitleId' => 'unconfiguredTitle',
            'email' => 'empty@example.test', 'accountTitle' => 'Empty Account',
            'accountSubtitle' => 'Managed Emergency Access', 'statusText' => 'Active',
            'authenticator' => null, 'authenticatorTarget' => 1,
            'removeModalId' => null, 'primary' => false,
        ])->render();
        $this->assertStringNotContainsString('class="ea-security-card"', $emptyManage);
        $this->assertStringNotContainsString('Reset Password', $emptyManage);

        $this->assertStringNotContainsString('Reset Password', $manage);
    }

    public function test_primary_reset_otp_goes_to_the_developers_emergency_email(): void
    {
        config(['services.emergency.email' => 'developer@example.test']);
        $developer = User::forceCreate([
            'email' => 'developer@example.test', 'name' => 'Developer',
            'user_role' => User::ROLE_SUPERADMIN, 'password' => Hash::make('developer-pass'),
        ]);
        Auth::guard('admin')->login($developer);

        Mail::fake();
        $session = app('session.store');
        $session->start();
        $request = Request::create('/admin/emergency-credentials/otp/send', 'POST');
        $request->setLaravelSession($session);

        $response = app(AdminController::class)->sendEmergencyPasswordResetOtp($request, app(EmergencyTwoFactorService::class));

        $this->assertSame(200, $response->getStatusCode());
        Mail::assertSent(EmergencyPasswordResetOtpMail::class, fn ($mail) => $mail->hasTo('developer@example.test'));
        $this->assertGreaterThan(0, $response->getData(true)['retry_after']);
    }

    public function test_primary_password_cannot_change_before_email_or_authenticator_verification(): void
    {
        config([
            'services.emergency.email' => 'developer@example.test',
            'services.emergency.password' => '',
            'services.emergency.password_hash' => Hash::make('CurrentEmergency#123'),
        ]);
        $developer = User::forceCreate([
            'email' => 'developer@example.test', 'name' => 'Developer',
            'user_role' => User::ROLE_SUPERADMIN, 'password' => Hash::make('RegularPassword#123'),
        ]);
        Auth::guard('admin')->login($developer);
        $session = app('session.store');
        $session->start();
        $request = Request::create('/admin/emergency-accounts/primary/password', 'PUT', [
            'current_password' => 'CurrentEmergency#123',
            'password' => 'NewEmergency#123',
            'password_confirmation' => 'NewEmergency#123',
        ]);
        $request->setLaravelSession($session);

        $response = app(AdminController::class)->resetPrimaryEmergencyPassword($request);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertTrue(Hash::check('RegularPassword#123', $developer->fresh()->password));
        $this->assertTrue(Hash::check('CurrentEmergency#123', config('services.emergency.password_hash')));
    }

    public function test_closing_primary_reset_clears_the_verified_session(): void
    {
        config(['services.emergency.email' => 'developer@example.test']);
        $developer = User::forceCreate([
            'email' => 'developer@example.test', 'name' => 'Developer',
            'user_role' => User::ROLE_SUPERADMIN, 'password' => Hash::make('RegularPassword#123'),
        ]);
        Auth::guard('admin')->login($developer);
        $session = app('session.store');
        $session->start();
        $session->put('emergency_password_reset_otp_verified', [
            'user_id' => $developer->id,
            'email' => $developer->email,
            'method' => 'email',
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]);
        $request = Request::create('/admin/emergency-credentials/otp/cancel', 'POST');
        $request->setLaravelSession($session);

        $response = app(AdminController::class)->cancelPrimaryEmergencyPasswordReset($request, app(EmergencyTwoFactorService::class));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNull($session->get('emergency_password_reset_otp_verified'));
    }

    public function test_developer_can_remove_emergency_access_without_otp(): void
    {
        $developer = User::forceCreate([
            'email' => 'developer@example.test', 'name' => 'Developer',
            'user_role' => User::ROLE_SUPERADMIN, 'password' => Hash::make('developer-pass'),
        ]);
        Auth::guard('admin')->login($developer);

        $account = EmergencyAccount::query()->create([
            'email' => 'juan@example.test', 'password_hash' => Hash::make('EmergencyPass#123'),
            'role' => User::ROLE_SUPERADMIN, 'email_verified_at' => now(),
        ]);
        $twoFactor = app(EmergencyTwoFactorService::class);
        $twoFactor->saveAuthenticator($account->email, $twoFactor->generateSecret());

        Mail::shouldReceive('raw')->never();
        app(EmergencyAccountController::class)->destroy($account, $twoFactor);
        $this->assertNull(EmergencyAccount::query()->find($account->id));
        $this->assertFalse($twoFactor->hasAuthenticator($account->email));
    }

    public function test_temporary_password_cannot_be_changed_without_the_mfa_session(): void
    {
        EmergencyAccount::create([
            'email' => 'juan@example.test', 'password_hash' => Hash::make('TemporaryPass#123'),
            'must_change_password' => true, 'role' => User::ROLE_SUPERADMIN,
            'email_verified_at' => now(),
        ]);
        $session = app('session.store');
        $session->start();
        $request = Request::create('/system-admin/emergency-login/temporary-password', 'POST', [
            'password' => 'PermanentPass#456', 'password_confirmation' => 'PermanentPass#456',
        ]);
        $request->setLaravelSession($session);

        $response = app(EmergencyAuthController::class)->changeTemporaryPassword($request);

        $this->assertSame(route('system-admin.emergency-login'), $response->getTargetUrl());
        $this->assertTrue(EmergencyAccount::query()->firstOrFail()->must_change_password);
    }

    public function test_temporary_password_blocks_workspace_until_owner_replaces_it_after_mfa(): void
    {
        $owner = User::forceCreate([
            'email' => 'juan@example.test', 'name' => 'Juan',
            'user_role' => User::ROLE_SUPERADMIN, 'password' => Hash::make('regular-pass'),
        ]);
        $account = EmergencyAccount::create([
            'email' => $owner->email, 'password_hash' => Hash::make('TemporaryPass#123'),
            'must_change_password' => true, 'role' => User::ROLE_SUPERADMIN,
            'email_verified_at' => now(),
        ]);
        $session = app('session.store');
        $session->start();
        $request = Request::create('/system-admin/emergency-login/verify', 'POST');
        $request->setLaravelSession($session);
        $controller = app(EmergencyAuthController::class);
        $completeLogin = new \ReflectionMethod($controller, 'completeLogin');
        $response = $completeLogin->invoke($controller, $request, [
            'email' => $owner->email, 'password' => '',
            'password_hash' => $account->password_hash,
            'role' => User::ROLE_SUPERADMIN, 'source' => 'database',
        ]);

        $this->assertSame(route('system-admin.emergency-login.temporary-password'), $response->getTargetUrl());
        $this->assertFalse(Auth::guard('admin')->check());
        $this->assertNotNull($session->get('emergency_temporary_password_change'));

        $change = Request::create('/system-admin/emergency-login/temporary-password', 'POST', [
            'password' => 'PermanentPass#456',
            'password_confirmation' => 'PermanentPass#456',
        ]);
        $change->setLaravelSession($session);
        $controller->changeTemporaryPassword($change);

        $this->assertFalse($account->fresh()->must_change_password);
        $this->assertTrue(Hash::check('PermanentPass#456', $account->fresh()->password_hash));
        $this->assertFalse(Hash::check('TemporaryPass#123', $account->fresh()->password_hash));
        $this->assertTrue(Hash::check('regular-pass', $owner->fresh()->password));
        $this->assertNull($session->get('emergency_temporary_password_change'));
    }

    public function test_owner_password_change_otp_goes_to_the_owners_emergency_email(): void
    {
        $owner = User::forceCreate([
            'email' => 'juan@example.test', 'name' => 'Juan',
            'user_role' => User::ROLE_SUPERADMIN, 'password' => Hash::make('regular-pass'),
        ]);
        Auth::guard('admin')->login($owner);
        $account = EmergencyAccount::query()->create([
            'email' => $owner->email, 'password_hash' => Hash::make('EmergencyPass#123'),
            'role' => User::ROLE_SUPERADMIN, 'email_verified_at' => now(),
        ]);
        $account->passwordChangeRequests()->create([
            'status' => 'approved', 'expires_at' => now()->addDay(),
        ]);

        $recipient = null;
        Mail::shouldReceive('raw')->once()->andReturnUsing(function (string $body, callable $callback) use (&$recipient): void {
            $message = new class {
                public string $recipient = '';
                public function to(string $email): self { $this->recipient = $email; return $this; }
                public function subject(string $subject): self { return $this; }
            };
            $callback($message);
            $recipient = $message->recipient;
        });

        $request = Request::create('/admin/settings/personal-information/emergency-password/otp', 'POST');
        $request->setLaravelSession(app('session.store'));
        app(EmergencyAccountController::class)->sendOwnOtp($request, app(EmergencyAccountOtpService::class));

        $this->assertSame('juan@example.test', $recipient);
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('admin.emergency-accounts.password'));
    }

    public function test_developer_can_name_an_enrolled_authenticator_without_changing_its_added_date(): void
    {
        $developer = User::forceCreate([
            'email' => 'developer@example.test', 'name' => 'Developer',
            'user_role' => User::ROLE_SUPERADMIN, 'password' => Hash::make('developer-pass'),
        ]);
        Auth::guard('admin')->login($developer);
        $twoFactor = app(EmergencyTwoFactorService::class);
        $twoFactor->saveAuthenticator('primary@example.test', $twoFactor->generateSecret());
        $originalAddedAt = $twoFactor->authenticatorDetails('primary@example.test')['added_at'];

        app(EmergencyAccountController::class)->updateAuthenticatorName(
            Request::create('/admin/emergency-accounts/authenticator-name', 'PUT', [
                'target' => 'primary', 'authenticator_name' => 'Google Authenticator',
            ]),
            $twoFactor
        );

        $details = $twoFactor->authenticatorDetails('primary@example.test');
        $this->assertSame('Google Authenticator', $details['name']);
        $this->assertTrue($originalAddedAt->equalTo($details['added_at']));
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

        $candidate = User::forceCreate([
            'email' => 'new@example.test',
            'name' => 'Emergency Candidate',
            'user_role' => User::ROLE_SUPERADMIN,
            'password' => Hash::make('regular-pass'),
        ]);

        $mailBody = '';
        Mail::shouldReceive('raw')->once()->andReturnUsing(function (string $body) use (&$mailBody): void {
            $mailBody = $body;
        });
        $controller = app(EmergencyAccountController::class);
        $session = app('session.store');
        $session->start();
        $sendRequest = Request::create('/admin/emergency-accounts/otp', 'POST', [
            'action' => 'add', 'target' => 'new@example.test',
        ]);
        $sendRequest->setLaravelSession($session);
        $controller->sendOtp($sendRequest, app(EmergencyAccountOtpService::class));
        preg_match('/code is (\d{6})/', $mailBody, $matches);

        $storeRequest = Request::create('/admin/emergency-accounts', 'POST', [
            'email' => 'new@example.test',
            'password' => 'NewStrongPassword#123',
        ]);
        $storeRequest->setLaravelSession($session);
        $controller->store($storeRequest);
        $this->assertFalse(EmergencyAccount::query()->where('email', 'new@example.test')->exists());

        $invalidVerifyRequest = Request::create('/admin/emergency-accounts/otp/verify', 'POST', [
            'email' => 'new@example.test', 'otp' => '000000',
        ]);
        $invalidVerifyRequest->setLaravelSession($session);
        $controller->verifyAddOtp($invalidVerifyRequest, app(EmergencyAccountOtpService::class));
        $this->assertNull($session->get('emergency_add_verified'));

        $verifyRequest = Request::create('/admin/emergency-accounts/otp/verify', 'POST', [
            'email' => 'new@example.test', 'otp' => $matches[1] ?? '',
        ]);
        $verifyRequest->setLaravelSession($session);
        $controller->verifyAddOtp($verifyRequest, app(EmergencyAccountOtpService::class));
        $controller->store($storeRequest);

        $account = EmergencyAccount::query()->where('email', 'new@example.test')->firstOrFail();
        $this->assertSame(User::ROLE_SUPERADMIN, $account->role);
        $this->assertTrue(Hash::check('NewStrongPassword#123', $account->password_hash));
        $this->assertTrue($account->must_change_password);
        $this->assertNotNull($account->email_verified_at);
        $this->assertTrue(Hash::check('regular-pass', $candidate->fresh()->password));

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
            $controller->updateOwnPassword(Request::create('/admin/settings/personal-information/emergency-password', 'PUT'));
            $this->fail('A pending request must not permit a password change.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $ownerCode = '';
        Mail::shouldReceive('raw')->times(3)->andReturnUsing(function (string $body) use (&$ownerCode): void {
            if (preg_match('/code is (\d{6})/', $body, $matches)) {
                $ownerCode = $matches[1];
            }
        });
        Auth::guard('admin')->login($developer);
        $controller->approve($changeRequest);
        $this->assertSame('approved', $changeRequest->fresh()->status);

        Auth::guard('admin')->login($owner);
        $session = app('session.store');
        $session->start();
        $send = Request::create('/admin/settings/personal-information/emergency-password/otp', 'POST');
        $send->setLaravelSession($session);
        $controller->sendOwnOtp($send, app(EmergencyAccountOtpService::class));
        $verify = Request::create('/admin/settings/personal-information/emergency-password/verify', 'POST', [
            'method' => 'email', 'code' => $ownerCode,
        ]);
        $verify->setLaravelSession($session);
        $this->assertTrue($controller->verifyOwnPasswordCode($verify, app(EmergencyAccountOtpService::class), app(EmergencyTwoFactorService::class))->getData()->success);
        $update = Request::create('/admin/settings/personal-information/emergency-password', 'PUT', [
            'current_password' => 'CurrentPassword#123',
            'password' => 'ReplacementPassword#123',
            'password_confirmation' => 'ReplacementPassword#123',
        ]);
        $update->setLaravelSession($session);
        $controller->updateOwnPassword($update);

        $this->assertSame('completed', $changeRequest->fresh()->status);
        $this->assertTrue(Hash::check('ReplacementPassword#123', $account->fresh()->password_hash));
        $this->assertTrue(Hash::check('CurrentPassword#123', $owner->fresh()->password));
    }

    public function test_managed_password_change_requires_verification_and_close_discards_it(): void
    {
        $owner = User::forceCreate([
            'email' => 'owner@example.test', 'name' => 'Owner',
            'user_role' => User::ROLE_ADMIN, 'password' => Hash::make('regular-pass'),
        ]);
        Auth::guard('admin')->login($owner);
        $account = EmergencyAccount::create([
            'email' => $owner->email, 'password_hash' => Hash::make('CurrentPassword#123'),
            'role' => User::ROLE_ADMIN, 'email_verified_at' => now(),
        ]);
        $changeRequest = $account->passwordChangeRequests()->create([
            'status' => 'approved', 'expires_at' => now()->addDay(),
        ]);
        $session = app('session.store');
        $session->start();
        $update = Request::create('/admin/settings/personal-information/emergency-password', 'PUT', [
            'current_password' => 'CurrentPassword#123',
            'password' => 'ReplacementPassword#123',
            'password_confirmation' => 'ReplacementPassword#123',
        ]);
        $update->setLaravelSession($session);
        $controller = app(EmergencyAccountController::class);

        $controller->updateOwnPassword($update);
        $this->assertTrue(Hash::check('CurrentPassword#123', $account->fresh()->password_hash));

        $twoFactor = app(EmergencyTwoFactorService::class);
        $secret = $twoFactor->generateSecret();
        $twoFactor->saveAuthenticator($owner->email, $secret);
        $code = (new \PragmaRX\Google2FA\Google2FA())->getCurrentOtp($secret);
        $verify = Request::create('/admin/settings/personal-information/emergency-password/verify', 'POST', [
            'method' => 'totp', 'code' => $code,
        ]);
        $verify->setLaravelSession($session);
        $this->assertTrue($controller->verifyOwnPasswordCode($verify, app(EmergencyAccountOtpService::class), $twoFactor)->getData()->success);
        $this->assertSame($changeRequest->id, $session->get('managed_emergency_password_verified')['request_id']);

        $cancel = Request::create('/admin/settings/personal-information/emergency-password/cancel', 'POST');
        $cancel->setLaravelSession($session);
        $controller->cancelOwnPasswordChange($cancel);
        $this->assertNull($session->get('managed_emergency_password_verified'));
        $controller->updateOwnPassword($update);
        $this->assertTrue(Hash::check('CurrentPassword#123', $account->fresh()->password_hash));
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

    public function test_developer_can_reject_a_pending_password_request_without_changing_the_regular_account(): void
    {
        Mail::fake();
        $developer = User::forceCreate([
            'email' => 'developer@example.test', 'name' => 'Developer',
            'user_role' => User::ROLE_SUPERADMIN, 'password' => Hash::make('developer-pass'),
        ]);
        $owner = User::forceCreate([
            'email' => 'owner@example.test', 'name' => 'Owner',
            'user_role' => User::ROLE_SUPERADMIN, 'password' => Hash::make('regular-pass'),
        ]);
        $account = EmergencyAccount::create([
            'email' => $owner->email,
            'password_hash' => Hash::make('EmergencyPassword#123'),
            'role' => User::ROLE_SUPERADMIN,
            'email_verified_at' => now(),
        ]);
        $changeRequest = $account->passwordChangeRequests()->create(['status' => 'pending']);
        Auth::guard('admin')->login($developer);

        app(EmergencyAccountController::class)->reject($changeRequest);

        $this->assertSame('rejected', $changeRequest->fresh()->status);
        $this->assertSame('active', $owner->fresh()->status);
        $this->assertTrue(Hash::check('regular-pass', $owner->fresh()->password));
        $this->assertTrue(Hash::check('EmergencyPassword#123', $account->fresh()->password_hash));
    }
}
