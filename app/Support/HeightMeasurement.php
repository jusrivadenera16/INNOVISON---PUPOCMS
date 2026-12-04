<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class HeightMeasurement
{
    public static function decimalFeet($value, float $maximum = 10): ?string
    {
        if (!is_scalar($value)) return null;
        $raw = trim(str_replace(['’', '′', '“', '”', '″'], ["'", "'", '"', '"', '"'], (string) $value));
        if (preg_match('/^(\d+)\s*(?:\'|ft|feet)\s*(\d{1,2})?\s*(?:"|in|inch|inches)?\s*$/i', $raw, $match)) {
            $inches = (int) ($match[2] ?? 0);
            if ($inches > 11) return null;
            $feet = (int) $match[1] + $inches / 12;
        } elseif (preg_match('/^\d+(?:\.\d+)?(?:\s*ft)?$/i', $raw)) {
            $feet = (float) preg_replace('/\s*ft$/i', '', $raw);
        } else {
            return null;
        }

        return $feet >= 1 && $feet <= $maximum ? number_format($feet, 2, '.', '') : null;
    }

    public static function display($value): string
    {
        $decimal = self::decimalFeet($value);
        if ($decimal === null) return is_scalar($value) ? trim((string) $value) : '';
        $inches = (int) round((float) $decimal * 12);
        return intdiv($inches, 12)."'".($inches % 12);
    }

    public static function rules(float $maximum = 10): array
    {
        return ['nullable', function ($attribute, $value, $fail) use ($maximum) {
            if (self::decimalFeet($value, $maximum) === null) {
                $fail("Use feet and inches, e.g. 5'5. Inches must be 0-11; height must be 1'0 to {$maximum}'0.");
            }
        }];
    }

    public static function normalizeRequest(Request $request): void
    {
        if (!$request->filled('height')) return;
        $height = self::decimalFeet($request->input('height'));
        if ($height === null) {
            throw ValidationException::withMessages(['height' => "Use feet and inches, e.g. 5'5. Inches must be 0-11; height must be 1'0 to 10'0."]);
        }
        // Keep existing decimal clients/drafts unchanged; only convert feet/inches text.
        if (!preg_match('/^\d+(?:\.\d+)?$/', (string) $request->input('height'))) {
            $request->merge(['height' => $height]);
        }
    }
}
