<?php

namespace Tests\Unit;

use App\Services\EmergencyAccountOtpService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmergencyAccountOtpServiceTest extends TestCase
{
    public function test_action_code_is_bound_to_actor_action_target_and_can_only_be_used_once(): void
    {
        Cache::flush();
        $body = '';
        Mail::shouldReceive('raw')->once()->andReturnUsing(function (string $message) use (&$body): void {
            $body = $message;
        });

        $service = new EmergencyAccountOtpService();
        $this->assertTrue($service->send(21, 'add', 'new@example.test', 'new@example.test'));
        preg_match('/code is (\d{6})/', $body, $matches);
        $code = $matches[1] ?? '';
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertFalse($service->verify(22, 'add', 'new@example.test', $code));
        $this->assertFalse($service->verify(21, 'delete', 'new@example.test', $code));
        $this->assertFalse($service->verify(21, 'add', 'different@example.test', $code));
        $this->assertTrue($service->verify(21, 'add', 'new@example.test', $code));
        $this->assertFalse($service->verify(21, 'add', 'new@example.test', $code));
    }
}
