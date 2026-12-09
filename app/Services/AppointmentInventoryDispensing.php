<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\AppointmentInventoryIssuance;
use App\Models\DependentsProfile;
use App\Models\EmployeeHealthProfile;
use App\Models\GuestProfile;
use App\Models\HealthProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AppointmentInventoryDispensing
{
    public function eligibleAppointments(): Builder
    {
        return Appointment::query()->whereIn('status', ['Approved', 'Completed'])
            ->whereHas('user', fn ($query) => $query->visibleForAdminHubRecords());
    }

    /**
     * Search clinic records even when the person has never booked an appointment.
     * Encrypted identity fields are searched after model decryption; only a small
     * identity projection is selected for those records.
     */
    public function searchPatients(string $search): array
    {
        $search = trim($search);
        if ($search === '' || mb_strlen($search) < 2) {
            return ['patients' => [], 'has_more' => false];
        }

        $needle = mb_strtolower($search);
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
        $patients = [];

        if (Schema::hasTable('health_profiles')) {
            HealthProfile::query()
                ->select(['id', 'user_id', 'student_number', 'reference_number', 'student_id', 'health_form_category'])
                ->with(['user' => fn ($query) => $query->select($this->userIdentityColumns(true))])
                ->where(function ($query) use ($like) {
                    foreach (['student_number', 'reference_number', 'student_id'] as $column) {
                        $query->orWhereRaw("health_profiles.{$column} LIKE ? ESCAPE '!'", [$like]);
                    }
                    $query->orWhereHas('user', fn ($users) => $users->whereRaw("name LIKE ? ESCAPE '!'", [$like]));
                })
                ->orderByDesc('id')
                ->limit(25)
                ->get()
                ->each(function (HealthProfile $profile) use (&$patients, $needle): void {
                    $candidate = $this->healthProfilePatient($profile);
                    if ($candidate && $this->matchesPatient($candidate, $needle)) {
                        $patients[] = $candidate;
                    }
                });
        }

        if (Schema::hasTable('health_profile_emp')) {
            $this->scanIdentityProfiles(
                EmployeeHealthProfile::class,
                ['name', 'first_name', 'middle_name', 'last_name', 'suffix_name', 'employee_number', 'id_number'],
                $needle,
                fn (EmployeeHealthProfile $profile) => $this->employeePatient($profile),
                $patients
            );
        }

        if (Schema::hasTable('dependents_profiles')) {
            $this->scanIdentityProfiles(
                DependentsProfile::class,
                ['first_name', 'middle_name', 'last_name', 'suffix_name', 'id_number'],
                $needle,
                fn (DependentsProfile $profile) => $this->linkedProfilePatient($profile, 'Dependent', 'id_number', 'ID Number'),
                $patients
            );
        }

        if (Schema::hasTable('guest_profiles')) {
            $this->scanIdentityProfiles(
                GuestProfile::class,
                ['first_name', 'middle_name', 'last_name', 'suffix_name', 'id_number'],
                $needle,
                fn (GuestProfile $profile) => $this->linkedProfilePatient($profile, 'Guest', 'id_number', 'ID Number'),
                $patients
            );
        }

        $matchedUserIds = collect($patients)->pluck('user_id')->filter()->unique()->all();
        $appointmentResults = $this->matchingAppointmentPatients($like, $needle, $matchedUserIds);
        $patients = array_merge($patients, $appointmentResults);

        $patients = collect($patients)
            ->unique(fn (array $patient) => $patient['record_type'].':'.$patient['record_id'])
            ->sortBy(fn (array $patient) => mb_strtolower($patient['name']))
            ->values();

        $hasMore = $patients->count() > 20;
        $visible = $patients->take(20)->values();
        $userIds = $visible->pluck('user_id')->filter()->unique()->values();
        $appointmentsByUser = $userIds->isEmpty()
            ? collect()
            : $this->eligibleAppointments()
                ->whereIn('user_id', $userIds)
                ->orderByDesc('date')->orderByDesc('id')
                ->get()
                ->groupBy('user_id');

        return [
            'patients' => $visible->map(function (array $patient) use ($appointmentsByUser): array {
                $appointments = $patient['record_type'] === 'appointment'
                    ? [$patient['appointment']]
                    : ($appointmentsByUser->get($patient['user_id'], collect())->take(10)
                        ->map(fn (Appointment $appointment) => $this->appointmentPayload($appointment))->all());

                return [
                    'record_type' => $patient['record_type'],
                    'record_id' => $patient['record_id'],
                    'name' => $patient['name'],
                    'type_label' => $patient['type_label'],
                    'identifier_type' => $patient['identifier_type'],
                    'identifier' => $patient['identifier'],
                    'appointments' => $appointments,
                ];
            })->all(),
            'has_more' => $hasMore,
        ];
    }

    /** Resolve and lock the selected patient source before stock is changed. */
    public function lockPatient(?string $type, ?int $id): ?array
    {
        if (!$type && !$id) {
            return null;
        }
        if (!$type || !$id) {
            throw ValidationException::withMessages(['issue_patient_record_id' => 'Choose a patient from the search results, or clear the selection.']);
        }

        if ($type === 'appointment') {
            $appointment = $this->eligibleAppointments()->lockForUpdate()->find($id);
            if (!$appointment) {
                throw ValidationException::withMessages(['issue_patient_record_id' => 'The selected appointment patient is no longer eligible. Search again.']);
            }

            return [
                'record_type' => 'appointment',
                'record_id' => $appointment->id,
                'name' => trim((string) ($appointment->name ?: $appointment->user?->name)),
                'type_label' => 'Appointment patient',
                'identifier_type' => trim((string) ($appointment->apt_id ? 'Appointment' : '')),
                'identifier' => trim((string) $appointment->apt_id),
                'user_id' => (int) $appointment->user_id,
            ];
        }

        $profile = match ($type) {
            'student', 'applicant' => Schema::hasTable('health_profiles')
                ? HealthProfile::query()->select(['id', 'user_id', 'student_number', 'reference_number', 'student_id', 'health_form_category'])
                    ->with(['user' => fn ($query) => $query->select($this->userIdentityColumns(true))])->lockForUpdate()->find($id)
                : null,
            'employee' => Schema::hasTable('health_profile_emp')
                ? EmployeeHealthProfile::query()->select($this->identityColumns(EmployeeHealthProfile::class, ['name', 'first_name', 'middle_name', 'last_name', 'suffix_name', 'employee_number', 'id_number']))
                    ->with(['user' => fn ($query) => $query->select($this->userIdentityColumns())])->lockForUpdate()->find($id)
                : null,
            'dependent' => Schema::hasTable('dependents_profiles')
                ? DependentsProfile::query()->select($this->identityColumns(DependentsProfile::class, ['first_name', 'middle_name', 'last_name', 'suffix_name', 'id_number']))
                    ->with(['user' => fn ($query) => $query->select($this->userIdentityColumns())])->lockForUpdate()->find($id)
                : null,
            'guest' => Schema::hasTable('guest_profiles')
                ? GuestProfile::query()->select($this->identityColumns(GuestProfile::class, ['first_name', 'middle_name', 'last_name', 'suffix_name', 'id_number']))
                    ->with(['user' => fn ($query) => $query->select($this->userIdentityColumns())])->lockForUpdate()->find($id)
                : null,
            default => null,
        };

        if (!$profile) {
            throw ValidationException::withMessages(['issue_patient_record_id' => 'The selected patient record is no longer available. Search again or leave the patient blank.']);
        }

        $patient = match ($type) {
            'student', 'applicant' => $this->healthProfilePatient($profile),
            'employee' => $this->employeePatient($profile),
            'dependent' => $this->linkedProfilePatient($profile, 'Dependent', 'id_number', 'ID Number'),
            'guest' => $this->linkedProfilePatient($profile, 'Guest', 'id_number', 'ID Number'),
        };

        if (!$patient || $patient['record_type'] !== $type) {
            throw ValidationException::withMessages(['issue_patient_record_id' => 'The selected patient record no longer matches. Search again.']);
        }

        return $patient;
    }

    /** Must be called inside the stock transaction. */
    public function lockAppointment(?int $id, string $token, ?int $patientUserId = null): ?Appointment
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
        if (!$patientUserId || (int) $appointment->user_id !== $patientUserId) {
            throw ValidationException::withMessages(['issue_appointment_id' => 'The selected appointment does not belong to the selected patient.']);
        }
        if (AppointmentInventoryIssuance::where('request_token', $token)->exists()) {
            throw ValidationException::withMessages(['issue_appointment_id' => 'This stock issuance was already saved. Refresh the inventory before trying again.']);
        }

        return $appointment;
    }

    private function scanIdentityProfiles(string $modelClass, array $fields, string $needle, callable $toPatient, array &$patients): void
    {
        $selected = $this->identityColumns($modelClass, $fields);
        $matched = 0;
        $modelClass::query()->select($selected)
            ->with(['user' => fn ($query) => $query->select($this->userIdentityColumns())])
            ->orderBy('id')->chunkById(200, function ($records) use ($needle, $toPatient, &$patients, &$matched): bool {
                foreach ($records as $record) {
                    $patient = $toPatient($record);
                    if ($patient && $this->matchesPatient($patient, $needle)) {
                        $patients[] = $patient;
                        $matched++;
                    }
                }

                return $matched < 25;
            });
    }

    private function identityColumns(string $modelClass, array $fields): array
    {
        /** @var Model $prototype */
        $prototype = new $modelClass();
        $table = $prototype->getTable();
        $available = Schema::getColumnListing($table);
        $selected = array_values(array_intersect(array_unique(array_merge(['id', 'user_id'], $fields)), $available));
        foreach ($fields as $field) {
            $encryptedColumn = config("health_data_encryption.fields.{$table}.{$field}");
            if ($encryptedColumn && in_array($encryptedColumn, $available, true)) {
                $selected[] = $encryptedColumn;
            }
        }

        return array_values(array_unique($selected));
    }

    private function userIdentityColumns(bool $studentIdentifiers = false): array
    {
        $columns = $studentIdentifiers
            ? ['id', 'name', 'status', 'student_number', 'student_id', 'reference_number']
            : ['id', 'name', 'status'];

        return array_values(array_intersect($columns, Schema::getColumnListing('users')));
    }

    private function healthProfilePatient(HealthProfile $profile): ?array
    {
        $user = $profile->user;
        $name = trim((string) ($user?->name ?? ''));
        if ($name === '') {
            return null;
        }
        $studentNumber = $this->usableIdentifier($profile->student_number ?: $user?->student_number);
        $reference = $this->usableIdentifier($profile->reference_number ?: $user?->reference_number);
        $studentId = $this->usableIdentifier($profile->student_id ?: $user?->student_id);
        $category = strtolower(trim((string) $profile->health_form_category));
        $isApplicant = str_contains($category, 'applicant') || ($studentNumber === '' && $reference !== '');

        return [
            'record_type' => $isApplicant ? 'applicant' : 'student',
            'record_id' => (int) $profile->id,
            'name' => $name,
            'type_label' => $isApplicant ? 'Applicant' : 'Student',
            'identifier_type' => $studentNumber !== '' ? 'Student Number' : ($reference !== '' ? 'Reference Number' : ($studentId !== '' ? 'Student ID' : '')),
            'identifier' => $studentNumber ?: ($reference ?: $studentId),
            'user_id' => (int) ($profile->user_id ?: 0),
        ];
    }

    private function employeePatient(EmployeeHealthProfile $profile): ?array
    {
        $name = trim((string) ($profile->name ?? ''));
        if ($name === '') {
            $name = trim(implode(' ', array_filter([
                (string) ($profile->first_name ?? ''), (string) ($profile->middle_name ?? ''),
                (string) ($profile->last_name ?? ''), (string) ($profile->suffix_name ?? ''),
            ])));
        }
        $name = $name ?: trim((string) ($profile->user?->name ?? ''));
        if ($name === '') {
            return null;
        }
        $employeeNumber = $this->usableIdentifier($profile->employee_number ?? '');
        $idNumber = $this->usableIdentifier($profile->id_number ?? '');

        return [
            'record_type' => 'employee', 'record_id' => (int) $profile->id,
            'name' => $name, 'type_label' => 'Employee',
            'identifier_type' => $employeeNumber !== '' ? 'Employee Number' : ($idNumber !== '' ? 'ID Number' : ''),
            'identifier' => $employeeNumber ?: $idNumber,
            'user_id' => (int) ($profile->user_id ?: 0),
        ];
    }

    private function linkedProfilePatient(Model $profile, string $type, string $identifierField, string $identifierLabel): ?array
    {
        $name = trim(implode(' ', array_filter([
            (string) ($profile->first_name ?? ''), (string) ($profile->middle_name ?? ''),
            (string) ($profile->last_name ?? ''), (string) ($profile->suffix_name ?? ''),
        ])));
        $name = $name ?: trim((string) ($profile->user?->name ?? ''));
        if ($name === '') {
            return null;
        }
        $identifier = $this->usableIdentifier($profile->{$identifierField} ?? '');

        return [
            'record_type' => strtolower($type), 'record_id' => (int) $profile->id,
            'name' => $name, 'type_label' => $type,
            'identifier_type' => $identifier !== '' ? $identifierLabel : '',
            'identifier' => $identifier,
            'user_id' => (int) ($profile->user_id ?: 0),
        ];
    }

    private function matchesPatient(array $patient, string $needle): bool
    {
        foreach ([$patient['name'] ?? '', $patient['identifier'] ?? ''] as $value) {
            if ($value !== '' && mb_strpos(mb_strtolower((string) $value), $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    private function usableIdentifier(mixed $value): string
    {
        $identifier = trim((string) ($value ?? ''));

        return in_array(mb_strtolower($identifier), ['', 'n/a', 'na', 'none', '-'], true) ? '' : $identifier;
    }

    private function matchingAppointmentPatients(string $like, string $needle, array $matchedUserIds): array
    {
        $appointments = $this->eligibleAppointments()
            ->with('user:id,name,status')
            ->where(function ($query) use ($like) {
                foreach (['name', 'apt_id', 'student_number', 'student_id'] as $column) {
                    $query->orWhereRaw("appointments.{$column} LIKE ? ESCAPE '!'", [$like]);
                }
                $query->orWhereHas('user', fn ($users) => $users->whereRaw("name LIKE ? ESCAPE '!'")->addBinding([$like], 'where'));
            })
            ->orderByDesc('date')->orderByDesc('id')
            ->limit(25)
            ->get();

        return $appointments
            ->reject(fn (Appointment $appointment) => $appointment->user_id && in_array((int) $appointment->user_id, $matchedUserIds, true))
            ->map(function (Appointment $appointment): ?array {
                $name = trim((string) ($appointment->name ?: $appointment->user?->name));
                if ($name === '') {
                    return null;
                }
                $patient = [
                    'record_type' => 'appointment', 'record_id' => (int) $appointment->id,
                    'name' => $name, 'type_label' => 'Appointment patient',
                    'identifier_type' => trim((string) ($appointment->apt_id ? 'Appointment' : '')),
                    'identifier' => trim((string) $appointment->apt_id),
                    'user_id' => (int) ($appointment->user_id ?: 0),
                    'appointment' => $this->appointmentPayload($appointment),
                ];

                return $patient;
            })
            ->filter()->values()->all();
    }

    private function appointmentPayload(Appointment $appointment): array
    {
        return [
            'id' => (int) $appointment->id,
            'reference' => trim((string) ($appointment->apt_id ?? '')),
            'date' => $appointment->date,
            'time' => $appointment->time,
            'service' => $appointment->service,
            'status' => $appointment->status,
        ];
    }
}
