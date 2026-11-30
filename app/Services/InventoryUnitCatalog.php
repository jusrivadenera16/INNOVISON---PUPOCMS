<?php

namespace App\Services;

use App\Models\InventoryUnit;
use Illuminate\Support\Facades\Schema;

class InventoryUnitCatalog
{
    public function defaults(): array
    {
        return [
            'Count Units' => [
                'pcs' => 'Pieces (pcs)', 'box' => 'Box', 'pack' => 'Pack',
                'set' => 'Set', 'pair' => 'Pair', 'dozen' => 'Dozen',
                'packet' => 'Packet', 'bundle' => 'Bundle', 'test' => 'Test', 'kit' => 'Kit',
            ],
            'Tablet/Capsule Units' => [
                'tablet' => 'Tablet', 'capsule' => 'Capsule', 'strip' => 'Strip',
                'blister' => 'Blister', 'suppository' => 'Suppository', 'lozenge' => 'Lozenge',
            ],
            'Liquid Units' => [
                'ml' => 'Milliliter (ml)', 'liter' => 'Liter', 'gallon' => 'Gallon',
                'bottle' => 'Bottle', 'drop' => 'Drop', 'dose' => 'Dose',
            ],
            'Inhalation Units' => [
                'nebule' => 'Nebule', 'respule' => 'Respule', 'puff' => 'Puff (Inhaler)',
            ],
            'Injectable Units' => [
                'vial' => 'Vial', 'ampule' => 'Ampule', 'syringe' => 'Syringe',
                'cartridge' => 'Cartridge', 'pre-filled syringe' => 'Pre-filled Syringe',
                'iv bag' => 'IV Bag', 'iu' => 'International Unit (IU)',
            ],
            'Powder/Topical Units' => [
                'sachet' => 'Sachet', 'tube' => 'Tube', 'jar' => 'Jar',
                'tin' => 'Tin', 'roll' => 'Roll', 'patch' => 'Patch',
            ],
            'Medical Supply Units' => [
                'swab' => 'Swab', 'pad' => 'Pad', 'cotton ball' => 'Cotton Ball',
                'gauze pad' => 'Gauze Pad', 'bandage' => 'Bandage', 'dressing' => 'Dressing',
            ],
            'Length/Sheet Units' => [
                'meter' => 'Meter', 'cm' => 'Centimeter (cm)', 'inch' => 'Inch',
                'yard' => 'Yard', 'sheet' => 'Sheet',
            ],
            'Weight/Mass Units' => [
                'mg' => 'Milligram (mg)', 'gram' => 'Gram (g)', 'kg' => 'Kilogram (kg)',
            ],
            'Other Units' => ['unit' => 'Unit', 'bag' => 'Bag', 'can' => 'Can'],
        ];
    }

    public function key(string $name): string
    {
        $name = (new InventoryDataNormalizer())->normalizeUnit($name);

        return mb_strtolower(preg_replace('/[^\pL\pN]+/u', '', $name) ?? $name);
    }

    public function isDefault(string $name): bool
    {
        $key = $this->key($name);
        foreach ($this->defaults() as $options) {
            foreach ($options as $value => $label) {
                if ($key === $this->key($value) || $key === $this->key($label)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function groups(array $existingUnits = []): array
    {
        $groups = $this->defaults();
        $known = array_merge(...array_values($groups));
        // Defaults still render during a rolling deployment before the new migration.
        if (Schema::hasTable('inventory_units')) {
            foreach (InventoryUnit::query()->orderBy('name')->pluck('name') as $name) {
                $groups['Custom Units'][$name] = $name;
                $known[$name] = $name;
            }
        }
        // Preserve exact historical/imported strings instead of silently selecting pcs.
        foreach ($existingUnits as $unit) {
            $unit = trim((string) $unit);
            if ($unit !== '' && !array_key_exists($unit, $known)) {
                $groups['Existing Units'][$unit] = $unit;
                $known[$unit] = $unit;
            }
        }

        return $groups;
    }
}
