<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\AppointmentInventoryIssuance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AppointmentInventoryDispensing
{
    public function eligibleAppointments(): Builder
    {
        return Appointment::query()->whereIn('status', ['Approved', 'Completed'])
            ->whereHas('user', fn ($query) => $query->visibleForAdminHubRecords());
    }

    /** Must be called inside the stock transaction. */
    public function lockAppointment(?int $id, string $token): ?Appointment
    {
        if (!$id) {
            return null;
        }
        if (!Schema::hasTable('appointment_inventory_issuances')) {
            throw ValidationException::withMessages(['issue_appointment_id' => 'Appointment dispensing is not installed yet. Please run the new inventory migration.']);
        }
        $appointment = $this->eligibleAppointments()->lockForUpdate()->find($id);
        if (!$appointment) {
            throw ValidationException::withMessages(['issue_appointment_id' => 'Select an Approved or Completed appointment for an active patient.']);
        }
        if (AppointmentInventoryIssuance::where('request_token', $token)->exists()) {
            throw ValidationException::withMessages(['issue_appointment_id' => 'This stock issuance was already saved. Refresh the inventory before trying again.']);
        }

        return $appointment;
    }
}
