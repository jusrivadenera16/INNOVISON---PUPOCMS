<?php

namespace App\Http\Controllers;

use App\Services\AppointmentInventoryDispensing;
use Illuminate\Http\Request;

class InventoryAppointmentLookupController extends Controller
{
    public function __invoke(Request $request, AppointmentInventoryDispensing $dispensing)
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        return response()->json($dispensing->searchPatients(trim($validated['q'] ?? '')))
            ->header('Cache-Control', 'private, no-store');
    }
}
