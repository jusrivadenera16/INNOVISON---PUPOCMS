<?php

namespace App\Services;

use App\Models\Item;
use Illuminate\Support\Facades\Validator;

class InventoryExpirationInput
{
    public function resolve(array $input, ?Item $item = null): array
    {
        if (!in_array($input['category'] ?? '', ['Medicine', 'Supplies'], true)) {
            return ['expiration_date' => null, 'expiration_precision' => null];
        }

        $value = trim((string) ($input['expiration_date'] ?? ''));
        $precision = $input['expiration_precision'] ?? null;
        if ($precision !== null) {
            Validator::make(['expiration_precision' => $precision], [
                'expiration_precision' => ['required', 'in:month,date,not_indicated'],
            ])->validate();
            $rules = match ($precision) {
                'month' => ['required', 'date_format:Y-m', 'after_or_equal:1900-01', 'before_or_equal:2100-12'],
                'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2100-12-31'],
                'not_indicated' => ['prohibited'],
            };
            Validator::make(['expiration_date' => $value], ['expiration_date' => $rules], [
                'expiration_date.required' => 'Choose an expiration date, or select Not Indicated if none is printed.',
                'expiration_date.prohibited' => 'Not Indicated must not include an expiration date.',
            ])->validate();
        }

        $date = (new InventoryDataNormalizer())->normalizeExpirationDate($value);
        // Older callers (including reviewed imports) keep their existing date parsing.
        // Preserve known precision only when they have not changed the saved date.
        if ($precision === null && $item?->expiration_date?->format('Y-m-d') === $date) {
            $precision = $item?->expiration_precision;
        }

        return ['expiration_date' => $date, 'expiration_precision' => $precision];
    }
}
