<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

class ReportExportProgress
{
    public const ATTRIBUTE = 'report_export_progress';
    public const STATUS_ATTRIBUTE = 'report_export_progress_status';

    public static function key(int $userId, string $path, string $id): string
    {
        return 'report-export-progress:'.hash('sha256', $userId.'|'.$path.'|'.$id);
    }

    public static function read(string $key): array
    {
        try {
            return Cache::store('file')->get($key) ?: ['percent' => 0, 'label' => 'Preparing document'];
        } catch (\Throwable) {
            // Progress is optional; a cache problem must not block the actual export.
            return ['percent' => 0, 'label' => 'Preparing document'];
        }
    }

    public static function report(int $percent, string $label): void
    {
        $request = request();
        $state = $request->attributes->get(self::ATTRIBUTE);
        if (!$state) return;

        $percent = max($state['percent'] ?? 0, min(85, max(0, $percent)));
        $request->attributes->set(self::ATTRIBUTE, ['key' => $state['key'], 'percent' => $percent]);
        try {
            // Metadata only: no patient data, report bytes, filters or persistent export jobs.
            Cache::store('file')->put($state['key'], ['percent' => $percent, 'label' => $label], now()->addMinutes(10));
        } catch (\Throwable) {
            $request->attributes->remove(self::ATTRIBUTE);
        }
    }
}
