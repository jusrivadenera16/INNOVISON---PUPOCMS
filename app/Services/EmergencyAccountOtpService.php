<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class EmergencyAccountOtpService
{
    public function send(int $actorId, string $action, string $target, string $recipient): bool
    {
        $key = $this->key($actorId, $action, $target);
        $cooldownSeconds = 45;
        if (!Cache::add($key . ':cooldown', now()->timestamp + $cooldownSeconds, now()->addSeconds($cooldownSeconds))) {
            return false;
        }

        $code = (string) random_int(100000, 999999);
        try {
            Mail::raw(
                "Your CareSync emergency account verification code is {$code}. It expires in 5 minutes. If you did not request this, ignore this message.",
                fn ($message) => $message->to($recipient)->subject('CareSync emergency account verification')
            );
        } catch (\Throwable $exception) {
            Cache::forget($key . ':cooldown');
            throw $exception;
        }

        Cache::put($key, [
            'hash' => hash('sha256', $code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(5)->timestamp,
        ], now()->addMinutes(5));

        return true;
    }

    public function cooldownRemaining(int $actorId, string $action, string $target): int
    {
        return max(0, (int) Cache::get($this->key($actorId, $action, $target) . ':cooldown', 0) - now()->timestamp);
    }

    public function verify(int $actorId, string $action, string $target, string $code): bool
    {
        $key = $this->key($actorId, $action, $target);
        $record = Cache::get($key);
        if (!is_array($record) || ($record['attempts'] ?? 0) >= 5
            || ($record['expires_at'] ?? 0) < now()->timestamp
            || !preg_match('/^\d{6}$/', trim($code))) {
            return false;
        }

        if (!hash_equals((string) ($record['hash'] ?? ''), hash('sha256', trim($code)))) {
            $record['attempts'] = (int) ($record['attempts'] ?? 0) + 1;
            Cache::put($key, $record, now()->setTimestamp((int) $record['expires_at']));
            return false;
        }

        Cache::forget($key);
        Cache::forget($key . ':cooldown');

        return true;
    }

    private function key(int $actorId, string $action, string $target): string
    {
        return 'emergency-account-action:' . hash('sha256', $actorId . '|' . $action . '|' . strtolower(trim($target)));
    }
}
