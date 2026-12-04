<?php

namespace App\Support;

class EmployeeDisabilityDetails
{
    // Match the existing medical-assessment categories.
    public static function options(): array
    {
        return ['Physical', 'Visual', 'Hearing', 'Speech and Language', 'Intellectual', 'Psychosocial', 'Learning', 'Multiple Disabilities'];
    }

    public static function rules(): array
    {
        return [
            'disability_type' => ['exclude_unless:has_disability,1', 'required_if:has_disability,1', 'nullable', 'string', 'max:255'],
            'disability_type_other' => ['exclude_unless:has_disability,1', 'exclude_unless:disability_type,__other__', 'required_if:disability_type,__other__', 'string', 'max:255', 'not_in:__other__'],
        ];
    }

    public static function value(bool $hasDisability, array $validated): ?string
    {
        if (!$hasDisability) return null;

        return trim((string) (($validated['disability_type'] ?? '') === '__other__'
            ? ($validated['disability_type_other'] ?? '')
            : ($validated['disability_type'] ?? '')));
    }
}
