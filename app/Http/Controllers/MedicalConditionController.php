<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\MedicalConditions; // Siguraduhing tugma sa model name mo

class MedicalConditionController extends Controller
{
    /**
     * Store a newly created medical condition.
     */
    public function store(Request $request)
    {
        if (is_string($request->input('name'))) {
            $request->merge(['name' => trim($request->input('name'))]);
        }
        $request->validate([
            'name' => 'required|string|max:255',
            'category_id' => 'required|exists:categories,id',
        ]);

        $normalizedName = mb_strtolower(trim((string) $request->name));

        $duplicateExists = MedicalConditions::query()
            ->whereRaw('LOWER(TRIM(name)) = ?', [$normalizedName])
            ->exists();

        if ($duplicateExists) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'This medical condition already exists in the MAR list.',
                    'errors' => ['name' => ['This medical condition already exists in the MAR list.']]], 422);
            }
            return redirect()
                ->back()
                ->withInput()
                ->withErrors([
                    'name' => 'This medical condition already exists in the MAR list.',
                ]);
        }

        $condition = MedicalConditions::create([
            'name' => trim((string) $request->name),
            'category_id' => $request->category_id,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'New condition added to MAR!', 'condition' => [
                'id' => $condition->id, 'name' => $condition->name, 'category_id' => $condition->category_id,
            ]], 201);
        }

        return redirect()->back()->with('success', 'New condition added to MAR!');
    }

    /**
     * Remove the specified medical condition (Soft Delete).
     */
    public function destroy($id)
    {
        $condition = MedicalConditions::findOrFail($id);
        $condition->delete();

        return redirect()->back()->with('success', 'Condition removed successfully.');
    }
}
