<?php

namespace App\Support;

class LatestTravelDetails
{
    public static function rules(): array
    {
        return [
            'latest_travel_date' => ['exclude_unless:traveled_abroad,1', 'required_if:traveled_abroad,1', 'date_format:Y-m-d', 'before_or_equal:today'],
            'latest_travel_destination' => ['exclude_unless:traveled_abroad,1', 'required_if:traveled_abroad,1', 'string', 'max:150'],
            'latest_travel_other_country' => ['exclude_unless:traveled_abroad,1', 'exclude_unless:latest_travel_destination,__other__', 'required_if:latest_travel_destination,__other__', 'string', 'max:150', 'not_in:__other__'],
        ];
    }

    public static function values(bool $traveled, array $validated): array
    {
        return [
            'latest_travel_date' => $traveled ? ($validated['latest_travel_date'] ?? null) : null,
            'latest_travel_destination' => $traveled ? trim((string) (($validated['latest_travel_destination'] ?? '') === '__other__'
                ? ($validated['latest_travel_other_country'] ?? '')
                : ($validated['latest_travel_destination'] ?? ''))) : null,
        ];
    }
}
