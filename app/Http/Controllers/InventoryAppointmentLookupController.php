<?php

namespace App\Http\Controllers;

use App\Services\AppointmentInventoryDispensing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class InventoryAppointmentLookupController extends Controller
{
    public function __invoke(Request $request, AppointmentInventoryDispensing $dispensing)
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $search = trim($validated['q'] ?? '');
        if ($search === '') {
            return response()->json(['appointments' => [], 'has_more' => false])
                ->header('Cache-Control', 'private, no-store');
        }
        if (!Schema::hasTable('appointment_inventory_issuances')) {
            return response()->json(['message' => 'Patient linking needs the new inventory migration. You can still issue stock without a patient.'], 503);
        }
        $query = $dispensing->eligibleAppointments()->with('user:id,name');
        if ($search !== '') {
            // Treat SQL wildcard characters as literal input, not a bulk lookup.
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(function ($query) use ($like) {
                foreach (['name', 'apt_id', 'student_number', 'student_id'] as $column) {
                    $query->orWhereRaw("appointments.{$column} LIKE ? ESCAPE '!'", [$like]);
                }
                $query->orWhereHas('user', fn ($users) => $users->whereRaw("name LIKE ? ESCAPE '!'", [$like]));
            });
        }
        $appointments = $query->orderByDesc('date')->orderByDesc('id')->limit(21)->get();

        return response()->json([
            'appointments' => $appointments->take(20)->map(fn ($appointment) => [
                'id' => $appointment->id,
                'name' => $appointment->name ?: $appointment->user?->name,
                'reference' => $appointment->apt_id ?: '#'.$appointment->id,
                'date' => $appointment->date,
                'time' => $appointment->time,
                'service' => $appointment->service,
                'status' => $appointment->status,
            ])->values(),
            'has_more' => $appointments->count() > 20,
        ])->header('Cache-Control', 'private, no-store');
    }
}
