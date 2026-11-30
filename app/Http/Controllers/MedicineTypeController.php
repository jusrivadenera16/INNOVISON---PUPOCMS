<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\MedicineType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\ModulePermissionService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class MedicineTypeController extends Controller
{
    public function storeForInventory(Request $request)
    {
        abort_unless(app(ModulePermissionService::class)->can($request->user(), 'inventory.manage'), 403);
        $request->validate(['name' => ['required', 'string', 'max:255']]);
        $name = preg_replace('/\s+/u', ' ', trim((string) $request->input('name')));
        $request->merge(['name' => $name]);
        $request->validate(['name' => ['required', 'not_regex:/[<>\x00-\x1F\x7F]/u']]);
        if (MedicineType::query()->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])->exists()) {
            throw ValidationException::withMessages(['name' => 'This medicine type already exists. Select it from the list.']);
        }
        try {
            $type = MedicineType::create(['name' => $name]);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['name' => 'This medicine type already exists. Select it from the list.']);
        }

        return response()->json(['medicine_type' => ['value' => (string) $type->id, 'label' => $type->name]], 201);
    }

    public function index(Request $request)
    {
        $month = $request->get('month', date('Y-m'));
        $medicineTypes = MedicineType::query()
            ->with(['items' => function ($query) {
                $query->orderBy('name');
            }])
            ->withCount('items')
            ->orderBy('name')
            ->get();

        return view('admin.reports.manage-medicine-types', compact('medicineTypes', 'month'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $normalizedName = mb_strtolower(trim((string) $request->name));
        $duplicateExists = MedicineType::query()
            ->whereRaw('LOWER(TRIM(name)) = ?', [$normalizedName])
            ->exists();

        if ($duplicateExists) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors([
                    'name' => 'This medicine type already exists.',
                ]);
        }

        MedicineType::create([
            'name' => trim((string) $request->name),
        ]);

        return redirect()->back()->with('success', 'New medicine type added.');
    }

    public function destroy($id)
    {
        $medicineType = MedicineType::findOrFail($id);

        DB::transaction(function () use ($medicineType) {
            Item::query()
                ->where('medicine_type_id', $medicineType->id)
                ->update([
                    'medicine_type_id' => null,
                    'medicine_type' => null,
                ]);

            $medicineType->delete();
        });

        return redirect()->back()->with('success', 'Medicine type removed successfully.');
    }
}
