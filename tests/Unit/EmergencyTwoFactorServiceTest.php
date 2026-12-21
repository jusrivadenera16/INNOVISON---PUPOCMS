<?php

namespace Tests\Unit;

use App\Mail\EmergencyLoginOtpMail;
use App\Mail\EmergencyPasswordResetOtpMail;
use App\Services\EmergencyTwoFactorService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class EmergencyTwoFactorServiceTest extends TestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected function tearDown(): void
    {
        config([
            'services.emergency.email_otp_recipient' => null,
            'services.emergency.totp_issuer' => 'PUP Taguig Clinic',
            'mail.default' => env('MAIL_MAILER', 'log'),
        ]);

        parent::tearDown();
    }

    public function test_it_generates_a_google_authenticator_secret_and_verifies_enrollment(): void
    {
        $service = app(EmergencyTwoFactorService::class);
        $secret = $service->generateSecret();
        $code = (new Google2FA())->getCurrentOtp($secret);

        $this->assertSame(32, strlen($secret));
        $this->assertTrue($service->verifyEnrollmentCode($secret, $code));
        $this->assertFalse($service->verifyEnrollmentCode($secret, '123456'));
    }

    public function test_it_builds_a_provisioning_uri_for_the_specific_emergency_account(): void
    {
        config(['services.emergency.totp_issuer' => 'PUP Taguig Clinic']);
        $service = app(EmergencyTwoFactorService::class);
        $uri = $service->provisioningUri('emergency@example.test', self::SECRET);

        $this->assertStringStartsWith('otpauth://totp/', $uri);
        $this->assertStringContainsString('PUP%20Taguig%20Clinic', $uri);
        $this->assertStringContainsString('emergency%40example.test', $uri);

        parse_str((string) parse_url($uri, PHP_URL_QUERY), $parameters);
        $this->assertSame(self::SECRET, $parameters['secret']);
        $this->assertSame('PUP Taguig Clinic', $parameters['issuer']);
    }

    public function test_it_renders_a_scannable_setup_qr_code(): void
    {
        $service = app(EmergencyTwoFactorService::class);
        $svg = $service->qrCodeSvg('otpauth://totp/PUP:emergency?secret=' . self::SECRET);

        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('<rect', $svg);
    }

    public function test_it_generates_ten_short_unique_backup_codes(): void
    {
        $codes = app(EmergencyTwoFactorService::class)->generateBackupCodes();

        $this->assertCount(10, $codes);
        $this->assertCount(10, array_unique($codes));
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $code);
        }
    }

    public function test_it_always_targets_the_emergency_account_for_email_otp(): void
    {
        config(['services.emergency.email_otp_recipient' => null]);
        $service = app(EmergencyTwoFactorService::class);

        $this->assertSame('e********@example.test', $service->maskedRecipient('emergency@example.test'));
        $this->assertSame('emergency@example.test', $service->emailOtpRecipient('emergency@example.test'));

        config(['services.emergency.email_otp_recipient' => 'recovery@example.test']);

        $this->assertSame('emergency@example.test', $service->emailOtpRecipient('emergency@example.test'));
    }

    public function test_it_sends_an_email_otp_and_applies_a_resend_cooldown(): void
    {
        config([
            'mail.default' => 'array',
            'services.emergency.email_otp_recipient' => null,
        ]);
        Mail::fake();
        $service = app(EmergencyTwoFactorService::class);
        $email = 'emergency-' . Str::uuid() . '@example.test';

        $firstAttempt = $service->sendEmailOtp($email);
        $secondAttempt = $service->sendEmailOtp($email);

        $this->assertTrue($firstAttempt['sent']);
        $this->assertStringContainsString('@example.test', $firstAttempt['recipient']);
        Mail::assertSent(EmergencyLoginOtpMail::class);
        $this->assertFalse($secondAttempt['sent']);
        $this->assertSame('cooldown', $secondAttempt['reason']);
    }

    public function test_emergency_password_reset_otp_is_separate_one_time_and_rate_limited(): void
    {
        config([
            'mail.default' => 'array',
            'services.emergency.email_otp_recipient' => null,
        ]);
        Mail::fake();
        $service = app(EmergencyTwoFactorService::class);
        $email = 'password-reset-' . Str::uuid() . '@example.test';

        $sent = $service->sendEmergencyPasswordResetOtp($email);
        $mail = Mail::sent(EmergencyPasswordResetOtpMail::class)->first();

        $this->assertTrue($sent['sent']);
        $this->assertInstanceOf(EmergencyPasswordResetOtpMail::class, $mail);
        $this->assertFalse($service->verifyEmergencyPasswordResetOtp($email, '000000'));
        $this->assertTrue($service->verifyEmergencyPasswordResetOtp($email, $mail->code));
        $this->assertFalse($service->verifyEmergencyPasswordResetOtp($email, $mail->code));
        $this->assertFalse($service->sendEmergencyPasswordResetOtp($email)['sent']);
    }

    public function test_canceling_emergency_password_reset_invalidates_email_code_and_resend_cooldown(): void
    {
        Mail::fake();
        $service = app(EmergencyTwoFactorService::class);
        $email = 'cancel-reset-' . Str::uuid() . '@example.test';

        $this->assertTrue($service->sendEmergencyPasswordResetOtp($email)['sent']);
        $code = Mail::sent(EmergencyPasswordResetOtpMail::class)->last()->code;
        $this->assertGreaterThan(0, $service->emergencyPasswordResetResendRemaining($email));

        $service->cancelEmergencyPasswordResetOtp($email);

        $this->assertSame(0, $service->emergencyPasswordResetResendRemaining($email));
        $this->assertFalse($service->verifyEmergencyPasswordResetOtp($email, $code));
        $this->assertTrue($service->sendEmergencyPasswordResetOtp($email)['sent']);
    }

    public function test_emergency_password_reset_otp_is_invalidated_after_five_failed_attempts(): void
    {
        config([
            'mail.default' => 'array',
            'services.emergency.email_otp_recipient' => null,
        ]);
        Mail::fake();
        $service = app(EmergencyTwoFactorService::class);
        $email = 'locked-reset-' . Str::uuid() . '@example.test';

        $service->sendEmergencyPasswordResetOtp($email);
        $mail = Mail::sent(EmergencyPasswordResetOtpMail::class)->first();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->assertFalse($service->verifyEmergencyPasswordResetOtp($email, '000000'));
        }

        $this->assertFalse($service->verifyEmergencyPasswordResetOtp($email, $mail->code));
    }

    public function test_authenticator_code_can_verify_a_password_reset_once_and_returns_its_expiry(): void
    {
        $originalDefault = config('database.default');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('sqlite');

        try {
            Schema::connection('sqlite')->create('system_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->text('value')->nullable();
                $table->boolean('encrypted')->default(false);
                $table->timestamps();
            });

            $service = app(EmergencyTwoFactorService::class);
            $email = 'totp-reset-' . Str::uuid() . '@example.test';
            $secret = $service->generateSecret();
            $service->saveAuthenticator($email, $secret);
            $service->nameAuthenticator($email, 'Microsoft Authenticator');
            $details = $service->authenticatorDetails($email);
            $this->assertSame('Microsoft Authenticator', $details['name']);
            $this->assertNotNull($details['added_at']);
            $code = (new Google2FA())->getCurrentOtp($secret);

            $expiresAt = $service->verifyAuthenticatorForPasswordReset($email, $code);

            $this->assertNotNull($expiresAt);
            $this->assertGreaterThan(now()->timestamp, $expiresAt);
            $this->assertLessThanOrEqual(now()->addSeconds(60)->timestamp, $expiresAt);
            $this->assertNull($service->verifyAuthenticatorForPasswordReset($email, $code));
        } finally {
            DB::disconnect('sqlite');
            config(['database.default' => $originalDefault]);
            DB::purge($originalDefault);
        }
    }

    public function test_password_reset_lock_expires_with_the_authorizing_otp(): void
    {
        $service = app(EmergencyTwoFactorService::class);
        $email = 'reset-lock-' . Str::uuid() . '@example.test';
        $expiresAt = now()->addMinutes(5)->timestamp;

        $service->lockEmergencyPasswordResetUntil($email, $expiresAt);
        $this->assertSame($expiresAt, $service->emergencyPasswordResetLockedUntil($email));

        $this->travelTo(now()->setTimestamp($expiresAt));
        try {
            $this->assertNull($service->emergencyPasswordResetLockedUntil($email));
        } finally {
            $this->travelBack();
        }
    }
}
