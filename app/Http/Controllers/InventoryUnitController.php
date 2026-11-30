<?php

namespace App\Http\Controllers;

use App\Models\InventoryUnit;
use App\Services\InventoryUnitCatalog;
use App\Services\ModulePermissionService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class InventoryUnitController extends Controller
{
    public function store(Request $request, InventoryUnitCatalog $catalog): JsonResponse
    {
        abort_unless(app(ModulePermissionService::class)->canAny($request->user(), [
            'inventory.manage',
        ]), 403);

        $request->validate(['name' => ['required', 'string', 'max:50']]);
        $name = preg_replace('/\s+/u', ' ', trim($request->string('name')->toString()));
        $request->merge(['name' => $name]);
        $request->validate(['name' => ['required', 'regex:/^[\pL\pN][\pL\pN\p{Zs}().\/%+°µμ-]*$/u']]);
        abort_unless(Schema::hasTable('inventory_units'), 503, 'Unit setup is pending. Please contact the system administrator.');
        $key = $catalog->key($name);
        if ($catalog->isDefault($name) || InventoryUnit::query()->where('normalized_name', $key)->exists()) {
            throw ValidationException::withMessages(['name' => 'This unit already exists. Select it from the unit list.']);
        }
        try {
            $unit = InventoryUnit::create(['name' => $name, 'normalized_name' => $key]);
        } catch (UniqueConstraintViolationException $exception) {
            // A simultaneous save must return a useful validation error, not a 500.
            throw ValidationException::withMessages(['name' => 'This unit already exists. Select it from the unit list.']);
        }

        return response()->json(['unit' => ['value' => $unit->name, 'label' => $unit->name]], 201);
    }
}
