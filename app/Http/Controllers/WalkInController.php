<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Appointment;
use App\Models\HealthFormSubmission;
use App\Models\HealthProfile;
use App\Models\EmployeeHealthProfile;
use App\Models\HealthProfileCorrectionRequest;
use App\Models\HealthProfileStaff;
use App\Models\DependentsProfile;
use App\Models\AdminHub;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\ActivityLog;
use App\Models\ClinicServiceOption;
use App\Models\Consultation;
use App\Models\ConsultationEvaluation;
use App\Models\ConsultationDraft;
use App\Models\ConsultationMedicine;
use App\Models\ConsultationSupply;
use App\Models\MarClearanceSubcategory;
use App\Models\MarClearanceSubcategorySource;
use App\Models\MarClearanceType;
use App\Services\MarClearanceIssuanceService;
use App\Services\PuptasWebhookService;
use App\Services\StudentNotificationMailer;
use App\Services\EmployeeHealthFormPdfService;
use App\Services\EmployeeHealthFormHistoryService;
use App\Services\HealthFileStorage;
use App\Support\SensitiveLogRedactor;
use App\Services\HealthFormPdfSnapshotService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WalkInController extends Controller
{
    private function healthFiles(): HealthFileStorage
    {
        return app(HealthFileStorage::class);
    }

    private function normalizeConsultationSource(?string $source): string
    {
        $source = strtolower(trim((string) $source));

        return in_array($source, ['online', 'walkin', 'assisted'], true)
            ? $source
            : 'walkin';
    }

    private function resolveApplicantClearanceTarget(?HealthProfile $profile): ?array
    {
        $category = strtolower(trim((string) optional($profile)->health_form_category));
        if ($category === '' || $category === 'general' || $category === 'student') {
            return null;
        }

        return $this->resolveClearanceTargetForWorkflow(
            $profile->health_form_category,
            MarClearanceSubcategorySource::APPLICANT_FINAL_REVIEW,
            ['ojt', 'on the job', 'freshman', 'freshmen', 'returnee']
        );
    }

    private function hasCompletedHealthForm(?HealthProfile $healthProfile, ?User $user): bool
    {
        if (!$healthProfile && $user) {
            $user->loadMissing('healthProfile');
            $healthProfile = $user->healthProfile;
        }

        if (!$healthProfile && !$user) {
            return false;
        }

        // Applicant records already placed in this queue have a saved Health Form
        // and an encoded assessment. Older records may not have a linked submission
        // row, so the queue state remains authoritative for those applicants.
        if ($healthProfile
            && $user
            && strcasecmp(trim((string) $healthProfile->clearance_status), 'For Final Review') === 0
            && !$this->isStudentOjtHealthProfileUser($user)) {
            return true;
        }

        $submissions = HealthFormSubmission::query();
        $this->applyCompletedHealthFormSubmissionRule($submissions);

        return $submissions->where(function ($query) use ($healthProfile, $user) {
            if ($healthProfile) {
                $query->where('health_profile_id', $healthProfile->id);
            }

            if ($user) {
                if ($healthProfile) {
                    $query->orWhere('user_id', $user->id);
                } else {
                    $query->where('user_id', $user->id);
                }
            }
        })->exists();
    }

    private function applyCompletedHealthFormSubmissionRule($query): void
    {
        $query->whereIn('status', [
            HealthFormSubmission::STATUS_SUBMITTED,
            'under_review',
            HealthFormSubmission::STATUS_APPROVED,
            HealthFormSubmission::STATUS_NEEDS_CORRECTION,
            'Approved',
        ])->where(function ($timestampQuery) {
            $timestampQuery->whereNotNull('submitted_at')
                ->orWhereNotNull('approved_at');
        });
    }

    private function healthProfileMatchesResolvedApplicant(HealthProfile $profile, User $resolvedUser): bool
    {
        $profileUser = $profile->user;
        if (!$profileUser) {
            return false;
        }

        if ((int) $profileUser->id === (int) $resolvedUser->id) {
            return true;
        }

        $profileEmail = strtolower(trim((string) $profileUser->email));
        $resolvedEmail = strtolower(trim((string) $resolvedUser->email));
        if ($profileEmail !== '' && $resolvedEmail !== '') {
            return hash_equals($profileEmail, $resolvedEmail);
        }

        $resolvedName = trim((string) ($resolvedUser->name ?: implode(' ', array_filter([
            $resolvedUser->first_name,
            $resolvedUser->middle_name,
            $resolvedUser->last_name,
        ]))));

        return $this->namesRoughlyMatch($resolvedName, $profileUser);
    }

    private function hasSubmittedClinicHealthForm(HealthProfile|EmployeeHealthProfile|null $profile): bool
    {
        if (!$profile) return false;
        $column = $profile instanceof EmployeeHealthProfile ? 'employee_health_profile_id' : 'health_profile_id';
        $submission = HealthFormSubmission::query()
            ->where($column, $profile->id)
            ->whereIn('status', ['requested', 'submitted', 'under_review', 'needs_correction', 'approved', 'Approved'])
            ->latest('id')->first();

        return $submission
            && in_array(strtolower((string) $submission->status), ['submitted', 'under_review', 'needs_correction', 'approved'], true)
            && ($submission->submitted_at || $submission->approved_at);
    }

    private function healthFormNotSubmittedResponse()
    {
        return response()->json([
            'success' => false,
            'code' => 'health_form_not_completed',
            'message' => 'Not Yet Submitted. A submitted Health Information Form is required before reviewing or approving this record.',
        ], 422);
    }

    private function reviewableClinicSubmission(HealthProfile|EmployeeHealthProfile|null $profile): ?HealthFormSubmission
    {
        if (!$profile) return null;
        $column = $profile instanceof EmployeeHealthProfile ? 'employee_health_profile_id' : 'health_profile_id';
        $submission = HealthFormSubmission::query()->where($column, $profile->id)->latest('id')->first();

        return $submission && !$submission->approved_at && $submission->submitted_at
            && in_array(strtolower((string) $submission->status), ['submitted', 'under_review'], true)
            ? $submission : null;
    }

    private function clinicHealthFormPreview(HealthProfile|EmployeeHealthProfile|null $profile): ?array
    {
        if (!$profile) return null;
        $key = $profile instanceof EmployeeHealthProfile ? 'employee_health_profile_id' : 'health_profile_id';
        $submission = HealthFormSubmission::query()->where($key, $profile->id)
            ->whereNotIn('status', ['cancelled', 'canceled', 'rejected'])->latest('id')->first();
        if (!$submission) return null;
        $certificateRequest = null;
        $selection = data_get($submission->profile_snapshot, 'medical_certificate_request');
        if (!$submission->approved_at && $submission->submitted_at
            && in_array(strtolower((string) $submission->status), ['submitted', 'under_review'], true)) {
            $previous = HealthFormSubmission::query()->where($key, $profile->id)->where('user_id', $profile->user_id)
                ->where('id', '<', $submission->id)->whereIn('status', ['approved', 'Approved'])
                ->whereNotNull('approved_at')->latest('id')->first();
            // Older clinic-started requests predate the saved certificate selection.
            if ($previous && !$selection && \Schema::hasTable('health_profile_correction_requests')) {
                $request = HealthProfileCorrectionRequest::query()->where($key, $profile->id)->where('user_id', $profile->user_id)
                    ->where('health_form_submission_id', $submission->id)->latest('id')->first();
                $clinicStarted = data_get($request?->metadata, 'request_source') === 'clinic'
                    || data_get($request?->metadata, 'employee_login_required') === false;
                if ($clinicStarted) {
                    $type = $profile instanceof EmployeeHealthProfile ? 'employee' : 'student';
                    $choices = app(\App\Services\MedicalClearancePurposeCatalog::class)->options($type, $profile)
                        ->where('category', $submission->category);
                    $selection = ['label' => $choices->count() === 1 ? $choices->first()['label'] : 'Not selected'];
                }
            }
            if ($previous && is_array($selection) && is_string($selection['label'] ?? null) && $selection['label'] !== '') $certificateRequest = [
                'type' => $selection['label'], 'previous_approved_at' => $previous->approved_at->format('M d, Y, g:i A'),
            ];
        }
        return ['submission_id' => $submission->id,
            'category' => $submission->category ? app(\App\Services\HealthRecordCategoryFilter::class)->label($submission->category) : 'Not specified',
            'status' => strtolower((string) $submission->status), 'submitted' => (bool) $submission->submitted_at,
            'approved_at' => $submission->approved_at?->format('M d, Y, g:i A'), 'certificate_request' => $certificateRequest,
            'certificate_preparation_available' => (bool) $certificateRequest
                && (bool) data_get($submission->profile_snapshot, 'medical_certificate_request.purpose')];
    }

    private function requireReviewableClinicSubmission(HealthProfile|EmployeeHealthProfile $profile): HealthFormSubmission
    {
        $submission = $this->reviewableClinicSubmission($profile);
        if (!$submission) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'reference_number' => ['No new submitted Health Form is awaiting review. This record is view-only. Start a new Health Form before another assessment.'],
            ]);
        }

        return $submission;
    }

    private function resolveClearanceTargetForWorkflow(
        ?string $category,
        string $sourceWorkflow,
        array $additionalAliases = []
    ): ?array {
        return app(MarClearanceIssuanceService::class)->resolveClearanceTargetForWorkflow(
            $category,
            $sourceWorkflow,
            $additionalAliases
        );
    }

    private function normalizeHeightToDecimalFeet($value): ?string
    {
        return \App\Support\HeightMeasurement::decimalFeet($value);
    }

    private function consultationAppointmentNumberSessionKey($staffId, $studentId, string $source): string
    {
        $identity = implode('|', [
            (string) ($staffId ?: 'guest'),
            (string) $studentId,
            $this->normalizeConsultationSource($source),
        ]);

        return 'consultation_appointment_number.' . hash('sha256', $identity);
    }

    private function consultationStartSessionKey($staffId, $studentId, string $source): string
    {
        $identity = implode('|', [
            (string) ($staffId ?: 'guest'),
            (string) $studentId,
            $this->normalizeConsultationSource($source),
        ]);

        return 'consultation_started_at.' . hash('sha256', $identity);
    }

    private function normalizeLookupName(?string $value): string
    {
        $value = Str::upper((string) $value);
        $value = preg_replace('/[^A-Z\s]/', ' ', $value) ?? '';
        $value = preg_replace('/\s+/', ' ', $value) ?? '';

        return trim($value);
    }

    private function logReferenceLookup(
        Request $request,
        string $referenceNumber,
        bool $found = false,
        ?string $applicantName = null,
        ?string $errorMessage = null,
        ?array $metadata = null
    ): void
    {
        $user = auth()->user();
        $lookupStatus = $found ? 'found' : ($errorMessage !== null ? 'error' : 'not_found');
        $maskedReferenceNumber = SensitiveLogRedactor::identifier($referenceNumber);
        $maskedApplicantName = SensitiveLogRedactor::name($applicantName);
        $description = match ($lookupStatus) {
            'found' => "Reference lookup successful for: {$maskedReferenceNumber}" . ($maskedApplicantName ? " ({$maskedApplicantName})" : ''),
            'error' => 'Reference lookup error.',
            'not_found' => "Reference lookup failed - no applicant found for: {$maskedReferenceNumber}",
        };

        $activityMetadata = $metadata ?? [];
        $activityMetadata['reference_number'] = $maskedReferenceNumber;
        $activityMetadata['lookup_status'] = $lookupStatus;
        if ($maskedApplicantName) {
            $activityMetadata['applicant_name'] = $maskedApplicantName;
        }
        if (array_key_exists('local_email', $activityMetadata)) {
            $activityMetadata['local_email'] = SensitiveLogRedactor::email((string) $activityMetadata['local_email']);
        }
        if ($errorMessage !== null) {
            $activityMetadata['error'] = 'Lookup error.';
        }

        ActivityLog::create([
            'user_id' => $user?->id,
            'user_name' => $user?->name ?? $user?->email ?? 'System',
            'user_role' => $user ? strtolower((string) ($user->user_role ?? '')) : null,
            'action' => 'Reference Lookup',
            'module' => 'Patient Intake',
            'event_type' => 'reference_lookup',
            'description' => $description,
            'route_name' => optional($request->route())->getName(),
            'http_method' => strtoupper((string) $request->method()),
            'request_path' => '/' . ltrim((string) ($request->route()?->uri() ?? $request->path()), '/'),
            'status_code' => $errorMessage ? 422 : 200,
            'subject_type' => 'applicant',
            'subject_id' => $maskedReferenceNumber,
            'metadata' => $activityMetadata,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);
    }

    private function namesRoughlyMatch(?string $extractedName, User $student): bool
    {
        $needle = $this->normalizeLookupName($extractedName);
        if ($needle === '') {
            return true;
        }

        $candidates = array_filter([
            $student->name ?? '',
            trim(implode(' ', array_filter([
                $student->first_name ?? '',
                $student->middle_name ?? '',
                $student->last_name ?? '',
            ]))),
            trim(implode(' ', array_filter([
                $student->first_name ?? '',
                $student->last_name ?? '',
            ]))),
        ]);

        foreach ($candidates as $candidate) {
            $normalizedCandidate = $this->normalizeLookupName($candidate);
            if ($normalizedCandidate === '') {
                continue;
            }

            if ($normalizedCandidate === $needle) {
                return true;
            }

            if (Str::contains($normalizedCandidate, $needle) || Str::contains($needle, $normalizedCandidate)) {
                return true;
            }

            $needleParts = array_values(array_filter(explode(' ', $needle)));
            $candidateParts = array_values(array_filter(explode(' ', $normalizedCandidate)));

            if (count($needleParts) >= 2 && count($candidateParts) >= 2) {
                $firstMatches = ($needleParts[0] ?? null) === ($candidateParts[0] ?? null);
                $lastMatches = ($needleParts[count($needleParts) - 1] ?? null) === ($candidateParts[count($candidateParts) - 1] ?? null);

                if ($firstMatches && $lastMatches) {
                    return true;
                }
            }
        }

        return false;
    }

    private function findUserByIdentifier(string $identifier): ?User
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        $normalizedIdentifier = strtoupper($identifier);

        $user = User::with(['healthProfile', 'dependentProfile', 'employeeHealthProfile'])
            ->visibleForAdminHubRecords()
            ->where(function ($query) use ($identifier, $normalizedIdentifier) {
                $query->where(function ($exactQuery) use ($identifier) {
                    if (\Schema::hasColumn('users', 'employee_number')) {
                        $exactQuery->orWhere('employee_number', $identifier);
                    }

                    if (\Schema::hasColumn('users', 'student_number')) {
                        $exactQuery->orWhere('student_number', $identifier);
                    }

                    if (\Schema::hasColumn('users', 'reference_number')) {
                        $exactQuery->orWhere('reference_number', $identifier);
                    }

                    if (\Schema::hasColumn('users', 'sis_reference_number')) {
                        $exactQuery->orWhere('sis_reference_number', $identifier);
                    }

                    $exactQuery->orWhere('barcode', $identifier)
                        ->orWhere('student_id', $identifier);
                })->orWhere(function ($normalizedQuery) use ($normalizedIdentifier) {
                    if (\Schema::hasColumn('users', 'employee_number')) {
                        $normalizedQuery->orWhereRaw('UPPER(TRIM(employee_number)) = ?', [$normalizedIdentifier]);
                    }

                    if (\Schema::hasColumn('users', 'student_number')) {
                        $normalizedQuery->orWhereRaw('UPPER(TRIM(student_number)) = ?', [$normalizedIdentifier]);
                    }

                    if (\Schema::hasColumn('users', 'sis_reference_number')) {
                        $normalizedQuery->orWhereRaw('UPPER(TRIM(sis_reference_number)) = ?', [$normalizedIdentifier]);
                    }
                });
            })
            ->first();

        if ($user) {
            return $user;
        }

        $profile = $this->findHealthProfileByReference($identifier);
        if ($profile?->user) {
            $profile->user->setRelation('healthProfile', $profile);
            return $profile->user->loadMissing('dependentProfile');
        }

        return $this->findUserByDependentIdNumber($identifier)
            ?: $this->findUserByEmployeeHealthProfileIdNumber($identifier);
    }

    private function findUserByLocalSisReference(string $referenceNumber): ?User
    {
        $referenceNumber = trim($referenceNumber);
        if ($referenceNumber === '') {
            return null;
        }

        // SIS references are sometimes saved without the display hyphens.
        $normalizedReference = strtoupper((string) preg_replace('/[^A-Z0-9]/i', '', $referenceNumber));

        if (\Schema::hasColumn('users', 'sis_reference_number')) {
            $user = User::with(['healthProfile', 'dependentProfile', 'employeeHealthProfile'])
                ->visibleForAdminHubRecords()
                ->whereRaw("REPLACE(REPLACE(UPPER(TRIM(sis_reference_number)), '-', ''), ' ', '') = ?", [$normalizedReference])
                ->first();

            if ($user) {
                return $user;
            }
        }

        if (\Schema::hasTable('health_profiles')
            && \Schema::hasColumn('health_profiles', 'sis_reference_number')) {
            $profile = HealthProfile::query()
                ->with('user')
                ->whereRaw("REPLACE(REPLACE(UPPER(TRIM(sis_reference_number)), '-', ''), ' ', '') = ?", [$normalizedReference])
                ->latest()
                ->first();

            if ($profile?->user) {
                $profile->user->setRelation('healthProfile', $profile);

                return $profile->user->loadMissing('dependentProfile');
            }
        }

        return null;
    }

    private function findUserByEmployeeIdNumber(string $identifier): ?User
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        $normalizedIdentifier = strtoupper($identifier);

        $user = User::with(['healthProfile', 'dependentProfile', 'employeeHealthProfile'])
            ->visibleForAdminHubRecords()
            ->where(function ($query) use ($identifier, $normalizedIdentifier) {
                $query->where(function ($exactQuery) use ($identifier) {
                    if (\Schema::hasColumn('users', 'employee_number')) {
                        $exactQuery->orWhere('employee_number', $identifier);
                    }

                    if (\Schema::hasColumn('users', 'student_number')) {
                        $exactQuery->orWhere('student_number', $identifier);
                    }
                })->orWhere(function ($normalizedQuery) use ($normalizedIdentifier) {
                    if (\Schema::hasColumn('users', 'employee_number')) {
                        $normalizedQuery->orWhereRaw('UPPER(TRIM(employee_number)) = ?', [$normalizedIdentifier]);
                    }

                    if (\Schema::hasColumn('users', 'student_number')) {
                        $normalizedQuery->orWhereRaw('UPPER(TRIM(student_number)) = ?', [$normalizedIdentifier]);
                    }
                });
            })
            ->first();

        if ($user) {
            return $user;
        }

        $profile = $this->findHealthProfileByReference($identifier);
        if ($profile?->user) {
            $profile->user->setRelation('healthProfile', $profile);
            return $profile->user->loadMissing('dependentProfile');
        }

        return $this->findUserByDependentIdNumber($identifier)
            ?: $this->findUserByEmployeeHealthProfileIdNumber($identifier);
    }

    private function findUserByClinicIdNumber(string $identifier): ?User
    {
        return $this->findUserByEmployeeIdNumber($identifier);
    }

    private function findUserByDependentIdNumber(string $identifier): ?User
    {
        $identifier = trim($identifier);
        if ($identifier === '' || !\Schema::hasTable('dependents_profiles')) {
            return null;
        }

        $normalizedIdentifier = mb_strtoupper($identifier);
        $profile = DependentsProfile::query()
            ->with('user.healthProfile')
            ->latest()
            ->get()
            ->first(function (DependentsProfile $candidate) use ($normalizedIdentifier) {
                foreach (['id_number', 'idp_user_id', 'email'] as $column) {
                    if (mb_strtoupper(trim((string) $candidate->{$column})) === $normalizedIdentifier) {
                        return true;
                    }
                }

                return false;
            });

        return $profile?->user?->loadMissing('healthProfile', 'dependentProfile');
    }

    private function findUserByEmployeeHealthProfileIdNumber(string $identifier): ?User
    {
        $identifier = mb_strtoupper(trim($identifier));
        if ($identifier === '' || !\Schema::hasTable('health_profile_emp')) {
            return null;
        }

        $profile = EmployeeHealthProfile::query()
            ->with('user')
            ->where('health_form_category', 'Dependent')
            ->latest('id')
            ->get()
            ->first(fn (EmployeeHealthProfile $candidate) => mb_strtoupper(trim((string) $candidate->id_number)) === $identifier);

        return $profile?->user?->loadMissing('healthProfile', 'dependentProfile', 'employeeHealthProfile');
    }

    private function isDependentHealthProfileUser(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        $markers = strtolower(trim(implode(' ', array_filter([
            (string) ($user->user_type ?? ''),
            (string) ($user->user_role ?? ''),
            (string) ($user->idp_role ?? ''),
        ]))));

        if ($markers !== '' && (str_contains($markers, 'dependent') || str_contains($markers, 'guest'))) {
            return true;
        }

        if ($user->relationLoaded('dependentProfile') && $user->dependentProfile) {
            return true;
        }

        return \Schema::hasTable('dependents_profiles')
            && DependentsProfile::query()->where('user_id', $user->id)->exists();
    }

    private function isGuestHealthProfileUser(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        $markers = strtolower(trim(implode(' ', array_filter([
            (string) ($user->user_type ?? ''),
            (string) ($user->user_role ?? ''),
            (string) ($user->idp_role ?? ''),
        ]))));

        return str_contains($markers, 'guest') && !str_contains($markers, 'dependent');
    }

    private function isStudentOjtHealthProfileUser(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        $user->loadMissing('healthProfile');
        $markers = strtolower(trim(implode(' ', array_filter([
            (string) ($user->user_type ?? ''),
            (string) ($user->user_role ?? ''),
            (string) ($user->idp_role ?? ''),
        ]))));

        foreach (['faculty', 'admin', 'staff', 'employee', 'designee', 'non-teaching', 'non teaching', 'applicant', 'guest', 'dependent'] as $excluded) {
            if ($markers !== '' && str_contains($markers, $excluded)) {
                return false;
            }
        }

        $profileMarkers = strtolower(trim(implode(' ', array_filter([
            (string) ($user->healthProfile?->health_form_category ?? ''),
            (string) ($user->healthProfile?->student_number ?? ''),
        ]))));

        if ($profileMarkers !== '' && (str_contains($profileMarkers, 'student') || str_contains($profileMarkers, 'ojt'))) {
            return true;
        }

        return str_contains($markers, 'student')
            || str_contains($markers, 'ojt')
            || trim((string) ($user->student_number ?? '')) !== ''
            || trim((string) ($user->healthProfile?->student_number ?? '')) !== '';
    }

    private function findAdminHubByEmployeeLookup(string $identifier): ?AdminHub
    {
        $identifier = trim($identifier);
        if ($identifier === '' || !\Schema::hasTable('admin_hub')) {
            return null;
        }

        $normalizedIdentifier = strtoupper($identifier);

        return AdminHub::query()
            ->when(AdminHub::hasColumn('user_id'), fn ($query) => $query->with('user'))
            ->when(AdminHub::hasColumn('status'), function ($query) {
                $query->where(function ($statusQuery) {
                    $statusQuery->whereNull('status')
                        ->orWhere('status', 'active');
                });
            })
            ->where(function ($query) use ($identifier, $normalizedIdentifier) {
                foreach (['employee_number', 'admin_uuid', 'email'] as $column) {
                    if (AdminHub::hasColumn($column)) {
                        $query->orWhere($column, $identifier)
                            ->orWhereRaw('UPPER(TRIM(' . $column . ')) = ?', [$normalizedIdentifier]);
                    }
                }
            })
            ->first();
    }

    private function resolveLocalUserFromAdminHub(AdminHub $adminHub): ?User
    {
        if (AdminHub::hasColumn('user_id') && !empty($adminHub->user_id)) {
            $linkedUser = User::find($adminHub->user_id);
            if ($linkedUser) {
                return $linkedUser;
            }
        }

        $adminUuid = trim((string) ($adminHub->admin_uuid ?? ''));
        if ($adminUuid !== '') {
            $linkedUser = User::query()->where('student_id', $adminUuid)->first();
            if ($linkedUser) {
                return $linkedUser;
            }
        }

        $email = trim((string) ($adminHub->email ?? ''));
        if ($email !== '') {
            $linkedUser = User::query()->where('email', $email)->first();
            if ($linkedUser) {
                return $linkedUser;
            }
        }

        $employeeNumber = trim((string) ($adminHub->employee_number ?? ''));
        if ($employeeNumber !== '' && \Schema::hasColumn('users', 'employee_number')) {
            $linkedUser = User::query()->where('employee_number', $employeeNumber)->first();
            if ($linkedUser) {
                return $linkedUser;
            }
        }

        $nameParts = [
            trim((string) ($adminHub->first_name ?? '')),
            trim((string) ($adminHub->middle_name ?? '')),
            trim((string) ($adminHub->last_name ?? '')),
            trim((string) ($adminHub->suffix_name ?? '')),
        ];
        $displayName = trim(implode(' ', array_filter($nameParts)))
            ?: trim((string) ($adminHub->name ?? ''));

        $user = new User();
        $user->first_name = trim((string) ($adminHub->first_name ?? '')) ?: 'Faculty';
        $user->middle_name = trim((string) ($adminHub->middle_name ?? '')) ?: null;
        $user->last_name = trim((string) ($adminHub->last_name ?? '')) ?: 'User';
        if (\Schema::hasColumn('users', 'suffix_name')) {
            $user->suffix_name = trim((string) ($adminHub->suffix_name ?? '')) ?: null;
        }
        $user->name = $displayName;
        $user->email = $email !== '' ? $email : Str::slug($employeeNumber ?: $adminUuid ?: Str::random(8), '.') . '@admin-hub.local';
        $user->student_id = $this->resolveUniqueStudentId($adminUuid ?: ($employeeNumber !== '' ? 'admin-hub-' . $employeeNumber : 'admin-hub-' . Str::lower(Str::random(10))));
        if (\Schema::hasColumn('users', 'employee_number')) {
            $user->employee_number = $employeeNumber !== '' ? $employeeNumber : null;
        }
        if (\Schema::hasColumn('users', 'user_role')) {
            $user->user_role = User::ROLE_ADMIN;
        }
        if (\Schema::hasColumn('users', 'idp_role')) {
            $user->idp_role = 'faculty';
        }
        if (\Schema::hasColumn('users', 'user_type')) {
            $user->user_type = 'faculty';
        }
        if (\Schema::hasColumn('users', 'status')) {
            $user->status = trim((string) ($adminHub->status ?? 'active')) ?: 'active';
        }
        $user->password = Hash::make(Str::random(32));
        $user->save();

        if (AdminHub::hasColumn('user_id') && empty($adminHub->user_id)) {
            $adminHub->user_id = $user->id;
            $adminHub->save();
        }

        return $user;
    }

    private function ensureWalkinHealthProfile(User $user): HealthProfile
    {
        $user->loadMissing('healthProfile', 'dependentProfile');
        if ($user->healthProfile) {
            return $user->healthProfile;
        }

        $dependentProfile = $user->dependentProfile;
        $identifier = trim((string) (
            $user->student_number
            ?: $user->employee_number
            ?: $dependentProfile?->id_number
            ?: $user->student_id
            ?: $user->id
        ));

        $profile = HealthProfile::create([
            'user_id' => $user->id,
            'student_id' => (string) ($user->student_id ?: $identifier),
            'student_number' => (string) ($user->student_number ?: $dependentProfile?->id_number ?: ''),
            'reference_number' => (string) ($user->reference_number ?: $identifier),
            'health_form_category' => $this->isGuestHealthProfileUser($user)
                ? 'Guest'
                : ($this->isDependentHealthProfileUser($user) ? 'Dependent' : null),
            'home_address' => (string) ($dependentProfile?->home_address ?? ''),
            'street' => (string) ($dependentProfile?->street ?? ''),
            'barangay' => (string) ($dependentProfile?->barangay ?? ''),
            'municipality' => (string) ($dependentProfile?->municipality ?? ''),
            'province' => (string) ($dependentProfile?->province ?? ''),
            'birthday' => $dependentProfile?->birthday,
            'age' => $dependentProfile?->age,
            'sex' => (string) ($dependentProfile?->sex ?? $user->gender ?? ''),
            'civil_status' => (string) ($dependentProfile?->civil_status ?? ''),
            'landline' => (string) ($dependentProfile?->landline ?? ''),
            'cellphone' => (string) ($dependentProfile?->contact_no ?? $user->contact_no ?? ''),
            'clearance_status' => $this->isGuestHealthProfileUser($user) ? 'Not Applicable' : 'Pending',
        ]);

        $user->setRelation('healthProfile', $profile);

        return $profile;
    }

    private function findHealthProfileByReference(string $referenceNumber): ?HealthProfile
    {
        $referenceNumber = trim($referenceNumber);
        if ($referenceNumber === '' || !\Schema::hasTable('health_profiles')) {
            return null;
        }

        return HealthProfile::query()
            ->with('user')
            ->where(function ($query) use ($referenceNumber) {
                $query->where('reference_number', $referenceNumber)
                    ->orWhere('student_number', $referenceNumber)
                    ->orWhere('student_id', $referenceNumber);

                if (\Schema::hasColumn('health_profiles', 'sis_reference_number')) {
                    $query->orWhere('sis_reference_number', $referenceNumber);
                }
            })
            ->latest()
            ->first();
    }

    private function findEmployeeHealthProfileByReference(string $referenceNumber): ?EmployeeHealthProfile
    {
        $referenceNumber = trim($referenceNumber);
        if ($referenceNumber === '' || !\Schema::hasTable('health_profile_emp')) {
            return null;
        }

        $profile = EmployeeHealthProfile::query()
            ->with('user')
            ->where(function ($query) use ($referenceNumber) {
                $query->where('employee_number', $referenceNumber);

                if (ctype_digit($referenceNumber)) {
                    $query->orWhere('id', (int) $referenceNumber);
                }

                $query->orWhereHas('user', function ($userQuery) use ($referenceNumber) {
                    if (\Schema::hasColumn('users', 'employee_number')) {
                        $userQuery->orWhere('employee_number', $referenceNumber);
                    }
                    if (\Schema::hasColumn('users', 'student_number')) {
                        $userQuery->orWhere('student_number', $referenceNumber);
                    }
                    if (\Schema::hasColumn('users', 'reference_number')) {
                        $userQuery->orWhere('reference_number', $referenceNumber);
                    }

                    $userQuery->orWhere('student_id', $referenceNumber)
                        ->orWhere('barcode', $referenceNumber);
                });
            })
            ->latest()
            ->first();

        if ($profile) {
            return $profile;
        }

        return $this->findUserByEmployeeHealthProfileIdNumber($referenceNumber)?->employeeHealthProfile;
    }

    private function formatEmployeeExamValue(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $normalized = strtolower($value);
        $mapped = [
            'not_in_distress' => 'Not in Distress',
            'in_distress' => 'In Distress',
            'without_glasses' => 'w/o Glasses',
            'with_glasses' => 'w/ Glasses',
            'anicteric_sclera' => 'Anicteric Sclera',
            'pink_palpebral_conjunctiva' => 'Pink Palpebral Conjunctiva',
            'no_gross_deformity' => 'No Gross Deformity',
            'no_discharge' => 'No Discharge',
            'no_tpc' => 'No TPC',
            'no_mass' => 'No Mass',
            'no_lymphadenopathy' => 'No lymphadenopathy',
            'with_findings' => 'With Findings',
            'no_deformities' => 'No Deformities',
            'with_deformity' => 'With Deformity',
            'na' => 'N/A',
        ];

        if (isset($mapped[$normalized])) {
            return $mapped[$normalized];
        }

        return (string) Str::of($value)
            ->replace('_', ' ')
            ->lower()
            ->title()
            ->replace('Na', 'N/A')
            ->replace('Tpc', 'TPC')
            ->replace('W/O', 'w/o')
            ->replace('W/ ', 'w/ ');
    }

    private function formatEmployeeExamArray($value): ?array
    {
        $items = is_array($value) ? $value : [$value];
        $items = collect($items)
            ->map(fn ($item) => $this->formatEmployeeExamValue($item))
            ->filter()
            ->values()
            ->all();

        return $items === [] ? null : $items;
    }

    private function dependentAssessmentPayload(?EmployeeHealthProfile $profile): array
    {
        if (!$profile) {
            return [];
        }

        return [
            'employee_exam_distress' => $profile->vital_signs_distress_status,
            'employee_exam_height' => $profile->height,
            'employee_exam_weight' => $profile->weight,
            'employee_exam_bmi' => $profile->bmi,
            'employee_exam_bp' => $profile->bp,
            'employee_exam_hr' => $profile->hr,
            'employee_exam_rr' => $profile->rr,
            'employee_exam_temperature' => $profile->temperature,
            'employee_exam_head' => $profile->head_findings ?: [],
            'employee_exam_eyes' => $profile->eyes_findings ?: [],
            'employee_exam_ears' => $profile->ears_findings ?: [],
            'employee_exam_throat' => $profile->throat_findings ?: [],
            'employee_exam_chest_lungs' => collect($profile->chest_lungs_findings ?: [])->first(),
            'employee_exam_chest_xray' => $profile->chest_xray_result,
            'employee_exam_breast' => $profile->breast_findings ? [$profile->breast_findings] : [],
            'employee_exam_heart_murmur' => $profile->heart_murmur,
            'employee_exam_heart_rhythm' => $profile->heart_rhythm,
            'employee_exam_abdomen' => $profile->abdomen_findings ? [$profile->abdomen_findings] : [],
            'employee_exam_last_menstruation' => $profile->genito_urinary_date_lmp,
            'employee_exam_extremities' => $profile->extremities_findings ? [$profile->extremities_findings] : [],
            'employee_exam_vertebral_column' => $profile->vertebral_column_findings,
            'employee_exam_skin' => $profile->skin_findings ?: [],
            'employee_exam_scars' => $profile->scars_findings,
            'employee_exam_working_impression' => $profile->working_impression,
            'employee_exam_fit' => $profile->fit_status,
            'employee_exam_for_work_up' => $profile->for_work_up,
            'employee_exam_referred_to' => $profile->referred_to ?: [],
            'employee_exam_referred_to_others' => $profile->referred_to_others,
            'employee_exam_follow_up_on' => $profile->follow_up_on,
        ];
    }

    private function ensureLocalUserFromHealthProfile(HealthProfile $profile, string $referenceNumber): ?User
    {
        $profile->loadMissing('user');
        $user = $profile->user;

        if (!$user && trim((string) $profile->user_id) !== '') {
            $user = User::find($profile->user_id);
        }

        if (!$user) {
            return null;
        }

        $needsSave = false;
        if (\Schema::hasColumn('users', 'reference_number') && trim((string) ($user->reference_number ?? '')) === '') {
            $user->reference_number = $referenceNumber;
            $needsSave = true;
        }
        if (\Schema::hasColumn('users', 'student_number') && trim((string) ($user->student_number ?? '')) === '') {
            $profileStudentNumber = trim((string) $profile->student_number);
            $studentNumberLooksLikeReference = $profileStudentNumber === ''
                || Str::startsWith(Str::upper($profileStudentNumber), ['CLN', 'TEST-', 'TESTLOCAL', 'LOC-'])
                || (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $profileStudentNumber)
                || (bool) preg_match('/^\d{4}-\d{4}-\d{4}/', $profileStudentNumber)
                || (bool) preg_match('/^\d{4}-[A-Z]+-\d+/', Str::upper($profileStudentNumber));

            if (!$studentNumberLooksLikeReference) {
                $user->student_number = $profileStudentNumber;
                $needsSave = true;
            }
        }
        if (trim((string) ($user->student_id ?? '')) === '' && trim((string) ($profile->student_id ?? '')) !== '') {
            $user->student_id = (string) $profile->student_id;
            $needsSave = true;
        }

        if ($needsSave) {
            $user->save();
        }

        if (trim((string) ($profile->reference_number ?? '')) === '') {
            $profile->reference_number = $referenceNumber;
            $profile->save();
        }

        return $user->fresh('healthProfile');
    }

    private function looksLikeUuid(?string $value): bool
    {
        return (bool) preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            trim((string) $value)
        );
    }

    private function findUniqueUserByName(string $name): ?User
    {
        $name = $this->normalizeLookupName($name);
        if ($name === '') {
            return null;
        }

        $parts = array_values(array_filter(explode(' ', $name)));
        $query = User::with('healthProfile')->visibleForAdminHubRecords();

        foreach (array_slice($parts, 0, 3) as $part) {
            $query->where(function ($inner) use ($part) {
                $inner->orWhere('name', 'like', '%' . $part . '%')
                    ->orWhere('first_name', 'like', '%' . $part . '%')
                    ->orWhere('last_name', 'like', '%' . $part . '%');
            });
        }

        $matches = $query->limit(12)->get()->filter(function (User $student) use ($name) {
            return $this->namesRoughlyMatch($name, $student);
        })->values();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function resolveUniqueStudentId(string $seed): string
    {
        $candidate = trim($seed) !== '' ? trim($seed) : ('idp-' . Str::lower(Str::random(12)));
        $base = $candidate;
        $counter = 1;

        while (User::where('student_id', $candidate)->exists()) {
            $candidate = $base . '-' . $counter;
            $counter++;
        }

        return $candidate;
    }

    private function resolveLocalUserFromApplicant(array $applicant, bool $persist = true, ?string $referenceNumber = null): ?User
    {
        \Log::debug('PUPTAS applicant data received', [
            'applicant_fields' => array_keys($applicant),
            'reference_number' => SensitiveLogRedactor::identifier($referenceNumber),
        ]);

        $studentNumber = trim((string) (
            data_get($applicant, 'user.student_number')
            ?: data_get($applicant, 'student_number')
        ));
        $resolvedReferenceNumber = trim((string) (
            data_get($applicant, 'user.reference_number')
            ?: data_get($applicant, 'reference_number')
            ?: data_get($applicant, 'application.reference_number')
            ?: $referenceNumber
        ));
        $idpUserId = trim((string) (
            data_get($applicant, 'user.id')
            ?: data_get($applicant, 'idp_user_id')
        ));
        $email = trim((string) (
            data_get($applicant, 'user.email')
            ?: data_get($applicant, 'email')
        ));

        \Log::debug('Extracted fields', [
            'student_number' => SensitiveLogRedactor::identifier($studentNumber),
            'reference_number' => SensitiveLogRedactor::identifier($resolvedReferenceNumber),
            'idp_user_id' => SensitiveLogRedactor::identifier($idpUserId),
            'email' => SensitiveLogRedactor::email($email),
        ]);

        $user = User::query()
            ->when($idpUserId !== '', fn ($query) => $query->orWhere('student_id', $idpUserId))
            ->when($studentNumber !== '' && \Schema::hasColumn('users', 'student_number'), fn ($query) => $query->orWhere('student_number', $studentNumber))
            ->when($resolvedReferenceNumber !== '' && \Schema::hasColumn('users', 'reference_number'), fn ($query) => $query->orWhere('reference_number', $resolvedReferenceNumber))
            ->when($email !== '', fn ($query) => $query->orWhere('email', $email))
            ->first();

        if ($user && !$user->isVisibleForAdminHubRecords()) {
            return null;
        }

        // Try multiple field name variations for first and last name
        $firstName = trim((string) data_get($applicant, 'user.firstname'));
        if ($firstName === '') {
            $firstName = trim((string) data_get($applicant, 'user.first_name'));
        }
        if ($firstName === '') {
            $firstName = trim((string) data_get($applicant, 'first_name'));
        }
        if ($firstName === '') {
            $firstName = trim((string) data_get($applicant, 'firstname'));
        }
        if ($firstName === '') {
            $firstName = trim((string) data_get($applicant, 'given_name'));
        }

        $lastName = trim((string) data_get($applicant, 'user.lastname'));
        if ($lastName === '') {
            $lastName = trim((string) data_get($applicant, 'user.last_name'));
        }
        if ($lastName === '') {
            $lastName = trim((string) data_get($applicant, 'last_name'));
        }
        if ($lastName === '') {
            $lastName = trim((string) data_get($applicant, 'lastname'));
        }
        if ($lastName === '') {
            $lastName = trim((string) data_get($applicant, 'family_name'));
        }
        if ($lastName === '') {
            $lastName = trim((string) data_get($applicant, 'surname'));
        }

        $middleName = trim((string) (
            data_get($applicant, 'user.middlename')
            ?: data_get($applicant, 'user.middle_name')
            ?: data_get($applicant, 'middle_name')
            ?: data_get($applicant, 'middlename')
        ));

        // Prefer the complete structured name. Some PUPTAS responses expose a
        // shortened full_name while still providing all individual name fields.
        $structuredFullName = trim(implode(' ', array_filter([
            $firstName,
            $middleName,
            $lastName,
        ])));
        $fullName = $structuredFullName !== ''
            ? $structuredFullName
            : trim((string) (data_get($applicant, 'full_name') ?: data_get($applicant, 'name')));

        \Log::debug('Name extraction results', [
            'first_name' => SensitiveLogRedactor::name($firstName),
            'middle_name' => SensitiveLogRedactor::name($middleName),
            'last_name' => SensitiveLogRedactor::name($lastName),
            'full_name' => SensitiveLogRedactor::name($fullName),
            'applicant_fields' => array_keys($applicant),
        ]);

        $fallbackFirstName = $firstName !== '' ? $firstName : 'Applicant';
        $fallbackLastName = $lastName !== '' ? $lastName : 'User';
        $fallbackFullName = $fullName !== '' ? $fullName : trim($fallbackFirstName . ' ' . $fallbackLastName);

        if (!$user) {
            $user = new User();
            $user->student_id = $this->resolveUniqueStudentId($idpUserId !== '' ? $idpUserId : $studentNumber);
            $user->password = Hash::make(Str::random(40));
            $user->user_role = User::ROLE_STUDENT;
            $user->status = \Schema::hasColumn('users', 'status') ? 'active' : null;
        }

        if ($studentNumber !== '' && \Schema::hasColumn('users', 'student_number')) {
            $user->student_number = $studentNumber;
        }

        if ($resolvedReferenceNumber !== '' && \Schema::hasColumn('users', 'reference_number')) {
            $user->reference_number = $resolvedReferenceNumber;
        }

        if ($idpUserId !== '' && trim((string) $user->student_id) === '') {
            $user->student_id = $this->resolveUniqueStudentId($idpUserId, $user->exists ? (int) $user->id : null);
        }

        \Log::debug('User fields set', [
            'student_id' => SensitiveLogRedactor::identifier((string) $user->student_id),
            'student_number' => SensitiveLogRedactor::identifier((string) $user->student_number),
            'reference_number' => SensitiveLogRedactor::identifier((string) $user->reference_number),
        ]);

        if ($firstName !== '') {
            $user->first_name = $firstName;
        } elseif (trim((string) $user->first_name) === '') {
            $user->first_name = $fallbackFirstName;
        }

        if (\Schema::hasColumn('users', 'middle_name') && ($firstName !== '' || $lastName !== '' || $fullName !== '')) {
            $user->middle_name = $middleName !== '' ? $middleName : null;
        }

        if ($lastName !== '') {
            $user->last_name = $lastName;
        } elseif (trim((string) $user->last_name) === '') {
            $user->last_name = $fallbackLastName;
        }

        if ($fullName !== '') {
            $user->name = $fullName;
        } elseif (trim((string) $user->name) === '') {
            $user->name = $fallbackFullName;
        }

        if ($email !== '') {
            $user->email = $email;
        } elseif (!$user->exists || trim((string) $user->email) === '') {
            $seed = $studentNumber !== '' ? $studentNumber : ($idpUserId !== '' ? $idpUserId : Str::lower(Str::random(8)));
            $user->email = Str::slug($seed, '.') . '@idp.local';
        }

        if ($persist) {
            $user->save();

            // Link any pending medical assessments for this applicant
            $this->linkPendingMedicalAssessments($user, $email);
        }

        return $user;
    }

    private function puptasApplicantFullName(array $applicant): string
    {
        $firstName = trim((string) (
            data_get($applicant, 'user.firstname')
            ?: data_get($applicant, 'user.first_name')
            ?: data_get($applicant, 'firstname')
            ?: data_get($applicant, 'first_name')
            ?: data_get($applicant, 'given_name')
        ));
        $middleName = trim((string) (
            data_get($applicant, 'user.middlename')
            ?: data_get($applicant, 'user.middle_name')
            ?: data_get($applicant, 'middlename')
            ?: data_get($applicant, 'middle_name')
        ));
        $lastName = trim((string) (
            data_get($applicant, 'user.lastname')
            ?: data_get($applicant, 'user.last_name')
            ?: data_get($applicant, 'lastname')
            ?: data_get($applicant, 'last_name')
            ?: data_get($applicant, 'family_name')
            ?: data_get($applicant, 'surname')
        ));
        $structuredName = trim(implode(' ', array_filter([$firstName, $middleName, $lastName])));

        return $structuredName !== ''
            ? $structuredName
            : trim((string) (
                data_get($applicant, 'user.full_name')
                ?: data_get($applicant, 'full_name')
                ?: data_get($applicant, 'name')
            ));
    }

    private function resolveAssistedEmail(string $referenceId): string
    {
        $base = Str::slug($referenceId, '.');
        $base = $base !== '' ? $base : ('assisted.' . Str::lower(Str::random(8)));

        $email = $base . '@assisted.local';
        $counter = 1;

        while (User::where('email', $email)->exists()) {
            $email = $base . '.' . $counter . '@assisted.local';
            $counter++;
        }

        return $email;
    }

    private function inAssistantWorkspace(Request $request): bool
    {
        return $request->is('assistant/*');
    }

    private function walkinRouteName(Request $request, string $suffix): string
    {
        if ($this->inAssistantWorkspace($request)) {
            return 'assistant.walkin.' . $suffix;
        }

        return 'walkin.' . $suffix;
    }

    private function adminBasePrefix(Request $request): string
    {
        return $this->inAssistantWorkspace($request) ? '/assistant' : '/admin';
    }

    private function healthProfileDocuments(Request $request, ?HealthProfile $profile): array
    {
        if (!$profile) {
            return [];
        }

        $documents = collect([
            ['key' => 'medical_certificate', 'label' => 'Medical Certificate', 'path' => $profile->medical_certificate],
            ['key' => 'chest_xray_result', 'label' => 'Chest X-Ray Result', 'path' => $profile->chest_xray_result],
            ['key' => 'student_photo', 'label' => '2x2 Photo', 'path' => $profile->student_photo],
            ['key' => 'health_declaration', 'label' => 'Health Declaration', 'path' => $profile->health_declaration],
            ['key' => 'pwd_id_proof', 'label' => 'PWD ID Proof', 'path' => $profile->pwd_id_proof],
            ['key' => 'medical_assessment_upload', 'label' => 'Medical Assessment Copy', 'path' => $profile->medical_assessment_upload],
        ])->filter(fn (array $document) => filled($document['path']) || $document['key'] === 'health_declaration')
            ->map(function (array $document) use ($request, $profile) {
                $extension = strtolower(pathinfo((string) $document['path'], PATHINFO_EXTENSION));
                $isMissing = blank($document['path']);

                return [
                    'key' => $document['key'],
                    'label' => $document['label'],
                    'url' => $isMissing ? '' : route($this->walkinRouteName($request, 'document'), [
                        'healthProfile' => $profile->id,
                        'document' => $document['key'],
                    ]),
                    'missing' => $isMissing,
                    'type' => in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true) ? 'image' : 'file',
                ];
            })
            ->values()
            ->all();

        $documents[] = [
            'key' => 'health_form',
            'label' => 'Health Information Form',
            'url' => route($this->walkinRouteName($request, 'healthForm'), ['healthProfile' => $profile->id]),
            'type' => 'file',
        ];

        return $documents;
    }

    private function healthProfileDocumentVersions(Request $request, ?HealthProfile $profile): array
    {
        if (!$profile) {
            return [];
        }

        $submissions = HealthFormSubmission::query()
            ->where(function ($query) use ($profile) {
                $query->where('health_profile_id', $profile->id)
                    ->orWhere('user_id', $profile->user_id);
            })
            ->whereIn('status', array_values(array_unique([
                HealthFormSubmission::STATUS_REQUESTED,
                HealthFormSubmission::STATUS_SUBMITTED,
                HealthFormSubmission::STATUS_APPROVED,
                HealthFormSubmission::STATUS_NEEDS_CORRECTION,
                'Approved',
            ])))
            ->orderByRaw('submitted_at IS NULL ASC')
            ->latest('submitted_at')
            ->latest('requested_at')
            ->latest('id')
            ->get();

        if ($submissions->isEmpty()) {
            return [];
        }

        $versionNumbers = $submissions
            ->sortBy(function (HealthFormSubmission $submission) {
                return sprintf(
                    '%020d-%020d',
                    optional($submission->requested_at ?: $submission->submitted_at ?: $submission->created_at)->timestamp ?? 0,
                    $submission->id
                );
            })
            ->values()
            ->mapWithKeys(fn (HealthFormSubmission $submission, int $index) => [
                $submission->id => $index + 1,
            ]);

        $currentSubmission = $submissions->first(function (HealthFormSubmission $submission): bool {
            return in_array(strtolower((string) $submission->status), [
                HealthFormSubmission::STATUS_SUBMITTED,
                HealthFormSubmission::STATUS_APPROVED,
                HealthFormSubmission::STATUS_NEEDS_CORRECTION,
            ], true);
        });

        $documentDefinitions = [
            'student_photo' => ['label' => '2x2 Photo', 'type' => 'image'],
            'health_declaration' => ['label' => 'Health Declaration', 'type' => 'file'],
            'medical_certificate' => ['label' => 'Medical Certificate', 'type' => 'file'],
            'medical_assessment_upload' => ['label' => 'Medical Assessment Copy', 'type' => 'file'],
            'chest_xray_result' => ['label' => 'Chest X-Ray Result', 'type' => 'file'],
            'pwd_id_proof' => ['label' => 'PWD ID Proof', 'type' => 'file'],
        ];

        return $submissions
            ->map(function (HealthFormSubmission $submission) use ($request, $profile, $versionNumbers, $currentSubmission, $documentDefinitions): array {
                $isCurrent = $currentSubmission && (int) $currentSubmission->id === (int) $submission->id;
                $profileData = $submission->snapshotProfile();

                if ($profileData === [] && $isCurrent) {
                    $profileData = $profile->attributesToArray();
                }

                $documents = collect();

                if (filled($submission->pdf_path)) {
                    $documents->push([
                        'key' => 'health_form',
                        'label' => 'Health Information Form',
                        'url' => route('admin.health_form_submissions.pdf', $submission),
                        'type' => 'file',
                    ]);
                }

                foreach ($documentDefinitions as $documentKey => $definition) {
                    if (!filled($profileData[$documentKey] ?? null)) {
                        continue;
                    }

                    $documents->push([
                        'key' => $documentKey,
                        'label' => $definition['label'],
                        'url' => route('admin.health_form_submissions.document', [
                            'submission' => $submission,
                            'document' => $documentKey,
                        ]),
                        'type' => $definition['type'],
                    ]);
                }

                $status = strtolower((string) $submission->status);
                $statusLabel = ucwords(str_replace('_', ' ', $status));
                $timestamp = $submission->submitted_at ?: $submission->requested_at ?: $submission->created_at;

                return [
                    'version' => (int) ($versionNumbers->get($submission->id) ?? 1),
                    'label' => $submission->category ?: 'General Health Form',
                    'status' => $statusLabel,
                    'is_current' => $isCurrent,
                    'submitted_at' => $timestamp,
                    'documents' => $documents->values()->all(),
                ];
            })
            ->sortByDesc('version')
            ->values()
            ->all();
    }

    private function healthProfileConditionSummary(?HealthProfile $profile): array
    {
        if (!$profile) {
            return [
                'has_condition' => false,
                'items' => [],
            ];
        }

        $items = [];
        $addItem = function (string $label, $value) use (&$items): void {
            if (is_array($value)) {
                $value = collect($value)
                    ->map(fn ($item) => trim((string) $item))
                    ->filter()
                    ->implode(', ');
            }

            $value = trim((string) $value);
            if ($value === '' || $value === '[]') {
                return;
            }

            $items[] = [
                'label' => $label,
                'value' => $value,
            ];
        };

        if ($profile->has_disability === 'Yes') {
            $addItem('Disability', $profile->disability_type ?: 'Yes');
        }

        if ($profile->has_illness === 'Yes' || $profile->medical_history) {
            $addItem('Medical History', $profile->medical_history ?: 'Yes');
        }

        $addItem('Other Illness', $profile->other_illness);
        $addItem('Food Allergies', $profile->food_allergies);
        $addItem('Medicine Allergies', $profile->medicine_allergies);
        $addItem('Other Medicine Allergies', $profile->other_med_allergies);
        $addItem('Nurse Remarks', $profile->medical_condition_remarks);

        return [
            'has_condition' => $profile->hasMedicalCondition(),
            'items' => $items,
        ];
    }

    private function healthProfileAssessmentReview(?HealthProfile $profile): array
    {
        if (!$profile) {
            return [];
        }

        $pendingReason = trim((string) $profile->pending_reason);
        $medicalRemarks = trim((string) $profile->medical_condition_remarks);
        $referralDetails = is_array($profile->referral_details) ? $profile->referral_details : [];
        $assessmentRemarks = trim((string) $profile->assessment_remarks);
        $medAssessmentRemarks = trim((string) $profile->med_assessment_remarks);
        $clearanceStatus = trim((string) $profile->clearance_status);
        $hasSavedReview = trim((string) $profile->blood_pressure) !== ''
            || $profile->respiratory_rate !== null
            || $profile->temperature !== null
            || $pendingReason !== ''
            || $referralDetails !== []
            || in_array($clearanceStatus, ['Pending/Conditional', 'Fully Cleared', 'Issued'], true)
            || $profile->verified_at !== null;

        if (!$hasSavedReview) {
            return [];
        }

        $findingsStatus = trim((string) $profile->med_cert_findings);
        if (!in_array($findingsStatus, ['No Findings / Normal', 'With Findings'], true)) {
            $findingsStatus = $clearanceStatus === 'Pending/Conditional'
                ? 'With Findings'
                : 'No Findings / Normal';
        }

        [$pendingReasonLine, $pendingRemarks] = array_pad(
            preg_split('/\R/', $pendingReason, 2) ?: [],
            2,
            ''
        );
        [$medicalCondition, $medicalConditionRemarks] = array_pad(
            preg_split('/\R/', $medicalRemarks, 2) ?: [],
            2,
            ''
        );

        $hasMedicalCondition = $medicalRemarks !== ''
            || stripos($pendingReasonLine, 'Medical Condition:') !== false
            || stripos($pendingReasonLine, 'With Medical Condition') !== false;
        if ($medicalCondition === '' && preg_match('/Medical Condition:\s*([^;]+)/i', $pendingReasonLine, $matches)) {
            $medicalCondition = trim((string) $matches[1]);
        }

        $hasIncompleteRequirements = stripos($pendingReasonLine, 'Incomplete Requirements') !== false
            || stripos($pendingReasonLine, 'Document Resubmission') !== false;
        $needsPhysicianEvaluation = stripos($pendingReasonLine, 'For Physician Evaluation') !== false;
        $needsFurtherEvaluation = stripos($pendingReasonLine, 'For Further Evaluation') !== false;
        $needsHealthFormCorrection = stripos($pendingReasonLine, 'Health Form Correction') !== false
            || stripos($pendingReasonLine, 'Health Information Form') !== false
            || stripos($pendingReasonLine, 'Correct Address') !== false
            || stripos($pendingReasonLine, 'Correct Information') !== false;
        $otherPendingReason = '';
        if (preg_match('/(?:^|;\s*)Others:\s*(.+)$/i', $pendingReasonLine, $matches)) {
            $otherPendingReason = trim((string) $matches[1]);
        }

        if (
            $findingsStatus === 'With Findings'
            && !$hasMedicalCondition
            && !$hasIncompleteRequirements
            && !$needsPhysicianEvaluation
            && !$needsFurtherEvaluation
            && !$needsHealthFormCorrection
            && $otherPendingReason === ''
            && $pendingReasonLine !== ''
        ) {
            $otherPendingReason = $pendingReasonLine;
        }

        $clearanceDecision = $clearanceStatus === 'Pending/Conditional' ? 'pending' : 'approve';
        $pendingRemarks = trim((string) $pendingRemarks);
        $approvalRemarks = $medAssessmentRemarks !== '' ? $medAssessmentRemarks : $assessmentRemarks;
        $conditionRemarksForUi = $clearanceDecision === 'pending'
            ? ($pendingRemarks !== '' ? $pendingRemarks : $medicalConditionRemarks)
            : '';

        return [
            'findings_status' => $findingsStatus,
            'clearance_decision' => $clearanceDecision,
            'has_medical_condition' => $hasMedicalCondition,
            'medical_condition' => $medicalCondition,
            'referral_required' => (bool) ($referralDetails['required'] ?? false),
            'referral_to' => trim((string) ($referralDetails['referred_to'] ?? '')),
            'referral_notes' => trim((string) ($referralDetails['notes'] ?? '')),
            'incomplete_requirements' => $hasIncompleteRequirements,
            'resubmission_required_documents' => $profile->resubmission_required_documents ?: [],
            'needs_physician_evaluation' => $needsPhysicianEvaluation,
            'needs_further_evaluation' => $needsFurtherEvaluation,
            'needs_health_form_correction' => $needsHealthFormCorrection,
            'other_pending_reason' => $otherPendingReason,
            'condition_remarks' => $conditionRemarksForUi,
            'pending_remarks' => $conditionRemarksForUi,
            'med_assessment_remarks' => $medAssessmentRemarks,
            'normal_remarks' => $clearanceDecision !== 'pending' && $findingsStatus === 'No Findings / Normal'
                ? $approvalRemarks
                : '',
            'approval_remarks' => $approvalRemarks,
            'height' => trim((string) $profile->height),
            'weight' => trim((string) $profile->weight),
            'blood_pressure' => trim((string) $profile->blood_pressure),
            'pulse_rate' => $profile->pulse_rate,
            'respiratory_rate' => $profile->respiratory_rate,
            'temperature' => $profile->temperature,
            'covid_positive' => trim((string) $profile->covid_positive),
            'covid_positive_date' => optional($profile->covid_positive_date)->format('Y-m-d'),
            'clearance_status' => $clearanceStatus,
            'physical_assessment_status' => trim((string) $profile->physical_assessment_status),
            'encode_remarks' => trim((string) ($profile->encode_remarks ?? '')),
        ];
    }

    private function formatHealthProfileDateValue($value): string
    {
        if ($value instanceof \Carbon\CarbonInterface) {
            return $value->format('Y-m-d');
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return '';
        }

        try {
            return \Carbon\Carbon::parse($raw)->format('Y-m-d');
        } catch (\Throwable $exception) {
            return $raw;
        }
    }

    private function healthProfileInformationPayload(?HealthProfile $profile, ?User $user = null): array
    {
        if (!$profile) {
            return [];
        }

        $user = $user ?: $profile->user;
        $medicalHistory = $this->normalizeHealthProfileMedicalHistory(
            is_array($profile->medical_history) ? $profile->medical_history : [],
            (string) ($profile->other_illness ?? '')
        );
        $medicineAllergies = is_array($profile->medicine_allergies) ? $profile->medicine_allergies : [];
        $vaccineHistory = is_array($profile->vaccine_history) ? $profile->vaccine_history : [];

        return [
            'profile_id' => $profile->id,
            'full_name' => trim((string) ($user->name ?? '')),
            'personal_information' => [
                'birthday' => $this->formatHealthProfileDateValue($profile->birthday),
                'age' => (string) ($profile->age ?? ''),
                'sex' => (string) ($profile->sex ?? ''),
                'civil_status' => (string) ($profile->civil_status ?? ''),
                'blood_type' => (string) ($profile->blood_type ?? ''),
                'course_college' => (string) ($profile->course_college ?? ''),
                'course_code' => (string) ($profile->course_code ?? ''),
                'school_year' => (string) ($profile->school_year ?? ''),
                'year_level' => (string) ($user?->year ?: $profile->year_level ?: ''),
                'section' => (string) ($user?->section ?: $profile->section ?: ''),
            ],
            'contact_information' => [
                'contact_no' => (string) ($user->contact_no ?? ''),
                'cellphone' => (string) ($profile->cellphone ?? ''),
                'landline' => (string) ($profile->landline ?? ''),
                'guardian_name' => (string) ($profile->guardian_name ?? ''),
            ],
            'address_information' => [
                'home_address' => (string) ($profile->home_address ?? ''),
                'zipcode' => (string) ($profile->zipcode ?? ''),
            ],
            'medical_history' => [
                'has_illness' => (string) ($profile->has_illness ?? ''),
                'medical_history' => implode(', ', $medicalHistory['conditions']),
                'other_illness' => $medicalHistory['other_illness'],
                'has_disability' => (string) ($profile->has_disability ?? ''),
                'disability_type' => (string) ($profile->disability_type ?? ''),
                'food_allergies' => (string) ($profile->food_allergies ?? ''),
                'no_allergies' => (bool) $profile->no_allergies,
                'medicine_allergies' => implode(', ', array_filter(array_map('strval', $medicineAllergies))),
                'other_med_allergies' => (string) ($profile->other_med_allergies ?? ''),
            ],
            'personal_social_history' => [
                'is_smoker' => (string) ($profile->is_smoker ?? ''),
                'is_drinker' => (string) ($profile->is_drinker ?? ''),
                'covid_vaccinated' => (string) ($profile->covid_vaccinated ?? ''),
                'vaccine_history' => $vaccineHistory,
            ],
            'clinic_requirements' => [
                'med_cert_findings' => (string) ($profile->med_cert_findings ?? ''),
                'med_cert_findings_details' => (string) ($profile->med_cert_findings_details ?? ''),
                'doctor_name' => (string) ($profile->doctor_name ?? ''),
                'med_cert_date' => $this->formatHealthProfileDateValue($profile->med_cert_date),
                'xray_findings' => (string) ($profile->xray_findings ?? ''),
                'xray_findings_details' => (string) ($profile->xray_findings_details ?? ''),
                'xray_date' => $this->formatHealthProfileDateValue($profile->xray_date),
            ],
        ];
    }

    private function employeeHealthProfileInformationPayload(?EmployeeHealthProfile $profile, ?User $user = null): array
    {
        if (!$profile) {
            return [];
        }

        $profile->loadMissing('user');
        $user = $user ?: $profile->user;
        $yesNo = static fn ($value): string => $value === null ? '' : ((bool) $value ? 'Yes' : 'No');

        return [
            'profile_id' => $profile->id,
            'record_type' => 'employee',
            'full_name' => trim((string) ($profile->name ?: $user?->name ?: '')),
            'personal_information' => [
                'birthday' => $this->formatHealthProfileDateValue($profile->birthday),
                'sex' => (string) ($profile->sex ?? ''),
                'civil_status' => (string) ($profile->civil_status ?? ''),
                'contact_no' => (string) ($profile->contact_no ?? ''),
                'office' => (string) ($profile->office ?? ''),
            ],
            'address_information' => [
                'street' => (string) ($profile->street ?? ''),
                'barangay' => (string) ($profile->barangay ?? ''),
                'municipality' => (string) ($profile->municipality ?? ''),
                'province' => (string) ($profile->province ?? ''),
            ],
            'emergency_contact' => [
                'emergency_contact_person' => (string) ($profile->emergency_contact_person ?? ''),
                'emergency_contact_no' => (string) ($profile->emergency_contact_no ?? ''),
            ],
            'medical_history' => [
                'past_medical_history' => is_array($profile->past_medical_history) ? $profile->past_medical_history : [],
                'past_medical_history_others' => (string) ($profile->past_medical_history_others ?? ''),
                'family_history' => is_array($profile->family_history) ? $profile->family_history : [],
                'family_history_others' => (string) ($profile->family_history_others ?? ''),
                'has_disability' => $yesNo($profile->has_disability),
                'disability_type' => (string) ($profile->disability_type ?? ''),
            ],
            'hospitalization_surgery' => [
                'previous_hospitalization' => $yesNo($profile->previous_hospitalization),
                'previous_hospitalization_details' => (string) ($profile->previous_hospitalization_details ?? ''),
                'operation_surgery' => $yesNo($profile->operation_surgery),
                'operation_surgery_details' => (string) ($profile->operation_surgery_details ?? ''),
            ],
            'medications_lifestyle' => [
                'current_medications' => (string) ($profile->current_medications ?? ''),
                'allergies' => (string) ($profile->allergies ?? ''),
                'cigarette_smoking' => $yesNo($profile->cigarette_smoking),
                'alcohol_drinking' => $yesNo($profile->alcohol_drinking),
                'traveled_abroad' => $yesNo($profile->traveled_abroad),
            ],
        ];
    }

    private function normalizeHealthProfileMedicalHistory(array $conditions, ?string $otherIllness): array
    {
        $legacyOtherSelected = false;
        $normalizedConditions = [];

        foreach ($conditions as $condition) {
            $condition = trim((string) $condition);
            $normalized = strtolower($condition);

            if ($normalized === 'others') {
                $legacyOtherSelected = true;
                continue;
            }

            if (in_array($normalized, ['tuberculosis', 'primary complex'], true)) {
                $condition = 'Tuberculosis / Primary Complex';
            }

            if ($condition !== '') {
                $normalizedConditions[] = $condition;
            }
        }

        $otherIllness = trim((string) $otherIllness);
        if ($otherIllness === '' && $legacyOtherSelected) {
            $otherIllness = 'Others';
        }

        return [
            'conditions' => array_values(array_unique($normalizedConditions)),
            'other_illness' => $otherIllness,
        ];
    }

    private function formatMedicalAssessmentDate($value): string
    {
        if (blank($value)) {
            return '';
        }

        try {
            return \Carbon\Carbon::parse($value)->format('M d, Y');
        } catch (\Throwable $e) {
            return trim((string) $value);
        }
    }

    private function normalizeMedicalAssessmentXrayResult(?string $value): string
    {
        $value = trim((string) $value);

        return match ($value) {
            'With Findings' => 'With Findings',
            'Normal', 'No Findings / Normal' => 'Normal / Without Findings',
            default => $value !== '' ? $value : 'Normal / Without Findings',
        };
    }

    private function generateMedicalAssessmentCopy(HealthProfile $profile): string
    {
        $profile->refresh();

        $latestConsultation = \App\Models\Consultation::where('user_id', $profile->user_id)
            ->orderBy('consultation_date', 'desc')
            ->orderBy('time_out', 'desc')
            ->first();

        $formatMeasurement = function ($value, string $unit): string {
            $value = trim((string) $value);
            if ($value === '') {
                return '';
            }

            if (!preg_match('/\d+(?:\.\d+)?/', $value, $matches)) {
                return $value;
            }

            $number = (float) $matches[0];
            if ($unit === 'ft' && (stripos($value, 'cm') !== false || $number > 10)) {
                $number = round($number / 30.48, 2);
                return rtrim(rtrim((string) $number, '0'), '.') . ' ft';
            }
            if ($unit === 'lbs' && stripos($value, 'kg') !== false) {
                $number = round($number * 2.20462, 2);
                return rtrim(rtrim((string) $number, '0'), '.') . ' lbs';
            }

            return preg_match('/\b' . preg_quote($unit, '/') . '\b/i', $value)
                ? $value
                : $value . ' ' . $unit;
        };

        $conditionSummary = $this->healthProfileConditionSummary($profile);
        $medicalConditionLines = collect($conditionSummary['items'] ?? [])
            ->map(function (array $item): string {
                $label = ($item['label'] ?? '') === 'Nurse Remarks'
                    ? 'Final Review Condition'
                    : (string) ($item['label'] ?? 'Condition');
                $value = trim((string) ($item['value'] ?? ''));

                return $value !== '' ? trim($label) . ': ' . $value : '';
            })
            ->filter()
            ->values()
            ->all();

        $data = [
            'assessmentDate' => $this->formatMedicalAssessmentDate($profile->assessment_date ?: now()),
            'birthday' => $this->formatMedicalAssessmentDate($profile->birthday),
            'height' => $formatMeasurement($latestConsultation ? $latestConsultation->height : $profile->height, 'ft'),
            'weight' => $formatMeasurement($latestConsultation ? $latestConsultation->weight : $profile->weight, 'lbs'),
            'bloodPressure' => $latestConsultation ? trim((string) $latestConsultation->blood_pressure) : trim((string) $profile->blood_pressure),
            'pulseRate' => $latestConsultation ? trim((string) $latestConsultation->pulse_rate) : trim((string) $profile->pulse_rate),
            'respiratoryRate' => $latestConsultation ? trim((string) $latestConsultation->respiratory_rate) : trim((string) $profile->respiratory_rate),
            'temperature' => $latestConsultation ? trim((string) $latestConsultation->temperature) : trim((string) $profile->temperature),
            'covidPositive' => $latestConsultation ? trim((string) $latestConsultation->covid_status) : trim((string) $profile->covid_positive),
            'covidPositiveDate' => $latestConsultation && $latestConsultation->covid_status === 'Yes'
                ? $this->formatMedicalAssessmentDate($latestConsultation->covid_positive_date)
                : ($profile->covid_positive === 'Yes' ? $this->formatMedicalAssessmentDate($profile->covid_positive_date) : ''),
            'doctorName' => trim((string) ($profile->medical_certificate_issued_by ?: $profile->doctor_name)),
            'medicalCertificateDate' => $this->formatMedicalAssessmentDate($profile->medical_certificate_issued_at ?: $profile->med_cert_date),
            'xrayResult' => $this->normalizeMedicalAssessmentXrayResult($profile->chest_xray_result_text ?: $profile->xray_findings),
            'xrayDate' => $this->formatMedicalAssessmentDate($profile->chest_xray_date ?: $profile->xray_date),
            'hasMedicalCondition' => (bool) ($conditionSummary['has_condition'] ?? false) || $medicalConditionLines !== [],
            'medicalConditionLines' => $medicalConditionLines,
            'medAssessmentRemarks' => trim((string) ($profile->med_assessment_remarks ?: $profile->assessment_remarks)),
        ];

        $pdf = Pdf::loadView('admin.medical_assessment_copy', $data)->setPaper('letter');
        $path = 'health_profiles/medical_assessments/medical-assessment-' . $profile->id . '-' . now()->format('YmdHis') . '.pdf';

        $this->healthFiles()->put($path, $pdf->output());

        return $path;
    }

    private function generateEmployeeHealthFormPdf(EmployeeHealthProfile $profile): string
    {
        return app(EmployeeHealthFormPdfService::class)->generate($profile);
    }

    public function showApplicantDocument(HealthProfile $healthProfile, string $document)
    {
        $allowedDocuments = [
            'medical_certificate',
            'chest_xray_result',
            'student_photo',
            'health_declaration',
            'pwd_id_proof',
            'medical_assessment_upload',
        ];

        abort_unless(in_array($document, $allowedDocuments, true), 404);

        $path = ltrim((string) $healthProfile->{$document}, '/');
        if ($document === 'health_declaration') {
            $pendingDeclaration = \App\Models\HealthProfileCorrectionRequest::query()
                ->where('health_profile_id', $healthProfile->id)
                ->where('type', \App\Models\HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM)
                ->whereIn('status', ['submitted', 'under_review'])
                ->whereHas('healthFormSubmission', fn ($query) => $query->where('status', 'submitted'))
                ->with('healthFormSubmission')->latest('submitted_at')->latest('id')->first();
            $path = data_get($pendingDeclaration?->healthFormSubmission?->profile_snapshot, 'profile.health_declaration') ?: $path;
        }
        $path = preg_replace('#^(?:public/)?storage/#', '', $path) ?? $path;

        abort_if($path === '' || !$this->healthFiles()->exists($path), 404, 'Uploaded document not found.');

        $disk = $this->healthFiles();
        $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';
        $filename = basename($path);

        return $disk->fileResponse($path, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="' . str_replace('"', '', $filename) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function showApplicantPhoto(HealthProfile $healthProfile)
    {
        return $this->showApplicantDocument($healthProfile, 'student_photo');
    }

    public function showEmployeeDraftPhoto(EmployeeHealthProfile $employeeProfile)
    {
        if (filled($employeeProfile->student_photo)) {
            return $this->showEmployeeDocument($employeeProfile, 'student_photo');
        }

        $studentProfile = $this->employeeDraftType($employeeProfile) === 'Student'
            ? $employeeProfile->user?->healthProfile
            : null;
        abort_unless($studentProfile && filled($studentProfile->student_photo), 404);

        return $this->showApplicantDocument($studentProfile, 'student_photo');
    }

    public function showConsultationCandidatePhoto(string $source, int $profile)
    {
        if ($source === 'employee') {
            return $this->showEmployeeDocument(EmployeeHealthProfile::findOrFail($profile), 'student_photo');
        }

        abort_unless($source === 'health', 404);

        return $this->showApplicantDocument(HealthProfile::findOrFail($profile), 'student_photo');
    }

    public function showStudentDraftPhoto(HealthProfile $healthProfile)
    {
        abort_unless($this->isStudentOjtHealthProfileUser($healthProfile->user), 404);
        $path = $this->studentDraftPhotoPath($healthProfile);
        abort_unless(filled($path), 404);
        $photoProfile = clone $healthProfile;
        $photoProfile->student_photo = $path;

        return $this->showApplicantDocument($photoProfile, 'student_photo');
    }

    public function showEmployeeHealthForm(Request $request, EmployeeHealthProfile $employeeProfile)
    {
        $employeeProfile->loadMissing('user');
        abort_unless($employeeProfile->user, 404);

        $showFreshTemplate = $request->boolean('fresh');
        $snapshotPath = ltrim((string) $employeeProfile->staff_health_form_pdf_path, '/');
        $snapshotPath = preg_replace('#^(?:public/)?storage/#', '', $snapshotPath) ?? $snapshotPath;
        if (!$showFreshTemplate && $snapshotPath !== '' && $this->healthFiles()->exists($snapshotPath)) {
            return $this->healthFiles()->fileResponse($snapshotPath, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . str_replace('"', '', basename($snapshotPath)) . '"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]);
        }

        $pdf = Pdf::loadView('student.print_employee_health_form', [
            'user' => $employeeProfile->user,
            'employeeProfile' => $employeeProfile,
            'adminViewer' => true,
            'pdfMode' => true,
        ])->setPaper([0, 0, 612, 936]);

        $identifier = trim((string) ($employeeProfile->employee_number ?: $employeeProfile->user?->employee_number ?: $employeeProfile->id));
        $fileName = 'health-examination-record-' . (preg_replace('/[^A-Za-z0-9\-_]+/', '-', $identifier) ?: $employeeProfile->id) . '.pdf';

        return $pdf->stream($fileName, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function showStaffHealthForm(Request $request, HealthProfileStaff $staffProfile)
    {
        $employeeProfile = EmployeeHealthProfile::query()->findOrFail($staffProfile->getKey());

        return $this->showEmployeeHealthForm($request, $employeeProfile);
    }

    public function showEmployeeDocument(EmployeeHealthProfile $employeeProfile, string $document)
    {
        $documentMap = [
            'student_photo' => 'student_photo',
            'health_declaration' => 'health_declaration',
            'medical_certificate' => 'medical_certificate',
            'chest_xray_result' => 'chest_xray_document',
            'chest_xray_document' => 'chest_xray_document',
            'pwd_id_proof' => 'pwd_id_proof',
            'uploaded_signature' => 'uploaded_signature_path',
        ];

        abort_unless(isset($documentMap[$document]), 404);

        $path = ltrim((string) $employeeProfile->{$documentMap[$document]}, '/');
        $path = preg_replace('#^(?:public/)?storage/#', '', $path) ?? $path;

        abort_if($path === '' || !$this->healthFiles()->exists($path), 404, 'Uploaded document not found.');

        $disk = $this->healthFiles();
        $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';
        $filename = basename($path);

        return $disk->fileResponse($path, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="' . str_replace('"', '', $filename) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function showStaffDocument(HealthProfileStaff $staffProfile, string $document)
    {
        $employeeProfile = EmployeeHealthProfile::query()->findOrFail($staffProfile->getKey());

        return $this->showEmployeeDocument($employeeProfile, $document);
    }

    private function formatQuantityNumber(float $value): string
    {
        $rounded = round($value, 2);
        if (abs($rounded - round($rounded)) < 0.00001) {
            return (string) (int) round($rounded);
        }

        return rtrim(rtrim(number_format($rounded, 2, '.', ''), '0'), '.');
    }

    private function extractOpenAiOutputText(array $payload): string
    {
        $outputText = trim((string) data_get($payload, 'output_text', ''));
        if ($outputText !== '') {
            return $outputText;
        }

        $parts = [];
        foreach ((array) data_get($payload, 'output', []) as $output) {
            foreach ((array) data_get($output, 'content', []) as $content) {
                $text = trim((string) data_get($content, 'text', ''));
                if ($text !== '') {
                    $parts[] = $text;
                }
            }
        }

        return trim(implode("\n", $parts));
    }

    private function decodeAiVerificationText(string $text): ?array
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }

        $text = preg_replace('/^```json\s*/i', '', $text) ?? $text;
        $text = preg_replace('/^```\s*/', '', $text) ?? $text;
        $text = preg_replace('/\s*```$/', '', $text) ?? $text;

        $decoded = json_decode($text, true);
        if (!is_array($decoded)) {
            return null;
        }

        return [
            'student_number' => trim((string) ($decoded['student_number'] ?? '')),
            'first_name' => trim((string) ($decoded['first_name'] ?? '')),
            'surname' => trim((string) ($decoded['surname'] ?? '')),
            'full_name' => trim((string) ($decoded['full_name'] ?? '')),
            'confidence_note' => trim((string) ($decoded['confidence_note'] ?? '')),
        ];
    }

    // 1. INDEX PAGE
    public function index(Request $request)
{

    $mode = $request->query('mode', '');
    $reviewType = strtolower(trim((string) $request->query('review_type', 'applicant')));
    if (!in_array($reviewType, ['applicant', 'employee'], true)) {
        $reviewType = 'applicant';
    }
    $reviewWorkflow = strtolower(trim((string) $request->query('review_workflow', 'final_review')));
    if (!in_array($reviewWorkflow, ['encode', 'final_review'], true)) {
        $reviewWorkflow = 'final_review';
    }
    $reviewPermission = $reviewType === 'employee'
        ? 'walkin.employee_lookup'
        : ($reviewWorkflow === 'encode' ? 'walkin.encode_assessment' : 'walkin.review_submission');
    $reviewReference = optional($request->user())->canAccessPermission($reviewPermission)
        ? trim((string) $request->query('review_reference', ''))
        : '';
    if (mb_strlen($reviewReference) > 120) {
        $reviewReference = '';
    }
    $walkins = Appointment::latest()->take(10)->get();
    $finalReviewApplicants = optional($request->user())->canAccessPermission('walkin.review_submission')
        ? $this->finalReviewApplicantQuery()->get()
        : collect();
    $employeeDrafts = optional($request->user())->canAccessPermission('walkin.employee_lookup')
        ? $this->employeeDraftQuery()
            ->get()
            ->filter(fn (EmployeeHealthProfile $profile) => is_array($profile->draft_data) && count($profile->draft_data) > 0)
            ->each(function (EmployeeHealthProfile $profile) use ($request) {
                $payload = $this->employeeDraftPayload($profile, $request);
                $profile->setAttribute('draft_record_type', $payload['record_type']);
                $profile->setAttribute('draft_display_category', $payload['health_form_category']);
                $profile->setAttribute('draft_photo_url', $payload['photo_url']);
            })
        : collect();
    
    return view('admin.walkin', compact('walkins', 'mode', 'reviewReference', 'reviewType', 'reviewWorkflow', 'finalReviewApplicants', 'employeeDrafts'));
}

    public function sendConsultationEvaluation(Request $request)
    {
        $validated = $request->validate([
            'consultation_id' => ['required', 'integer', 'exists:consultations,id'],
            'decision' => ['required', Rule::in(['send', 'skip'])],
        ]);

        if ($validated['decision'] === 'skip') {
            return redirect()->route($this->walkinRouteName($request, 'index'))
                ->with('success', 'Consultation completed successfully.');
        }

        $consultation = Consultation::with('user')->findOrFail($validated['consultation_id']);
        $student = $consultation->user;

        if (!$student) {
            return redirect()->route($this->walkinRouteName($request, 'index'))
                ->with('success', 'Consultation completed successfully.')
                ->with('error', 'The patient account for this evaluation could not be found, so the email was not sent.');
        }

        $evaluation = ConsultationEvaluation::firstOrNew([
            'consultation_id' => $consultation->id,
        ]);

        if ($evaluation->exists && $evaluation->status === 'sent' && $evaluation->sent_at) {
            return redirect()->route($this->walkinRouteName($request, 'index'))
                ->with('success', 'Consultation completed successfully. The service evaluation link was already sent to the patient.');
        }

        if ($evaluation->exists && $evaluation->status === 'submitted' && $evaluation->submitted_at) {
            return redirect()->route($this->walkinRouteName($request, 'index'))
                ->with('success', 'Consultation completed successfully. The patient has already submitted this service evaluation.');
        }

        $evaluation->fill([
            'consultation_id' => $consultation->id,
            'source_type' => 'consultation',
            'source_id' => $consultation->id,
            'user_id' => $student->id,
            'requested_by_user_id' => optional($request->user())->id,
            'status' => 'pending',
        ]);
        $evaluation->save();
        $evaluation->load('consultation');

        try {
            $mailResult = app(StudentNotificationMailer::class)
                ->sendServiceEvaluationNotice($student, $evaluation);
        } catch (\Throwable $exception) {
            Log::warning('Service evaluation email failed after consultation.', [
                'consultation_id' => $consultation->id,
                'evaluation_id' => $evaluation->id,
                ...SensitiveLogRedactor::exceptionContext($exception),
            ]);
            $mailResult = ['status' => 'failed'];
        }

        if ($mailResult['status'] === 'sent') {
            $evaluation->forceFill([
                'status' => 'sent',
                'sent_at' => now(),
            ])->save();

            return redirect()->route($this->walkinRouteName($request, 'index'))
                ->with('success', 'Consultation completed successfully. The service evaluation link was emailed to the patient.');
        }

        $evaluation->forceFill([
            'status' => $mailResult['status'] === 'skipped' ? 'email_skipped' : 'email_failed',
        ])->save();

        return redirect()->route($this->walkinRouteName($request, 'index'))
            ->with('success', 'Consultation completed successfully.')
            ->with(
                'error',
                $mailResult['status'] === 'skipped'
                    ? 'The evaluation email was not sent because notifications are disabled or no valid email address is available.'
                    : 'The evaluation email could not be sent. Check the mail settings and try again.'
            );
    }

    public function sendStudentApprovalEvaluation(Request $request)
    {
        $request->validate(['source_type' => ['required', Rule::in(['student_approval'])]]);

        return $this->sendApprovalEvaluation($request);
    }

    public function sendApprovalEvaluation(Request $request)
    {
        return $this->deliverApprovalEvaluation($request);
    }

    public function sendStudentRecordEvaluation(Request $request, HealthProfile $healthProfile)
    {
        if (in_array($healthProfile->pullout_status, [HealthProfile::PULLOUT_PENDING, HealthProfile::PULLOUT_COMPLETED], true)) {
            return response()->json(['success' => false, 'message' => 'Evaluation cannot be sent for a pulled-out record or pending pullout.'], 409);
        }
        $request->merge(['source_type' => 'student_approval', 'source_id' => $healthProfile->id, 'decision' => 'send']);

        return $this->deliverApprovalEvaluation($request, true);
    }

    public function sendEmployeeRecordEvaluation(Request $request, EmployeeHealthProfile $employeeProfile)
    {
        if (!$employeeProfile->user || in_array($employeeProfile->user->clinicAccountTypeKey(), ['dependent', 'guest', 'student', 'applicant'], true)
            || strtolower(trim((string) $employeeProfile->health_form_category)) === 'dependent') {
            return response()->json(['success' => false, 'message' => 'An employee health record is required.'], 404);
        }
        $request->merge(['source_type' => 'employee_approval', 'source_id' => $employeeProfile->id, 'decision' => 'send']);

        return $this->deliverApprovalEvaluation($request, true);
    }

    private function deliverApprovalEvaluation(Request $request, bool $allowResend = false)
    {
        $validated = $request->validate([
            'source_type' => ['required', Rule::in(['applicant_approval', 'employee_approval', 'student_approval'])],
            'source_id' => ['required', 'integer', 'min:1'],
            'decision' => ['required', Rule::in(['send', 'skip'])],
        ]);

        $sourceType = $validated['source_type'];
        $profile = $sourceType === 'employee_approval'
            ? EmployeeHealthProfile::with('user')->find($validated['source_id'])
            : HealthProfile::with('user')->find($validated['source_id']);

        if (!$profile) {
            return response()->json(['success' => false, 'message' => 'The approved health record could not be found.'], 404);
        }

        if ($sourceType === 'student_approval' && !$this->isStudentOjtHealthProfileUser($profile->user)) {
            return response()->json(['success' => false, 'message' => 'Student health profile was not found.'], 404);
        }

        $isApproved = in_array(trim((string) $profile->clearance_status), ['Fully Cleared', 'Issued'], true);

        if (!$isApproved) {
            return response()->json([
                'success' => false,
                'message' => 'Evaluation invitations are available only after the health record is fully approved.',
            ], 409);
        }

        if ($validated['decision'] === 'skip') {
            return response()->json([
                'success' => true,
                'message' => 'Approval completed. The service evaluation was skipped.',
            ]);
        }

        $recipient = $profile->user;
        if (!$recipient) {
            return response()->json([
                'success' => false,
                'message' => $allowResend
                    ? 'There is no linked account to receive the evaluation email.'
                    : 'Approval is complete, but there is no linked account to receive the evaluation email.',
            ], 422);
        }

        $evaluation = ConsultationEvaluation::firstOrNew([
            'source_type' => $sourceType,
            'source_id' => $profile->id,
        ]);

        if ($evaluation->status === 'submitted' && $evaluation->submitted_at) {
            return response()->json([
                'success' => true,
                'message' => $allowResend
                    ? 'This service evaluation has already been submitted.'
                    : 'Approval completed. This service evaluation has already been submitted.',
            ]);
        }

        if (!$allowResend && $evaluation->status === 'sent' && $evaluation->sent_at) {
            return response()->json([
                'success' => true,
                'message' => 'Approval completed. The service evaluation link was already sent.',
            ]);
        }

        $evaluation->fill([
            'consultation_id' => null,
            'user_id' => $recipient->id,
            'requested_by_user_id' => optional($request->user())->id,
            'status' => 'pending',
        ]);
        $evaluation->save();

        try {
            $mailResult = app(StudentNotificationMailer::class)
                ->sendServiceEvaluationNotice($recipient, $evaluation);
        } catch (\Throwable $exception) {
            Log::warning('Service evaluation email failed after health record approval.', [
                'source_type' => $sourceType,
                'source_id' => $profile->id,
                'evaluation_id' => $evaluation->id,
                ...SensitiveLogRedactor::exceptionContext($exception),
            ]);
            $mailResult = ['status' => 'failed'];
        }

        if ($mailResult['status'] === 'sent') {
            $evaluation->forceFill([
                'status' => 'sent',
                'sent_at' => now(),
            ])->save();

            return response()->json([
                'success' => true,
                'message' => $allowResend
                    ? 'The service evaluation link was emailed successfully.'
                    : 'Approval completed. The service evaluation link was emailed.',
            ]);
        }

        $evaluation->forceFill([
            'status' => $mailResult['status'] === 'skipped' ? 'email_skipped' : 'email_failed',
        ])->save();

        return response()->json([
            'success' => false,
            'message' => $allowResend
                ? ($mailResult['status'] === 'skipped'
                    ? 'The evaluation email was not sent because notifications are disabled or no valid email is available.'
                    : 'The evaluation email could not be sent. Check the mail settings and try again.')
                : ($mailResult['status'] === 'skipped'
                    ? 'Approval is complete, but the evaluation email was not sent because notifications are disabled or no valid email is available.'
                    : 'Approval is complete, but the evaluation email could not be sent. Check the mail settings and try again.'),
        ], 422);
    }

    private function finalReviewApplicantQuery()
    {
        return HealthProfile::with('user')
            ->where('clearance_status', 'For Final Review')
            ->whereDoesntHave('user', function ($query) {
                $query->whereRaw("LOWER(TRIM(COALESCE(user_type, ''))) IN ('student', 'ojt', 'student / ojt')")
                    ->whereRaw("LOWER(TRIM(COALESCE(student_type, ''))) = 'regular'");
            })
            ->latest('updated_at')
            ->take(30);
    }

    private function finalReviewApplicantPayload(HealthProfile $profile): array
    {
        $user = $profile->user;
        $name = trim((string) ($user?->name ?: trim(implode(' ', array_filter([
            $user?->first_name,
            $user?->middle_name,
            $user?->last_name,
        ])))));
        if ($name === '') {
            $name = trim((string) ($profile->student_name ?? ''));
        }
        if ($name === '') {
            $name = 'Applicant';
        }

        $email = trim((string) ($user?->email ?? ''));
        $referenceNumber = trim((string) (
            $profile->reference_number
            ?: $profile->student_number
            ?: $profile->student_id
            ?: $profile->id
        ));
        $photoUrl = filled($profile->student_photo)
            ? route('walkin.document', ['healthProfile' => $profile->id, 'document' => 'student_photo'])
            : '';

        return [
            'id' => $profile->id,
            'name' => $name,
            'email' => $email,
            'reference_number' => $referenceNumber,
            'photo_url' => $photoUrl,
            'search' => Str::lower(trim($name . ' ' . $email . ' ' . $referenceNumber)),
        ];
    }

    public function finalReviewApplicants(Request $request)
    {
        $applicants = $this->finalReviewApplicantQuery()
            ->get()
            ->map(fn (HealthProfile $profile) => $this->finalReviewApplicantPayload($profile))
            ->values();

        return response()->json([
            'success' => true,
            'applicants' => $applicants,
        ]);
    }

    private function employeeDraftQuery()
    {
        $draftColumn = config('health_data_encryption.enabled', false)
            && \Illuminate\Support\Facades\Schema::hasColumn('health_profile_emp', 'draft_data_encrypted')
                ? 'draft_data_encrypted'
                : 'draft_data';

        return EmployeeHealthProfile::with('user.healthProfile')
            ->whereNotNull($draftColumn)
            ->latest('updated_at')
            ->take(50);
    }

    private function employeeDraftType(EmployeeHealthProfile $profile): string
    {
        $user = $profile->user;
        $rawType = Str::lower(trim(implode(' ', array_filter([
            $user?->user_type,
            $user?->idp_role,
            $user?->user_role,
        ]))));

        if (Str::contains($rawType, 'dependent')) {
            return 'Dependent';
        }
        if (Str::contains($rawType, ['admin', 'nurse', 'clinic staff', 'clinic_staff'])) {
            return 'Admin';
        }
        if (Str::contains($rawType, 'faculty')) {
            return 'Faculty';
        }
        if (Str::contains($rawType, 'student')) {
            return 'Student';
        }

        $studentNumber = Str::upper(trim((string) ($profile->employee_number ?: $user?->student_number)));
        if ($studentNumber !== '' && preg_match('/^\d{4}-\d{5}-[A-Z]{2}-\d+$/', $studentNumber) === 1) {
            return 'Student';
        }

        return 'Faculty';
    }

    private function certificatePreparationDraftSubmission(array $draft, HealthProfile|EmployeeHealthProfile $profile): ?HealthFormSubmission
    {
        $submissionId = data_get($draft, 'certificate_preparation_submission_id')
            ?: data_get($draft, 'medical_clearance.certificate_preparation_submission_id');
        if (!is_numeric($submissionId) || (int) $submissionId < 1) return null;

        $profileColumn = $profile instanceof EmployeeHealthProfile
            ? 'employee_health_profile_id'
            : 'health_profile_id';
        $submission = HealthFormSubmission::query()
            ->whereKey((int) $submissionId)
            ->where($profileColumn, $profile->id)
            ->where('user_id', $profile->user_id)
            ->whereNotNull('submitted_at')
            ->whereNull('approved_at')
            ->first();

        return $submission && in_array(strtolower((string) $submission->status), ['submitted', 'under_review'], true)
            ? $submission
            : null;
    }

    private function employeeDraftPayload(EmployeeHealthProfile $profile, Request $request): array
    {
        $draftData = is_array($profile->draft_data) ? $profile->draft_data : [];
        $preparationSubmissionId = data_get($draftData, 'certificate_preparation_submission_id')
            ?: data_get($draftData, 'medical_clearance.certificate_preparation_submission_id');
        $user = $profile->user;
        $name = trim((string) ($profile->name ?: trim(implode(' ', array_filter([
            $profile->first_name,
            $profile->middle_name,
            $profile->last_name,
            $profile->suffix_name,
        ])))));
        if ($name === '') {
            $name = trim((string) ($user?->name ?: trim(implode(' ', array_filter([
                $user?->first_name,
                $user?->middle_name,
                $user?->last_name,
            ])))));
        }
        if ($name === '') {
            $name = 'Employee';
        }

        $employeeNumber = trim((string) (
            $profile->employee_number
            ?: $user?->employee_number
            ?: $profile->id
        ));
        $email = trim((string) ($user?->email ?? ''));
        $status = trim((string) ($profile->clearance_status ?: $profile->submission_status ?: 'Draft'));
        $draftPhotoRoute = $request->routeIs('assistant.*')
            ? 'assistant.walkin.draft-photo'
            : 'walkin.draft-photo';
        $hasStudentPhoto = $this->employeeDraftType($profile) === 'Student'
            && filled($user?->healthProfile?->student_photo);
        $photoUrl = filled($profile->student_photo) || $hasStudentPhoto
            ? route($draftPhotoRoute, ['employeeProfile' => $profile->id])
            : '';

        return [
            'id' => $profile->id,
            'name' => $name,
            'email' => $email,
            'employee_number' => $employeeNumber,
            'photo_url' => $photoUrl,
            'record_type' => $this->employeeDraftType($profile),
            'health_form_category' => $this->employeeDraftType($profile) === 'Student'
                ? ($user?->healthProfile
                    ? $this->studentDraftCategory($user->healthProfile)
                    : $this->studentDraftTypeLabel($profile->health_form_category, $user?->student_type))
                : trim((string) ($profile->health_form_category ?: 'Employee Health Form')),
            'status' => $status,
            'draft_kind' => $preparationSubmissionId ? 'certificate_preparation' : 'health_form_assessment',
            'certificate_preparation_submission_id' => $preparationSubmissionId ? (int) $preparationSubmissionId : null,
            'saved_at' => optional($profile->updated_at)->toIso8601String(),
            'search' => Str::lower(trim($name . ' ' . $email . ' ' . $employeeNumber)),
        ];
    }

    private function studentDraftSubmission(HealthProfile $profile): ?HealthFormSubmission
    {
        if ($profile->relationLoaded('healthFormSubmissions')) {
            return $profile->healthFormSubmissions->first();
        }

        return $profile->healthFormSubmissions()
            ->whereIn('status', ['submitted', 'under_review', 'needs_correction', 'approved', 'Approved'])
            ->whereNotNull('submitted_at')->latest('submitted_at')->latest('id')->first();
    }

    private function studentDraftTypeLabel(?string $category, ?string $studentType): string
    {
        foreach ([$category, $studentType] as $value) {
            $key = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(trim((string) $value))));
            if (preg_match('/\b(?:ojt|on the job(?: training)?)\b/', $key)) return 'On the Job Training';
            if (str_contains($key, 'ladder')) return 'Ladderized';
            if ($key === 'regular' || $key === 'regular student') return 'Regular';
        }

        return 'Regular';
    }

    private function studentDraftCategory(HealthProfile $profile): string
    {
        if ($category = data_get($profile->final_review_draft_data, 'medical_clearance_review.category')) return (string) $category;
        $submission = $this->studentDraftSubmission($profile);
        return $this->studentDraftTypeLabel($submission?->category ?: $profile->health_form_category, $profile->user?->student_type);
    }

    private function studentDraftPhotoPath(HealthProfile $profile): string
    {
        return trim((string) ($profile->student_photo ?: data_get($this->studentDraftSubmission($profile)?->profile_snapshot, 'profile.student_photo', '')));
    }

    public function employeeDrafts(Request $request)
    {
        $drafts = $this->employeeDraftQuery()
            ->get()
            ->filter(fn (EmployeeHealthProfile $profile) => is_array($profile->draft_data) && count($profile->draft_data) > 0)
            ->filter(function (EmployeeHealthProfile $profile) {
                $draft = is_array($profile->draft_data) ? $profile->draft_data : [];
                $submissionId = data_get($draft, 'certificate_preparation_submission_id')
                    ?: data_get($draft, 'medical_clearance.certificate_preparation_submission_id');

                return !$submissionId || $this->certificatePreparationDraftSubmission($draft, $profile) !== null;
            })
            ->map(fn (EmployeeHealthProfile $profile) => $this->employeeDraftPayload($profile, $request))
            ->values();

        // Student assessment drafts belong to clinic Record Management, not applicant Final Review.
        $studentDrafts = HealthProfile::with(['user', 'healthFormSubmissions' => fn ($query) => $query
            ->whereIn('status', ['submitted', 'under_review', 'needs_correction', 'approved', 'Approved'])
            ->whereNotNull('submitted_at')->latest('submitted_at')->latest('id')])
            ->whereNotNull('final_review_draft_data')
            ->latest('updated_at')
            ->get()
            ->filter(fn (HealthProfile $profile) => ($profile->final_review_draft_data['lookup_scope'] ?? null) === 'student_local'
                && $this->isStudentOjtHealthProfileUser($profile->user)
                && (!(data_get($profile->final_review_draft_data, 'certificate_preparation_submission_id')
                    ?: data_get($profile->final_review_draft_data, 'medical_clearance.certificate_preparation_submission_id'))
                    || $this->certificatePreparationDraftSubmission((array) $profile->final_review_draft_data, $profile) !== null))
            ->map(function (HealthProfile $profile) use ($request) {
                $preparationSubmissionId = data_get($profile->final_review_draft_data, 'certificate_preparation_submission_id')
                    ?: data_get($profile->final_review_draft_data, 'medical_clearance.certificate_preparation_submission_id');
                $reference = trim((string) ($profile->student_number ?: $profile->user?->student_number
                    ?: $profile->reference_number ?: $profile->student_id));
                $name = trim((string) ($profile->user?->name ?: implode(' ', array_filter([
                    $profile->first_name, $profile->middle_name, $profile->last_name,
                ]))));

                return [
                    'id' => $profile->id,
                    'name' => $name ?: 'Student',
                    'email' => $profile->user?->email ?? '',
                    'employee_number' => $reference,
                    'photo_url' => $this->studentDraftPhotoPath($profile) !== ''
                        ? route($request->routeIs('assistant.*') ? 'assistant.walkin.student-draft-photo' : 'walkin.student-draft-photo', ['healthProfile' => $profile->id])
                        : '',
                    'record_type' => 'Student',
                    'health_form_category' => $this->studentDraftCategory($profile),
                    'status' => 'Draft',
                    'draft_kind' => $preparationSubmissionId ? 'certificate_preparation' : 'health_form_assessment',
                    'certificate_preparation_submission_id' => $preparationSubmissionId ? (int) $preparationSubmissionId : null,
                    'saved_at' => optional($profile->updated_at)->toIso8601String(),
                    'search' => Str::lower($name . ' ' . $profile->user?->email . ' ' . $reference),
                ];
            });
        $drafts = $drafts->concat($studentDrafts)->sortByDesc('saved_at')->values();

        return response()->json([
            'success' => true,
            'drafts' => $drafts,
            'total' => $drafts->count(),
        ]);
    }

    private function consultationDraftQuery()
    {
        return ConsultationDraft::with(['patient', 'savedBy'])
            ->latest('updated_at')
            ->latest('id')
            ->take(50);
    }

    private function consultationDraftPayload(ConsultationDraft $draft, Request $request): array
    {
        $patient = $draft->patient;
        $name = trim((string) ($patient?->name ?: trim(implode(' ', array_filter([
            $patient?->first_name,
            $patient?->middle_name,
            $patient?->last_name,
        ])))));
        $name = $name !== '' ? $name : 'Patient';
        $dependentProfile = $patient?->dependentProfile;
        $identifier = trim((string) (
            $dependentProfile?->id_number
            ?: $patient?->employee_number
            ?: $patient?->student_number
            ?: $patient?->reference_number
            ?: $patient?->student_id
            ?: $patient?->id
        ));
        $userType = Appointment::normalizeUserType($patient?->user_role ?? $patient?->user_type ?? 'Patient');
        $routeName = $this->walkinRouteName($request, 'form');

        return [
            'id' => $draft->id,
            'name' => $name,
            'identifier' => $identifier,
            'user_type' => $userType,
            'consultation_source' => $draft->consultation_source,
            'saved_at' => optional($draft->updated_at)->toIso8601String(),
            'resume_url' => route($routeName, [
                'student_id' => $identifier,
                'source' => $draft->consultation_source,
            ]),
            'search' => Str::lower(trim($name . ' ' . $identifier . ' ' . $userType)),
        ];
    }

    public function consultationDrafts(Request $request)
    {
        $drafts = $this->consultationDraftQuery()
            ->get()
            ->filter(fn (ConsultationDraft $draft) => $draft->patient !== null)
            ->map(fn (ConsultationDraft $draft) => $this->consultationDraftPayload($draft, $request))
            ->values();

        return response()->json([
            'success' => true,
            'drafts' => $drafts,
            'total' => $drafts->count(),
        ]);
    }

    public function consultationCandidates(Request $request)
    {
        $validated = $request->validate([
            'patient_id' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9-]+$/'],
        ]);
        $lookup = strtoupper(trim($validated['patient_id']));
        $matchedIds = collect();

        $collectUserIds = function (string $table, array $columns) use ($lookup, $matchedIds): void {
            if (!\Schema::hasTable($table)) return;

            $availableColumns = array_values(array_filter(
                $columns,
                fn (string $column) => \Schema::hasColumn($table, $column)
            ));
            if (!$availableColumns) return;

            DB::table($table)
                ->where(function ($query) use ($availableColumns, $lookup) {
                    foreach ($availableColumns as $column) {
                        $query->orWhereRaw("UPPER(TRIM({$column})) = ?", [$lookup]);
                    }
                })
                ->limit(50)
                ->pluck($table === 'users' ? 'id' : 'user_id')
                ->each(fn ($id) => $matchedIds->push((int) $id));
        };

        $collectUserIds('users', ['employee_number', 'student_number', 'reference_number', 'sis_reference_number', 'barcode', 'student_id']);
        $collectUserIds('health_profiles', ['student_number', 'student_id', 'reference_number', 'sis_reference_number']);
        $collectUserIds('health_profile_emp', ['employee_number', 'id_number']);
        $collectUserIds('dependents_profiles', ['id_number', 'idp_user_id']);
        $collectUserIds('guest_profiles', ['id_number', 'idp_user_id']);

        // Health identity fields may live in encrypted mirror columns, so SQL equality
        // alone cannot find every local match (or multiple dependents with one ID).
        foreach ([
            [HealthProfile::class, ['student_number', 'student_id', 'reference_number', 'sis_reference_number']],
            [EmployeeHealthProfile::class, ['employee_number', 'id_number']],
            [DependentsProfile::class, ['id_number', 'idp_user_id']],
            [\App\Models\GuestProfile::class, ['id_number', 'idp_user_id']],
        ] as [$profileClass, $fields]) {
            if (!\Schema::hasTable((new $profileClass)->getTable())) continue;
            $profileClass::query()->orderBy('id')->chunkById(200, function ($profiles) use ($fields, $lookup, $matchedIds) {
                foreach ($profiles as $profile) {
                    foreach ($fields as $field) {
                        if (mb_strtoupper(trim((string) $profile->{$field})) === $lookup) {
                            if ($profile->user_id) $matchedIds->push((int) $profile->user_id);
                            break;
                        }
                    }
                }
                return $matchedIds->unique()->count() < 50;
            });
        }

        if ($matchedIds->isEmpty()) {
            $fallback = $this->findUserByEmployeeIdNumber($lookup);
            if ($fallback) $matchedIds->push($fallback->id);
        }

        $relations = ['healthProfile', 'employeeHealthProfile', 'dependentProfile'];
        if (\Schema::hasTable('guest_profiles')) $relations[] = 'guestProfile';

        $candidates = User::query()
            ->with($relations)
            ->visibleForAdminHubRecords()
            ->whereIn('id', $matchedIds->filter()->unique()->take(50)->all())
            ->orderBy('name')
            ->get()
            ->map(function (User $user) use ($request, $lookup) {
                $accountType = $user->clinicAccountTypeKey() ?: strtolower(trim((string) $user->user_type));
                $userType = match ($accountType) {
                    'non_teaching_staff' => 'Employee',
                    'student' => 'Student',
                    'faculty' => 'Faculty',
                    'dependent' => 'Dependent',
                    'guest' => 'Guest',
                    'applicant' => 'Applicant',
                    default => $accountType !== '' ? Str::title(str_replace('_', ' ', $accountType)) : 'Patient',
                };
                $photoSource = null;
                $photoProfile = null;
                if (filled($user->employeeHealthProfile?->student_photo)) {
                    $photoSource = 'employee';
                    $photoProfile = $user->employeeHealthProfile;
                } elseif (filled($user->healthProfile?->student_photo)) {
                    $photoSource = 'health';
                    $photoProfile = $user->healthProfile;
                }

                return [
                    'name' => trim((string) ($user->name ?: trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')))) ?: 'Patient',
                    'identifier' => trim((string) (
                        $user->student_number
                        ?: $user->employee_number
                        ?: $user->dependentProfile?->id_number
                        ?: ($user->relationLoaded('guestProfile') ? $user->guestProfile?->id_number : null)
                        ?: $user->employeeHealthProfile?->id_number
                        ?: $user->student_id
                        ?: $lookup
                    )),
                    'course' => trim((string) ($user->healthProfile?->course_college ?: ($user->course ?? $user->course_college ?? ''))),
                    'user_type' => $userType,
                    'photo_url' => $photoProfile
                        ? URL::temporarySignedRoute($this->walkinRouteName($request, 'consultation-photo'), now()->addMinutes(5), [
                            'source' => $photoSource,
                            'profile' => $photoProfile->id,
                        ])
                        : null,
                    'consult_url' => URL::temporarySignedRoute($this->walkinRouteName($request, 'form'), now()->addMinutes(10), [
                        'student_id' => $lookup,
                        'selected_patient' => $user->id,
                        'source' => 'walkin',
                    ]),
                ];
            })
            ->values();

        return response()->json(['candidates' => $candidates, 'total' => $candidates->count()]);
    }

    public function saveConsultationDraft(Request $request)
    {
        \App\Support\HeightMeasurement::normalizeRequest($request);
        foreach (['item_id', 'issued_quantity'] as $medicineField) {
            $value = $request->input($medicineField);
            if ($value !== null && !is_array($value)) {
                $request->merge([$medicineField => [$value]]);
            }
        }

        $validated = $request->validate([
            'student_number' => ['required', 'string', 'max:120'],
            'service' => ['nullable', 'string', 'max:120'],
            'remarks' => ['nullable', 'string', 'max:5000'],
            'condition_id' => ['nullable', 'integer', 'exists:medical_conditions,id'],
            'dob' => ['nullable', 'date'],
            'height' => ['nullable', 'numeric', 'min:0', 'max:1100'],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:1100'],
            'temp' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'bp' => ['nullable', 'string', 'max:30'],
            'pulse_rate' => ['nullable', 'integer', 'min:0', 'max:500'],
            'respiratory_rate' => ['nullable', 'integer', 'min:0', 'max:200'],
            'covid_status' => ['nullable', 'in:Yes,No'],
            'covid_positive_date' => ['nullable', 'date'],
            'reason_for_visit' => ['nullable', 'string', 'max:255'],
            'certificate_type' => ['nullable', 'string', 'max:120'],
            'certificate_details' => ['nullable', 'string', 'max:255'],
            'referral_type' => ['nullable', 'in:none,hospital_without_nurse,hospital_with_nurse,general,others'],
            'referral_details' => ['nullable', 'string', 'max:500'],
            'laboratory_imaging_type' => ['nullable', 'in:laboratories_imaging,others'],
            'laboratory_imaging_request' => ['nullable', 'string', 'max:500'],
            'item_id' => ['nullable', 'array', 'max:5'],
            'item_id.*' => ['nullable', 'integer', 'exists:items,id'],
            'issued_quantity' => ['nullable', 'array', 'max:5'],
            'issued_quantity.*' => ['nullable', 'numeric', 'min:0'],
            'supplies_active' => ['nullable', 'boolean'],
            'supply_item_id' => ['nullable', 'array', 'max:10'],
            'supply_item_id.*' => ['nullable', 'integer', Rule::exists('items', 'id')->where('category', 'Supplies')],
            'supply_quantity' => ['nullable', 'array', 'max:10'],
            'supply_quantity.*' => ['nullable', 'numeric', 'min:0.01'],
            'consultation_started_at' => ['nullable', 'date_format:H:i:s'],
        ]);

        $student = $this->findUserByIdentifier((string) $validated['student_number']);
        if (!$student) {
            return response()->json([
                'success' => false,
                'message' => 'Patient record not found.',
            ], 404);
        }

        $source = $this->normalizeConsultationSource($request->input('user_type', 'walkin'));
        $startedAt = trim((string) ($validated['consultation_started_at'] ?? ''));
        $appointmentNumberSessionKey = $this->consultationAppointmentNumberSessionKey(
            auth()->id(),
            $student->id,
            $source
        );
        $appointmentNumber = trim((string) $request->session()->get($appointmentNumberSessionKey, ''));
        $payload = $request->except([
            '_token',
            'student_number',
            'user_role',
            'user_type',
        ]);

        $draft = ConsultationDraft::updateOrCreate(
            [
                'patient_user_id' => $student->id,
                'consultation_source' => $source,
            ],
            [
                'saved_by_user_id' => auth()->id(),
                'appointment_number' => $appointmentNumber !== '' ? $appointmentNumber : null,
                'started_at' => $startedAt !== '' ? $startedAt : null,
                'payload' => $payload,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Consultation draft saved.',
            'draft_id' => $draft->id,
            'saved_at' => optional($draft->updated_at)->toIso8601String(),
        ]);
    }

    public function markFinalReviewTimeIn(Request $request)
    {
        $validated = $request->validate([
            'reference_number' => ['required_without:profile_id', 'nullable', 'string', 'max:120'],
            'record_type' => ['required_with:profile_id', 'nullable', 'in:student,employee'],
            'profile_id' => ['required_with:record_type', 'nullable', 'integer', 'min:1'],
        ]);
        $profile = !empty($validated['profile_id'])
            ? (($validated['record_type'] ?? '') === 'employee' ? EmployeeHealthProfile::query() : HealthProfile::query())->findOrFail($validated['profile_id'])
            : $this->findHealthProfileByReference(trim((string) $validated['reference_number']));
        abort_unless($profile, 404, 'Health profile not found for Final Review time-in.');
        $openedAt = app(\App\Services\FinalReviewTimingService::class)->open($profile, $request->user()?->id ?: auth()->id());

        return response()->json([
            'success' => true,
            'review_started_at' => $openedAt,
        ]);
    }

    public function markFinalReviewTimeOut(Request $request)
    {
        $validated = $request->validate([
            'reference_number' => ['required', 'string', 'max:120'],
        ]);

        $referenceNumber = trim((string) $validated['reference_number']);

        $profile = HealthProfile::query()
            ->where('reference_number', $referenceNumber)
            ->latest()
            ->first();

        if (!$profile) {
            return response()->json([
                'success' => false,
                'message' => 'Health profile not found for final review time-out.',
            ], 404);
        }

        // Compatibility endpoint: Time Out is the approval instant, never a modal-close timestamp.
        $submission = HealthFormSubmission::query()->where('health_profile_id', $profile->id)->latest('id')->first();
        $approvedAt = $submission ? $submission->approved_at : $profile->verified_at;
        abort_unless($approvedAt, 422, 'Time Out is recorded only after successful approval.');

        return response()->json([
            'success' => true,
            'review_closed_at' => \Illuminate\Support\Carbon::parse($approvedAt)->toIso8601String(),
        ]);
    }

    // 2. SHOW WALKIN FORM
    public function showWalkinForm(Request $request, $student_id)
    {
        if ($request->filled('selected_patient')) {
            abort_unless($request->hasValidSignature(), 403);
            $student = User::visibleForAdminHubRecords()->findOrFail($request->integer('selected_patient'));
        } else {
            $student = $this->findUserByIdentifier((string) $student_id);
        }
        if (!$student) {
            $profile = $this->findHealthProfileByReference((string) $student_id);
            if ($profile) {
                $student = $this->ensureLocalUserFromHealthProfile($profile, (string) $student_id);
            }
        }

        abort_if(!$student, 404);
        $student->loadMissing('healthProfile', 'dependentProfile');
        $isUnmatchedAssistedIdentity = Str::startsWith(
            Str::lower(trim((string) $student->student_id)),
            'assisted-'
        );
        if (!$isUnmatchedAssistedIdentity) {
            $this->ensureWalkinHealthProfile($student);
        }
        $user_source = $this->normalizeConsultationSource($request->query('source', 'walkin'));
        $consultationDraft = ConsultationDraft::query()
            ->where('patient_user_id', $student->id)
            ->where('consultation_source', $user_source)
            ->first();
        $consultationDraftData = is_array($consultationDraft?->payload)
            ? $consultationDraft->payload
            : [];
        $consultationSessionKey = $this->consultationStartSessionKey(
            auth()->id(),
            $student->id,
            $user_source
        );
        $appointmentNumberSessionKey = $this->consultationAppointmentNumberSessionKey(
            auth()->id(),
            $student->id,
            $user_source
        );
        $consultationStartedAt = (string) $request->session()->get($consultationSessionKey, '');

        if (!preg_match('/^\d{2}:\d{2}:\d{2}$/', $consultationStartedAt)) {
            $consultationStartedAt = now()->format('H:i:s');
            $request->session()->put($consultationSessionKey, $consultationStartedAt);
        }

        $latestAppointment = null;

        // Kukuha lang tayo ng data kung ang source link ay 'online'
        if ($user_source === 'online') {
            $consultableAppointmentStatuses = ['Approved', 'Scheduled', 'Rescheduled'];
            $latestAppointment = Appointment::query()
                ->whereIn('status', $consultableAppointmentStatuses)
                ->where(function ($query) use ($student) {
                    $query->where('student_id', $student->student_id);

                    if (!empty($student->student_number)) {
                        $query->orWhere('student_number', $student->student_number);
                    }
                })
                ->latest()
                ->first();

            if ($latestAppointment) {
                $appointmentDate = \Carbon\Carbon::parse($latestAppointment->date)->startOfDay();
                $today = \Carbon\Carbon::today();

                if ($appointmentDate->gt($today)) {
                    return redirect()->back()->with('error', 'Consultation denied. This appointment is scheduled for ' . $appointmentDate->format('F d, Y') . '.');
                }
            }
        }

        $appointmentNumber = trim((string) optional($latestAppointment)->apt_id);
        if ($appointmentNumber === '' && ($user_source !== 'online' || $latestAppointment)) {
            $appointmentNumber = trim((string) $request->session()->get($appointmentNumberSessionKey, ''));

            if ($appointmentNumber === '') {
                $appointmentNumber = Appointment::generateAppointmentNumber(
                    now(),
                    $user_source === 'online' ? 'online' : 'walkin'
                );
                $request->session()->put($appointmentNumberSessionKey, $appointmentNumber);
            }
        }

        if ($appointmentNumber === '' && $consultationDraft?->appointment_number) {
            $appointmentNumber = trim((string) $consultationDraft->appointment_number);
            $request->session()->put($appointmentNumberSessionKey, $appointmentNumber);
        }

        $items = Item::query()
            ->availableMedicinesFefo()
            ->get();

        $supplyItems = Item::query()
            ->where('category', 'Supplies')
            ->where('consultation_issuable', true)
            ->where('quantity', '>', 0)
            ->where(function ($query) {
                $query->whereNull('expiration_date')
                    ->orWhereDate('expiration_date', '>=', now()->toDateString());
            })
            ->orderByRaw('CASE WHEN expiration_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expiration_date')
            ->orderBy('name')
            ->get();

        $conditions = \App\Models\MedicalConditions::with('category')
            ->orderByRaw('LOWER(TRIM(name))')
            ->get();
        $medicalConditionCategories = \App\Models\Category::query()->orderBy('code')->orderBy('name')->get(['id', 'code', 'name']);
        // Creation needs every active parent, including those without a first consultation entry.
        // Keep this separate from the consultation-only selectable certificate catalog below.
        $clearanceParentTypes = $this->consultationClearanceParentTypes();
        $clearanceTypes = MarClearanceType::query()
            ->where('is_active', true)
            ->with([
                'sources',
                'subcategories' => function ($query) {
                    $query->whereHas('sources', fn ($sourceQuery) => $sourceQuery->where(
                        'source',
                        MarClearanceSubcategorySource::CONSULTATION
                    ));
                },
            ])
            ->where(function ($query) {
                $query->whereHas('subcategories.sources', fn ($sourceQuery) => $sourceQuery->where(
                    'source',
                    MarClearanceSubcategorySource::CONSULTATION
                ))->orWhere(function ($directQuery) {
                    $directQuery->where('allow_direct_use', true)
                        ->whereHas('sources', fn ($sourceQuery) => $sourceQuery->where(
                            'source',
                            MarClearanceSubcategorySource::CONSULTATION
                        ));
                });
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $referralOptions = ClinicServiceOption::query()
            ->forGroup(ClinicServiceOption::GROUP_REFERRAL)
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $otherServiceOptions = ClinicServiceOption::query()
            ->forGroup(ClinicServiceOption::GROUP_OTHER_SERVICE)
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $selectedConsultationService = '';
        if ($user_source !== 'online') {
            $selectedConsultationService = $request->validate([
                'service' => ['sometimes', 'string', \Illuminate\Validation\Rule::in(
                    app(\App\Services\ConsultationServiceOptions::class)->labels($otherServiceOptions)
                )],
            ])['service'] ?? '';
        }
        $studentDocuments = $this->healthProfileDocuments($request, $student->healthProfile);
        $studentDocumentVersions = $this->healthProfileDocumentVersions($request, $student->healthProfile);
        $studentRecentRecords = Consultation::query()
            ->with(['medicineItem', 'medicines.item', 'attendingStaff'])
            ->where('user_id', $student->id)
            ->latest('created_at')
            ->get();

        $consultationDob = (string) ($student->healthProfile->birthday ?? $student->DOB ?? '');
        if ($consultationDob !== '') {
            try {
                $consultationDob = \Carbon\Carbon::parse($consultationDob)->format('Y-m-d');
            } catch (\Throwable $exception) {
                $consultationDob = '';
            }
        }

        $extractMeasurementNumber = function ($value): string {
            if (!preg_match('/\d+(?:\.\d+)?/', trim((string) $value), $matches)) {
                return '';
            }

            return rtrim(rtrim($matches[0], '0'), '.');
        };
        $consultationHeight = $extractMeasurementNumber($student->healthProfile->height ?? $student->height ?? null);
        $consultationWeight = $extractMeasurementNumber($student->healthProfile->weight ?? $student->weight ?? null);

        return view('admin.consult-form', compact(
            'student',
            'items',
            'supplyItems',
            'conditions',
            'medicalConditionCategories',
            'clearanceTypes',
            'clearanceParentTypes',
            'referralOptions',
            'otherServiceOptions',
            'latestAppointment',
            'appointmentNumber',
            'user_source',
            'consultationDob',
            'consultationHeight',
            'consultationWeight',
            'studentDocuments',
            'studentDocumentVersions',
            'studentRecentRecords',
            'consultationStartedAt',
            'consultationDraftData',
            'selectedConsultationService'
        ));
    }

    private function consultationClearanceParentTypes(): \Illuminate\Database\Eloquent\Collection
    {
        return MarClearanceType::query()->where('is_active', true)
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'name']);
    }

    // 3. GET STUDENT INFO
    public function getStudent(Request $request, PuptasWebhookService $puptasWebhookService)
    {
        $lookupScope = strtolower(trim((string) $request->input('lookup_scope', '')));
        if (in_array($lookupScope, ['employee_local', 'clinic_local'], true)) {
            abort_unless(optional($request->user())->canAccessPermission('walkin.employee_lookup'), 403);
        }

        $lookup = trim((string) $request->student_id);
        $lookupName = trim((string) $request->student_name);
        $previewOnly = $request->boolean('preview_only');
        $intakeTarget = strtolower(trim((string) $request->query('intake_target', 'consultation')));
        $lookupScope = strtolower(trim((string) $request->query('lookup_scope', 'default')));
        $isEmployeeLookupScope = in_array($lookupScope, ['employee_local', 'clinic_local'], true);
        if ($lookup !== '' && Str::startsWith(strtoupper($lookup), 'CLN')) {
            return response()->json([
                'status' => 'not_found',
                'message' => 'Use the official employee/student number or applicant reference assigned to the account.',
            ], 422);
        }

        $student = $isEmployeeLookupScope ? null : $this->findUserByIdentifier($lookup);
        $normalizedLookup = strtoupper($lookup);
        $isLocalSisReference = $student && (
            strtoupper(trim((string) $student->sis_reference_number)) === $normalizedLookup
            || strtoupper(trim((string) optional($student->healthProfile)->sis_reference_number)) === $normalizedLookup
        );
        $lookupMessage = $isEmployeeLookupScope
            ? 'No employee or student record matched that ID number in local records.'
            : 'No patient matched that student number in local records or PUPTAS.';
        $lookupStatus = null;

        if ($isLocalSisReference) {
            $lookupStatus = 'local_sis_reference';
            $lookupMessage = 'Local SIS reference found in clinic records.';
        }

        if ($isEmployeeLookupScope && $lookup !== '') {
            $student = $this->findUserByEmployeeIdNumber($lookup) ?: $student;
            if ($student) {
                $lookupStatus = 'local_employee_id';
                $lookupMessage = 'Employee or student ID number found in local records.';
            } else {
                $adminHub = $this->findAdminHubByEmployeeLookup($lookup);
                if ($adminHub) {
                    $student = $this->resolveLocalUserFromAdminHub($adminHub);
                    if ($student) {
                        $lookupStatus = 'local_admin_hub';
                        $lookupMessage = 'Employee record found in Admin Hub.';
                    }
                }

                if (!$student) {
                    $student = $this->findUserByDependentIdNumber($lookup);
                    if ($student) {
                        $lookupStatus = 'local_dependent_id';
                        $lookupMessage = 'Dependent ID number found in local records.';
                    }
                }
            }
        } elseif (
            $lookup !== ''
            && (
                !$student
                || ($previewOnly && !$isLocalSisReference && !$this->looksLikeUuid($lookup))
            )
        ) {
            $lookupResult = $puptasWebhookService->fetchApplicantByReferenceNumberDetailed($lookup);
            $lookupStatus = $lookupResult['status'] ?? null;
            $lookupMessage = trim((string) ($lookupResult['message'] ?? '')) ?: $lookupMessage;
            $applicant = $lookupResult['data'] ?? null;

            if (is_array($applicant)) {
                // Keep a synchronized local identity snapshot after a confirmed
                // PUPTAS response. The medical endpoint may stop listing an
                // applicant after their workflow status changes.
                $student = $this->resolveLocalUserFromApplicant($applicant, true, $lookup);
                if (!$student) {
                    $lookupStatus = 'inactive_account';
                    $lookupMessage = 'This patient account is inactive and is unavailable in clinic records.';
                }
            } elseif (!$student) {
                // Transferees may not exist in PUPTAS. Search the clinic's
                // local SIS reference fields before treating the lookup as missing.
                $student = $this->findUserByLocalSisReference($lookup);

                if ($student) {
                    $lookupStatus = 'local_sis_reference';
                    $lookupMessage = 'Local SIS reference found in clinic records.';
                } else {
                    $localProfile = $this->findHealthProfileByReference($lookup);
                    if ($localProfile) {
                        $student = $this->ensureLocalUserFromHealthProfile($localProfile, $lookup);
                        $lookupStatus = 'local_health_profile';
                        $lookupMessage = 'Local health profile found. PUPTAS sync will still depend on a valid Admission reference.';
                    }
                }
            } elseif ($lookupStatus && (int) $lookupStatus !== 200) {
                $localProfile = $this->findHealthProfileByReference($lookup);
                if ($localProfile) {
                    $lookupStatus = 'local_health_profile';
                    $lookupMessage = 'Local health profile found. PUPTAS sync will still depend on a valid Admission reference.';
                }
            }

            if (!$student && !is_array($applicant)) {
                $lookupMessage = ($lookupResult['outcome'] ?? null) === 'not_found'
                    ? 'No applicant or transferee record was found in PUPTAS or local SIS records.'
                    : 'No matching local SIS record was found, and PUPTAS verification is unavailable. Please try again later.';
            }

            // Log the reference lookup attempt
            if (is_array($applicant) && $student) {
                // Successful lookup
                $applicantName = $applicant['full_name'] ?? $applicant['name'] ?? '';
                if (!$applicantName && isset($applicant['first_name'])) {
                    $applicantName = $applicant['first_name'];
                    if (isset($applicant['last_name'])) {
                        $applicantName .= ' ' . $applicant['last_name'];
                    }
                }
                $this->logReferenceLookup($request, $lookup, true, $applicantName, null, [
                    'local_user_id' => $student->id,
                    'local_email' => $student->email,
                    'source' => 'puptas',
                ]);
            } elseif ($student && in_array($lookupStatus, ['local_sis_reference', 'local_health_profile'], true)) {
                $this->logReferenceLookup($request, $lookup, true, $student->name, null, [
                    'local_user_id' => $student->id,
                    'local_email' => $student->email,
                    'source' => $lookupStatus,
                    'puptas_lookup_status' => $lookupResult['status'] ?? null,
                ]);
            } elseif (!$student && !is_array($applicant) && $lookupResult['success'] === false) {
                // Failed lookup with error
                $this->logReferenceLookup($request, $lookup, false, null, $lookupMessage);
            }
        }

        if (!$student && $lookup === '' && $lookupName !== '') {
            $student = $this->findUniqueUserByName($lookupName);
            if (!$student) {
                $lookupMessage = 'No unique patient matched that name in local records yet.';
            }
        }

        if ($student) {
            $student->loadMissing('healthProfile', 'dependentProfile');
            $resolvedName = trim((string) ($student->name ?: trim(($student->first_name ?? '') . ' ' . ($student->last_name ?? ''))));
            $healthProfile = null;
            if ($lookup !== '') {
                $matchedHealthProfile = $this->findHealthProfileByReference($lookup);
                if ($matchedHealthProfile && $this->healthProfileMatchesResolvedApplicant($matchedHealthProfile, $student)) {
                    $healthProfile = $matchedHealthProfile;
                    if ($matchedHealthProfile->user && (int) $matchedHealthProfile->user_id !== (int) $student->id) {
                        $student = $matchedHealthProfile->user;
                        $student->loadMissing('dependentProfile');
                    }
                    $student->setRelation('healthProfile', $matchedHealthProfile);
                }
            }
            $healthProfile = $healthProfile
                ?: ($student->relationLoaded('healthProfile') ? $student->healthProfile : null)
                ?: HealthProfile::where('user_id', $student->id)->latest()->first();
            if ($healthProfile) {
                $student->setRelation('healthProfile', $healthProfile);
            }
            $hasCompletedHealthForm = $this->hasCompletedHealthForm($healthProfile, $student);
            $isGuestAssistedIntake = $isEmployeeLookupScope
                && $this->isGuestHealthProfileUser($student)
                && !$student->dependentProfile
                && $student->clinicAccountTypeKey() !== 'dependent';
            $dependentProfile = $isEmployeeLookupScope && !$isGuestAssistedIntake && $this->isDependentHealthProfileUser($student)
                ? $student->dependentProfile
                : null;
            $employeeProfile = $isEmployeeLookupScope
                ? EmployeeHealthProfile::where('user_id', $student->id)->latest()->first()
                : null;
            $isEmployeeLinkedDependent = $isEmployeeLookupScope
                && $student->clinicAccountTypeKey() === 'dependent';
            $recordType = $isGuestAssistedIntake
                ? 'guest'
                : ($isEmployeeLookupScope && ($dependentProfile || $isEmployeeLinkedDependent)
                    ? 'dependent'
                    : ($isEmployeeLookupScope && $this->isStudentOjtHealthProfileUser($student)
                        ? 'student'
                        : ($isEmployeeLookupScope ? 'employee' : 'applicant')));
            if ($isEmployeeLookupScope) {
                $hasCompletedHealthForm = $this->hasSubmittedClinicHealthForm(
                    in_array($recordType, ['employee', 'dependent'], true) ? $employeeProfile : $healthProfile
                );
            }
            $resolvedReferenceNumber = trim((string) (
                ($lookup !== '' && !$this->looksLikeUuid($lookup) ? $lookup : null)
                ?: $student->reference_number
                ?: optional($healthProfile)->reference_number
            ));
            $resolvedCourse = trim((string) (
                optional($healthProfile)->course_college
                ?: ($student->course ?? $student->course_college ?? '')
            ));
            $resolvedYear = trim((string) ($student->year ?? ''));
            $resolvedSection = trim((string) ($student->section ?? ''));
            $resolvedDob = (string) ($employeeProfile?->birthday ?: (!empty($student->DOB)
                ? $student->DOB
                : ($dependentProfile?->birthday ?? '')));
            $resolvedEmail = trim((string) ($student->email ?? ''));
            $resolvedBirthday = trim((string) (optional($healthProfile)->birthday ?: ($employeeProfile?->birthday ?: ($dependentProfile?->birthday ?: $resolvedDob))));
            $resolvedAge = optional($healthProfile)->age ?? $employeeProfile?->age ?? $dependentProfile?->age;
            if (($resolvedAge === null || $resolvedAge === '') && $resolvedBirthday !== '') {
                try {
                    $resolvedAge = \Carbon\Carbon::parse($resolvedBirthday)->age;
                } catch (\Throwable $exception) {
                    $resolvedAge = null;
                }
            }
            $resolvedHeight = trim((string) (optional($healthProfile)->height ?: ($employeeProfile?->height ?: ($student->height ?? ''))));
            $resolvedWeight = trim((string) (optional($healthProfile)->weight ?: ($employeeProfile?->weight ?: ($student->weight ?? ''))));
            $resolvedSex = trim((string) (optional($healthProfile)->sex ?: ($employeeProfile?->sex ?: ($dependentProfile?->sex ?: ($student->gender ?? '')))));
            $resolvedCivilStatus = trim((string) (optional($healthProfile)->civil_status ?: ($employeeProfile?->civil_status ?: $dependentProfile?->civil_status)));
            $resolvedContactNumber = trim((string) (
                optional($healthProfile)->cellphone
                ?: optional($healthProfile)->landline
                ?: $employeeProfile?->contact_no
                ?: $dependentProfile?->contact_no
                ?: $dependentProfile?->landline
                ?: ($student->contact_no ?? '')
            ));
            $walkinLookupIdentifier = (string) (
                ($recordType === 'dependent' ? ($employeeProfile?->id_number ?: $dependentProfile?->id_number) : null)
                ?: ($isEmployeeLookupScope ? ($student->employee_number ?: $student->student_number) : $student->student_number)
                ?: $resolvedReferenceNumber
                ?: $student->student_id
                ?: $student->id
            );
            $walkinRoutePrefix = Str::startsWith((string) optional($request->route())->getName(), 'assistant.')
                ? '/assistant'
                : '/admin';
            $rawClearanceStatus = trim((string) (
                in_array($recordType, ['employee', 'dependent'], true) ? ($employeeProfile?->clearance_status ?: optional($healthProfile)->clearance_status) : optional($healthProfile)->clearance_status
            ));
            $medicalCertificateResult = trim((string) optional($healthProfile)->med_cert_findings);
            $medicalCertificateDetails = \Schema::hasColumn('health_profiles', 'med_cert_findings_details')
                ? trim((string) optional($healthProfile)->med_cert_findings_details)
                : '';
            $xrayResult = trim((string) optional($healthProfile)->xray_findings);
            $xrayDetails = \Schema::hasColumn('health_profiles', 'xray_findings_details')
                ? trim((string) optional($healthProfile)->xray_findings_details)
                : '';
            $medicalConditionSummary = $this->healthProfileConditionSummary($healthProfile);
            $resolvedClinicStatus = match (true) {
                in_array($rawClearanceStatus, ['Issued', 'Fully Cleared'], true) => 'Fully Cleared',
                $rawClearanceStatus === 'Pending/Conditional' => 'Pending Compliance / Conditional',
                in_array($rawClearanceStatus, ['Pending', 'For Verification'], true) => 'Pending Verification',
                $rawClearanceStatus !== '' => $rawClearanceStatus,
                default => 'Awaiting Uploads',
            };
            $applicantPhotoUrl = $recordType === 'applicant' && filled(optional($healthProfile)->student_photo)
                ? route($this->walkinRouteName($request, 'applicant-photo'), ['healthProfile' => $healthProfile->id])
                : null;
            $approvalDateSource = in_array($recordType, ['employee', 'dependent'], true)
                ? (optional($employeeProfile)->verified_at ?: optional($employeeProfile)->certified_at)
                : optional($healthProfile)->verified_at;
            $resolvedApprovedAt = $approvalDateSource
                ? \Carbon\Carbon::parse($approvalDateSource)->format('M d, Y, g:i A')
                : null;

            if ($previewOnly) {
                return response()->json([
                    'status' => 'preview',
                    'reference_number' => $resolvedReferenceNumber,
                    'student_number' => $student->student_number ?: '',
                    'student_id' => $student->student_id ?: '',
                    'dependent_id_number' => $employeeProfile?->id_number ?: $dependentProfile?->id_number ?: '',
                    'student_name' => $resolvedName,
                    'applicant_photo_url' => $applicantPhotoUrl,
                    'course' => $resolvedCourse,
                    'year' => $resolvedYear,
                    'section' => $resolvedSection,
                    'dob' => $resolvedDob,
                    'email' => $resolvedEmail,
                    'age' => $resolvedAge,
                    'height' => $resolvedHeight,
                    'weight' => $resolvedWeight,
                    'sex' => $resolvedSex,
                    'civil_status' => $resolvedCivilStatus,
                    'contact_number' => $resolvedContactNumber,
                    'clinic_status' => $resolvedClinicStatus,
                    'applicant_status' => $resolvedClinicStatus,
                    'applicant_type' => strtolower(trim((string) (
                        $student->applicant_type
                        ?: data_get($applicant ?? [], 'applicant_type')
                        ?: data_get($applicant ?? [], 'application.applicant_type')
                        ?: data_get($applicant ?? [], 'user.applicant_type')
                    ))),
                    'clearance_status' => $rawClearanceStatus,
                    'approved_at' => $resolvedApprovedAt,
                    'approved' => in_array($resolvedClinicStatus, ['Fully Cleared'], true),
                    'health_profile_id' => optional($healthProfile)->id,
                    'review_timing_record_type' => in_array($recordType, ['employee', 'dependent'], true) ? 'employee' : 'student',
                    'review_timing_profile_id' => optional(in_array($recordType, ['employee', 'dependent'], true) ? $employeeProfile : $healthProfile)->id,
                    'has_completed_health_form' => $hasCompletedHealthForm,
                    'has_reviewable_health_form' => $isEmployeeLookupScope && (bool) $this->reviewableClinicSubmission(in_array($recordType, ['employee', 'dependent'], true) ? $employeeProfile : $healthProfile),
                    'health_form_preview' => $isEmployeeLookupScope ? $this->clinicHealthFormPreview(in_array($recordType, ['employee', 'dependent'], true) ? $employeeProfile : $healthProfile) : null,
                    'medical_assessment_upload' => optional($healthProfile)->medical_assessment_upload,
                    'medical_certificate_result' => $medicalCertificateResult,
                    'medical_certificate_findings_details' => $medicalCertificateDetails,
                    'xray_result' => $xrayResult,
                    'xray_findings_details' => $xrayDetails,
                    'has_medical_condition' => $medicalConditionSummary['has_condition'],
                    'medical_condition_summary' => $medicalConditionSummary['items'],
                    'health_form_information' => $recordType === 'employee'
                        ? $this->employeeHealthProfileInformationPayload($employeeProfile, $student)
                        : $this->healthProfileInformationPayload($healthProfile, $student),
                    'assessment_review' => $this->healthProfileAssessmentReview($healthProfile),
                    'student_assessment_draft_data' => ($healthProfile?->final_review_draft_data['lookup_scope'] ?? null) === 'student_local' ? $healthProfile->final_review_draft_data : [],
                    'applicant_final_review_draft_data' => ($healthProfile?->final_review_draft_data['lookup_scope'] ?? null) === 'student_local' ? [] : ($healthProfile?->final_review_draft_data ?: []),
                    'employee_draft_data' => $employeeProfile?->draft_data ?: [],
                    'dependent_assessment_data' => $recordType === 'dependent' ? $this->dependentAssessmentPayload($employeeProfile) : [],
                    'documents' => $this->healthProfileDocuments($request, $healthProfile),
                    'name_matches' => $lookupName !== '' ? $this->namesRoughlyMatch($lookupName, $student) : null,
                    'lookup_status' => $lookupStatus,
                    'record_type' => $recordType,
                    'lookup_source' => in_array($lookupStatus, ['local_health_profile', 'local_sis_reference', 'local_employee_reference', 'local_clinic_reference', 'local_dependent_id'], true)
                        ? $lookupStatus
                        : ($recordType === 'student' ? 'local_student_id' : ($recordType === 'dependent' ? 'local_dependent_id' : 'puptas_or_local_user')),
                    'sync_warning' => $lookupStatus === 'local_health_profile'
                        ? 'Local health profile found. PUPTAS sync will only succeed if this saved reference matches the Admission System.'
                        : null,
                    'redirect_url' => url($walkinRoutePrefix . '/walkin/form/' . rawurlencode($walkinLookupIdentifier) . '?source=walkin'),
                ]);
            }

            if (!$this->namesRoughlyMatch($lookupName, $student)) {
                return response()->json([
                    'status' => 'name_mismatch',
                    'lookup_status' => $lookupStatus,
                    'message' => 'The Patient ID Number matched a record, but the extracted name does not match our saved name yet.',
                    'candidate' => [
                        'student_number' => $walkinLookupIdentifier,
                        'name' => $resolvedName,
                    ],
                ]);
            }

            return response()->json([
                'status' => 'found',
                'reference_number' => $resolvedReferenceNumber,
                'student_number' => $student->student_number ?: '',
                'student_id' => $student->student_id ?: '',
                'dependent_id_number' => $employeeProfile?->id_number ?: $dependentProfile?->id_number ?: '',
                'student_name' => $resolvedName,
                'applicant_photo_url' => $applicantPhotoUrl,
                'course' => $resolvedCourse,
                'year' => $resolvedYear,
                'section' => $resolvedSection,
                'dob' => $resolvedDob,
                'email' => $resolvedEmail,
                'age' => $resolvedAge,
                'height' => $resolvedHeight,
                'weight' => $resolvedWeight,
                'sex' => $resolvedSex,
                'civil_status' => $resolvedCivilStatus,
                'contact_number' => $resolvedContactNumber,
                'clinic_status' => $resolvedClinicStatus,
                'applicant_status' => $resolvedClinicStatus,
                'applicant_type' => strtolower(trim((string) (
                    $student->applicant_type
                    ?: data_get($applicant ?? [], 'applicant_type')
                    ?: data_get($applicant ?? [], 'application.applicant_type')
                    ?: data_get($applicant ?? [], 'user.applicant_type')
                ))),
                'clearance_status' => $rawClearanceStatus,
                'approved_at' => $resolvedApprovedAt,
                'approved' => in_array($resolvedClinicStatus, ['Fully Cleared'], true),
                'health_profile_id' => optional($healthProfile)->id,
                'review_timing_record_type' => in_array($recordType, ['employee', 'dependent'], true) ? 'employee' : 'student',
                'review_timing_profile_id' => optional(in_array($recordType, ['employee', 'dependent'], true) ? $employeeProfile : $healthProfile)->id,
                'has_completed_health_form' => $hasCompletedHealthForm,
                'has_reviewable_health_form' => $isEmployeeLookupScope && (bool) $this->reviewableClinicSubmission(in_array($recordType, ['employee', 'dependent'], true) ? $employeeProfile : $healthProfile),
                'health_form_preview' => $isEmployeeLookupScope ? $this->clinicHealthFormPreview(in_array($recordType, ['employee', 'dependent'], true) ? $employeeProfile : $healthProfile) : null,
                'medical_assessment_upload' => optional($healthProfile)->medical_assessment_upload,
                'medical_certificate_result' => $medicalCertificateResult,
                'medical_certificate_findings_details' => $medicalCertificateDetails,
                'xray_result' => $xrayResult,
                'xray_findings_details' => $xrayDetails,
                'has_medical_condition' => $medicalConditionSummary['has_condition'],
                'medical_condition_summary' => $medicalConditionSummary['items'],
                'health_form_information' => $recordType === 'employee'
                    ? $this->employeeHealthProfileInformationPayload($employeeProfile, $student)
                    : $this->healthProfileInformationPayload($healthProfile, $student),
                'assessment_review' => $this->healthProfileAssessmentReview($healthProfile),
                'student_assessment_draft_data' => ($healthProfile?->final_review_draft_data['lookup_scope'] ?? null) === 'student_local' ? $healthProfile->final_review_draft_data : [],
                'applicant_final_review_draft_data' => ($healthProfile?->final_review_draft_data['lookup_scope'] ?? null) === 'student_local' ? [] : ($healthProfile?->final_review_draft_data ?: []),
                'employee_draft_data' => $employeeProfile?->draft_data ?: [],
                'dependent_assessment_data' => $recordType === 'dependent' ? $this->dependentAssessmentPayload($employeeProfile) : [],
                'documents' => $this->healthProfileDocuments($request, $healthProfile),
                'lookup_status' => $lookupStatus,
                'record_type' => $recordType,
                'lookup_source' => in_array($lookupStatus, ['local_health_profile', 'local_sis_reference', 'local_employee_reference', 'local_clinic_reference', 'local_dependent_id'], true)
                    ? $lookupStatus
                    : ($recordType === 'student' ? 'local_student_id' : ($recordType === 'dependent' ? 'local_dependent_id' : 'puptas_or_local_user')),
                'sync_warning' => $lookupStatus === 'local_health_profile'
                    ? 'Local health profile found. PUPTAS sync will only succeed if this saved reference matches the Admission System.'
                    : null,
                'redirect_url' => $intakeTarget === 'assessment'
                    ? (function () use ($student) {
                        $profile = HealthProfile::firstOrCreate(
                            ['user_id' => $student->id],
                            [
                                'student_id' => (string) ($student->student_id ?? ''),
                                'student_number' => (string) ($student->student_number ?? ''),
                                'reference_number' => (string) ($student->reference_number ?? ''),
                                'course_college' => (string) ($student->course ?? ''),
                                'birthday' => (string) ($student->DOB ?? ''),
                                'sex' => (string) ($student->gender ?? ''),
                                'clearance_status' => 'Pending',
                            ]
                        );

                        $profileNeedsSave = false;
                        if (empty($profile->student_number) && !empty($student->student_number)) {
                            $profile->student_number = (string) $student->student_number;
                            $profileNeedsSave = true;
                        }
                        if (empty($profile->reference_number) && !empty($student->reference_number)) {
                            $profile->reference_number = (string) $student->reference_number;
                            $profileNeedsSave = true;
                        }
                        if (empty($profile->student_id) && !empty($student->student_id)) {
                            $profile->student_id = (string) $student->student_id;
                            $profileNeedsSave = true;
                        }
                        if ($profileNeedsSave) {
                            $profile->save();
                        }

                        return route('admin.show_health', $profile->id);
                    })()
                    : route($this->walkinRouteName($request, 'form'), [
                        'student_id' => $walkinLookupIdentifier,
                        'source' => 'walkin'
                    ])
            ]);
        }

        return response()->json([
            'status' => 'not_found',
            'scanned_barcode' => $lookup,
            'lookup_status' => $lookupStatus,
            'message' => $lookupMessage,
        ]);
    }

    public function showApplicantHealthForm(Request $request, HealthProfile $healthProfile)
    {
        $healthProfile->loadMissing('user');
        abort_unless($healthProfile->user, 404);

        $submission = HealthFormSubmission::query()
            ->where(function ($query) use ($healthProfile) {
                $query->where('health_profile_id', $healthProfile->id)
                    ->orWhere('user_id', $healthProfile->user_id);
            })
            ->whereNotNull('pdf_path')
            ->whereIn('status', [
                HealthFormSubmission::STATUS_SUBMITTED,
                HealthFormSubmission::STATUS_APPROVED,
                HealthFormSubmission::STATUS_NEEDS_CORRECTION,
            ])
            ->latest('submitted_at')
            ->latest('id')
            ->first();

        $snapshotPath = ltrim((string) ($submission?->pdf_path ?? ''), '/');
        $snapshotPath = preg_replace('#^(?:public/)?storage/#', '', $snapshotPath) ?? $snapshotPath;
        if ($snapshotPath !== '' && $this->healthFiles()->exists($snapshotPath)) {
            return $this->healthFiles()->fileResponse($snapshotPath, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . str_replace('"', '', basename($snapshotPath)) . '"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
            ]);
        }

        $pdf = Pdf::loadView('student.print_health_form', [
            'profile' => $healthProfile,
            'adminViewer' => true,
            'pdfMode' => true,
            'healthFormIdentity' => [],
            'healthFormSubmittedAt' => $submission?->submitted_at
                ?: $healthProfile->resubmitted_at
                ?: $healthProfile->created_at,
        ])->setPaper([0, 0, 612, 936]);

        $identifier = trim((string) (
            $healthProfile->reference_number
            ?: $healthProfile->student_number
            ?: $healthProfile->student_id
            ?: $healthProfile->user?->student_number
            ?: $healthProfile->user?->student_id
            ?: $healthProfile->id
        ));
        $fileName = 'health-information-form-' . (preg_replace('/[^A-Za-z0-9\-_]+/', '-', $identifier) ?: $healthProfile->id) . '.pdf';

        return $pdf->stream($fileName, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function verifyStudentIdWithAi(Request $request)
    {
        if (!config('services.ai.external_processing_enabled', false)) {
            return response()->json([
                'status' => 'external_processing_disabled',
                'message' => 'AI ID scanning is disabled. Please enter the ID details manually.',
            ], 503);
        }

        $request->validate([
            'image_data' => 'required|string|max:6000000',
        ]);

        $imageData = trim((string) $request->input('image_data'));
        if (!preg_match('/\Adata:image\/(jpeg|png);base64,([A-Za-z0-9+\/]+={0,2})\z/i', $imageData, $imageMatches)) {
            return response()->json([
                'status' => 'invalid_image',
                'message' => 'The captured ID image is invalid. Please capture the card again.',
            ], 422);
        }

        $imageBinary = base64_decode($imageMatches[2], true);
        $imageInfo = is_string($imageBinary) ? @getimagesizefromstring($imageBinary) : false;
        $declaredMime = 'image/' . strtolower($imageMatches[1]);
        if (
            !is_string($imageBinary)
            || $imageBinary === ''
            || strlen($imageBinary) > 4500000
            || !$imageInfo
            || !in_array($imageInfo['mime'] ?? '', ['image/jpeg', 'image/png'], true)
            || ($imageInfo['mime'] ?? '') !== $declaredMime
            || (int) ($imageInfo[0] ?? 0) > 8192
            || (int) ($imageInfo[1] ?? 0) > 8192
        ) {
            return response()->json([
                'status' => 'invalid_image',
                'message' => 'The captured ID image is invalid or too large. Please capture the card again.',
            ], 422);
        }

        $apiKey = trim((string) config('services.openai.api_key'));
        if ($apiKey === '') {
            return response()->json([
                'status' => 'unavailable',
                'message' => 'AI verification is not configured yet. Please add OPENAI_API_KEY first.',
            ], 422);
        }

        $model = trim((string) config('services.openai.model', ''));
        if ($model === '') {
            $model = 'gpt-4.1-mini';
        }

$prompt = <<<'PROMPT'
You are reading a school ID card for clinic intake.
Your top priority is extracting the Patient ID Number correctly.
Return strict JSON with these keys:
student_number, first_name, surname, full_name, confidence_note

Rules:
- Put the Patient ID Number in the student_number JSON key for compatibility.
- Focus on the Patient ID Number first. It is the most important field.
- A Patient ID Number may look like: 2025-00523-TG-0, 2026-000-000, or another saved local clinic ID.
- Preserve hyphens in the Patient ID Number.
- If the Patient ID Number is readable but the name is unclear, return the Patient ID Number and leave the name fields empty.
- Only fill first_name, surname, and full_name when they are clearly readable from the card.
- confidence_note should be a short plain-English note focused on how reliable the Patient ID Number extraction is.
- Return JSON only. No markdown fence. No explanation.
PROMPT;

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->timeout(30)
                ->post('https://api.openai.com/v1/responses', [
                    'model' => $model,
                    'input' => [[
                        'role' => 'user',
                        'content' => [
                            ['type' => 'input_text', 'text' => $prompt],
                            ['type' => 'input_image', 'image_url' => $imageData, 'detail' => 'high'],
                        ],
                    ]],
                ]);

            if (!$response->successful()) {
                return response()->json([
                    'status' => 'api_error',
                    'message' => 'AI verification could not finish right now.',
                    'details' => $response->json() ?: $response->body(),
                ], $response->status());
            }

            $payload = $response->json() ?: [];
            $text = $this->extractOpenAiOutputText($payload);
            $decoded = $this->decodeAiVerificationText($text);

            if (!$decoded) {
                Log::warning('AI ID verification returned non-JSON text.', [
                    'response_length' => strlen($text),
                ]);

                return response()->json([
                    'status' => 'parse_error',
                    'message' => 'AI verification returned an unreadable response. Please try again.',
                ], 422);
            }

            return response()->json([
                'status' => 'success',
                'student_number' => $decoded['student_number'],
                'student_name' => trim($decoded['full_name'] !== '' ? $decoded['full_name'] : trim($decoded['first_name'] . ' ' . $decoded['surname'])),
                'first_name' => $decoded['first_name'],
                'surname' => $decoded['surname'],
                'confidence_note' => $decoded['confidence_note'],
            ]);
        } catch (\Throwable $exception) {
            Log::error('AI ID verification failed.', [
                ...SensitiveLogRedactor::exceptionContext($exception),
            ]);

            return response()->json([
                'status' => 'server_error',
                'message' => 'AI verification failed. Please try again or use manual confirmation.',
            ], 500);
        }
    }

    // 4. REGISTER STUDENT
    public function registerStudent(Request $request)
    {
        $request->validate([
            'student_number' => 'required',
            'first_name' => 'required',
            'middle_name' => 'nullable|string|max:255',
            'last_name'  => 'required',
            'suffix_name' => 'nullable|string|max:50',
            'email'      => 'required|email',
            'password'   => 'nullable|min:6',
            'user_role'  => 'required',
            'dob'        => 'nullable|date',
            'gender'     => 'nullable|string|max:50',
            'contact_no' => 'nullable|string|max:20',
        ]);

        $email = trim((string) $request->email);
        $password = trim((string) $request->password);

        $studentNumber = trim((string) $request->student_number);

        $existingUser = User::query()
                            ->where(function ($query) use ($studentNumber) {
                                if (\Schema::hasColumn('users', 'student_number')) {
                                    $query->orWhere('student_number', $studentNumber);
                                }

                                $query->orWhere('student_id', $studentNumber);
                            })
                            ->when($email !== '', function ($query) use ($email) {
                                $query->orWhere('email', $email);
                            })
                            ->first();

        if ($existingUser) {
            return response()->json([
                'success' => false,
                'message' => 'This account already exists.',
                'redirect_url' => route($this->walkinRouteName($request, 'form'), ['student_id' => $existingUser->student_number ?: $existingUser->student_id])
            ], 409);
        }

        if ($password === '') {
            $password = Str::random(12);
        }

        $userData = [
            'student_id' => $this->resolveUniqueStudentId('assisted-' . Str::slug($studentNumber, '-')),
            'student_number' => $studentNumber,
            'first_name' => $request->first_name,
            'middle_name' => $request->input('middle_name'),
            'last_name'  => $request->last_name,
            'name'       => trim(implode(' ', array_filter([
                $request->first_name,
                $request->input('middle_name'),
                $request->last_name,
                $request->input('suffix_name'),
            ]))),
            'email'      => $email,
            'password'   => Hash::make($password),
            'user_role'  => $request->user_role, 
            'barcode'    => $request->barcode,
            'DOB'        => $request->input('dob'),
            'gender'     => $request->input('gender'),
            'contact_no' => $request->input('contact_no'),
        ];

        if (\Schema::hasColumn('users', 'suffix_name')) {
            $userData['suffix_name'] = $request->input('suffix_name');
        }

        $user = User::create($userData);

        return response()->json([
            'success' => true,
            'message' => 'Student registered successfully!',
            'redirect_url' => route($this->walkinRouteName($request, 'form'), ['student_id' => $user->student_number ?: $user->student_id])
        ]);
    }

    // 5. FINAL STORE
    public function store(Request $request)
    {
        $staffMayConsultWithoutDoctor = (bool) (auth()->user()?->allow_consultation_without_doctor ?? false);
        $workflow = app(\App\Services\ClinicWorkflowService::class);
        if (!$workflow->doctorIsAvailable()
            && (!$staffMayConsultWithoutDoctor || $workflow->activeClosure() !== null)) {
            return redirect()->back()->withInput()->with(
                'error',
                'This consultation cannot be finalized while the doctor is marked out. Please continue when the doctor is available.'
            );
        }

        $isDocumentService = strcasecmp(trim((string) $request->input('service')), 'Clinic Document Services') === 0;
        if ($isDocumentService) {
            $request->merge(array_fill_keys([
                'condition_id', 'height', 'weight', 'temp', 'bp', 'pulse_rate',
                'respiratory_rate', 'covid_status', 'covid_positive_date',
                'referral_details', 'laboratory_imaging_type', 'laboratory_imaging_request',
            ], null) + [
                'referral_type' => 'none',
                'item_id' => [],
                'issued_quantity' => [],
                'supplies_active' => false,
                'supply_item_id' => [],
                'supply_quantity' => [],
            ]);
        }

        // Measurements are optional for every consultation service. Blank means not recorded.
        \App\Support\HeightMeasurement::normalizeRequest($request);
        foreach (['height', 'weight', 'temp', 'bp', 'pulse_rate', 'respiratory_rate'] as $vitalField) {
            $value = $request->input($vitalField);
            if ($value === null || (is_string($value) && trim($value) === '')) {
                $request->merge([$vitalField => null]);
            }
        }

        // Accept the previous single-medicine payload while the form now submits arrays.
        foreach (['item_id', 'issued_quantity'] as $medicineField) {
            $value = $request->input($medicineField);
            if ($value !== null && !is_array($value)) {
                $request->merge([$medicineField => [$value]]);
            }
        }

        $clearanceSubcategoryCodes = MarClearanceSubcategory::query()
            ->whereHas('clearanceType', fn ($query) => $query->where('is_active', true)->whereNull('mar_clearance_types.deleted_at'))
            ->whereHas('sources', fn ($query) => $query->where(
                'source',
                MarClearanceSubcategorySource::CONSULTATION
            ))
            ->pluck('code')
            ->all();
        $clearanceTypeCodes = MarClearanceType::query()
            ->where('is_active', true)
            ->where('allow_direct_use', true)
            ->whereHas('sources', fn ($query) => $query->where(
                'source',
                MarClearanceSubcategorySource::CONSULTATION
            ))
            ->pluck('code')
            ->all();
        $excusedLetterCodes = array_merge(
            MarClearanceSubcategory::query()
                ->whereRaw('LOWER(TRIM(name)) = ?', ['excused letter'])
                ->whereIn('code', $clearanceSubcategoryCodes)
                ->pluck('code')
                ->all(),
            MarClearanceType::query()
                ->whereRaw('LOWER(TRIM(name)) = ?', ['excused letter'])
                ->whereIn('code', $clearanceTypeCodes)
                ->pluck('code')
                ->all()
        );
        $requiresCertificateDetails = in_array(
            trim((string) $request->input('certificate_type')),
            $excusedLetterCodes,
            true
        );
        $referralCodes = ClinicServiceOption::query()
            ->forGroup(ClinicServiceOption::GROUP_REFERRAL)
            ->active()
            ->pluck('code')
            ->all();

        $request->validate([
            'student_number' => 'required',
            'service'      => 'required',
            'remarks'      => 'required',
            'condition_id' => [$isDocumentService ? 'nullable' : 'required', 'exists:medical_conditions,id'],
            'dob'          => 'nullable|date',
            'height'       => ['nullable', 'numeric', 'min:1', 'max:10'],
            'weight'       => ['nullable', 'numeric', 'min:1', 'max:1100'],
            'temp'         => ['nullable', 'numeric', 'min:30', 'max:45'],
            'bp'           => ['nullable', 'string', 'max:20', 'regex:/^\d{2,3}\s*\/\s*\d{2,3}$/'],
            'pulse_rate'   => ['nullable', 'integer', 'min:1', 'max:300'],
            'respiratory_rate' => ['nullable', 'integer', 'min:1', 'max:120'],
            'covid_status' => [$isDocumentService ? 'nullable' : 'required', 'in:Yes,No'],
            'covid_positive_date' => 'required_if:covid_status,Yes|nullable|date|before_or_equal:today',
            'reason_for_visit' => 'nullable|string|max:255',
            'certificate_type' => ['nullable', 'string', 'max:120', Rule::in(array_merge(
                ['none'],
                $clearanceSubcategoryCodes,
                $clearanceTypeCodes
            ))],
            'certificate_details' => [
                $requiresCertificateDetails ? 'required' : 'nullable',
                'string',
                'max:255',
            ],
            'referral_type' => ['nullable', Rule::in(array_merge(['none'], $referralCodes, ['hospital_without_nurse', 'hospital_with_nurse', 'general', 'others']))],
            'referral_details' => 'required_if:referral_type,others|nullable|string|max:500',
            'laboratory_imaging_type' => ['nullable', 'in:laboratories_imaging,others'],
            'laboratory_imaging_request' => ['required_with:laboratory_imaging_type', 'nullable', 'string', 'max:500'],
            'item_id' => 'nullable|array|max:5',
            // Empty medicine rows are allowed; duplicate selected medicines are checked below.
            'item_id.*' => 'nullable|integer|exists:items,id',
            'issued_quantity' => 'nullable|array|max:5',
            'issued_quantity.*' => 'nullable|numeric|min:0.01',
            'supplies_active' => 'nullable|boolean',
            'supply_item_id' => 'nullable|array|max:10',
            'supply_item_id.*' => ['nullable', 'integer', Rule::exists('items', 'id')->where('category', 'Supplies')],
            'supply_quantity' => 'nullable|array|max:10',
            'supply_quantity.*' => 'nullable|numeric|min:0.01',
            'consultation_started_at' => 'nullable|date_format:H:i:s',
        ]);

        $supplyLines = [];
        if ($request->boolean('supplies_active') && $request->input('service') !== 'Clinic Document Services') {
            $supplyIds = (array) $request->input('supply_item_id', []);
            $supplyQuantities = (array) $request->input('supply_quantity', []);
            $selectedSupplies = [];
            $supplyRows = max(count($supplyIds), count($supplyQuantities));

            if ($supplyRows < 1 || $supplyRows > 10) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'supply_item_id' => 'Select between one and ten supplies, or remove the Supplies Dispensing section.',
                ]);
            }

            for ($index = 0; $index < $supplyRows; $index++) {
                $supplyId = trim((string) ($supplyIds[$index] ?? ''));
                $quantity = trim((string) ($supplyQuantities[$index] ?? ''));
                if ($supplyId === '' || $quantity === '') {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'supply_item_id' => 'Select a supply and enter its quantity for every visible supply entry.',
                    ]);
                }
                if (in_array($supplyId, $selectedSupplies, true)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'supply_item_id' => 'Each supply can only be selected once per consultation.',
                    ]);
                }
                $selectedSupplies[] = $supplyId;
                $supplyLines[] = [
                    'item_id' => (int) $supplyId,
                    'quantity' => (float) $quantity,
                ];
            }
        }


        $student = $this->findUserByIdentifier((string) $request->student_number);

        if (!$student) {
            return redirect()->back()->with('error', 'Student not found.');
        }

        $requestedSource = $this->normalizeConsultationSource($request->input('user_type', 'walkin'));
        $consultationSessionKey = $this->consultationStartSessionKey(
            auth()->id(),
            $student->id,
            $requestedSource
        );
        $appointmentNumberSessionKey = $this->consultationAppointmentNumberSessionKey(
            auth()->id(),
            $student->id,
            $requestedSource
        );
        $consultationStartedAt = (string) $request->session()->get($consultationSessionKey, '');
        $appointmentNumber = trim((string) $request->session()->get($appointmentNumberSessionKey, ''));

        if (!preg_match('/^\d{2}:\d{2}:\d{2}$/', $consultationStartedAt)) {
            $submittedStartedAt = (string) $request->input('consultation_started_at', '');
            $consultationStartedAt = preg_match('/^\d{2}:\d{2}:\d{2}$/', $submittedStartedAt)
                ? $submittedStartedAt
                : now()->format('H:i:s');
            $request->session()->put($consultationSessionKey, $consultationStartedAt);
        }

        $itemIds = $request->input('item_id', []);
        $issuedQuantities = $request->input('issued_quantity', []);
        $itemIds = is_array($itemIds) ? $itemIds : [$itemIds];
        $issuedQuantities = is_array($issuedQuantities) ? $issuedQuantities : [$issuedQuantities];
        $medicineLines = [];
        $selectedItemIds = [];
        $lineCount = max(count($itemIds), count($issuedQuantities));

        for ($index = 0; $index < $lineCount; $index++) {
            $itemId = trim((string) ($itemIds[$index] ?? ''));
            $rawQuantity = trim((string) ($issuedQuantities[$index] ?? ''));

            if ($itemId === '' && $rawQuantity === '') {
                continue;
            }

            if ($itemId === '') {
                return redirect()->back()->withInput()->with('error', 'Select a medicine for every quantity entered.');
            }

            $issuedQuantity = (float) $rawQuantity;
            if ($issuedQuantity <= 0) {
                return redirect()->back()->withInput()->with('error', 'Enter the quantity to issue for every selected medicine.');
            }

            if (in_array((int) $itemId, $selectedItemIds, true)) {
                return redirect()->back()->withInput()->with('error', 'Each medicine can only be selected once per consultation.');
            }

            $dispensedItem = Item::find($itemId);
            if (!$dispensedItem) {
                return redirect()->back()->withInput()->with('error', 'Selected medicine was not found in inventory.');
            }

            if ($dispensedItem->requiresDispensingConversion() && !$dispensedItem->hasDispensingSetup()) {
                return redirect()->back()->withInput()->with(
                    'error',
                    'This medicine uses a stock unit like box or bottle. Please edit the inventory item first and set the dispensing unit plus units per stock unit.'
                );
            }

            $availableDispensingQuantity = $dispensedItem->availableDispensingQuantity();
            if ($issuedQuantity - $availableDispensingQuantity > 0.00001) {
                $availableUnitLabel = $dispensedItem->hasDispensingConversion()
                    ? ($dispensedItem->dispensing_unit ?: $dispensedItem->unit)
                    : $dispensedItem->unit;

                return redirect()->back()->withInput()->with(
                    'error',
                    'Only ' . $this->formatQuantityNumber($availableDispensingQuantity) . ' ' . $availableUnitLabel . ' of ' . $dispensedItem->name . ' are currently available.'
                );
            }

            $selectedItemIds[] = (int) $itemId;
            $medicineLines[] = [
                'item_id' => (int) $itemId,
                'quantity' => $issuedQuantity,
            ];
        }

        if (count($medicineLines) > 5) {
            return redirect()->back()->withInput()->with('error', 'You can issue up to five medicines per consultation.');
        }

        $consultationResult = DB::transaction(function () use ($request, $student, $medicineLines, $supplyLines, $requestedSource, $consultationStartedAt, $appointmentNumber, $requiresCertificateDetails) {
            if ($request->filled('dob')) {
                $student->DOB = $request->input('dob');
            }
            if ($request->filled('height')) {
                $student->height = $request->input('height');
            }
            if ($request->filled('weight')) {
                $student->weight = $request->input('weight');
            }
            $student->save();

            if ($student->healthProfile) {
                if ($request->filled('dob')) {
                    $student->healthProfile->birthday = $request->input('dob');
                }
                if ($request->filled('height')) {
                    $student->healthProfile->height = (string) $request->input('height');
                }
                if ($request->filled('weight')) {
                    $student->healthProfile->weight = (string) $request->input('weight');
                }
                $student->healthProfile->save();
            }

            $isOnlineSource = $requestedSource === 'online';
            $finalSource = 'walkin';
            $patientType = Appointment::normalizeUserType($student->user_role ?? $student->user_type);
            $consultableAppointmentStatuses = ['Approved', 'Scheduled', 'Rescheduled'];
            $completedAppointment = null;

            if ($isOnlineSource) {
                $existingAppt = Appointment::where('student_id', $student->student_id)
                    ->whereIn('status', $consultableAppointmentStatuses)
                    ->whereDate('date', now()->format('Y-m-d'))
                    ->first();

                if (!$existingAppt && !empty($student->student_number)) {
                    $existingAppt = Appointment::where('student_number', $student->student_number)
                        ->whereIn('status', $consultableAppointmentStatuses)
                        ->whereDate('date', now()->format('Y-m-d'))
                        ->first();
                }

                if ($existingAppt) {
                    if (empty($existingAppt->apt_id)) {
                        $existingAppt->apt_id = $appointmentNumber ?: Appointment::generateAppointmentNumber(
                            $existingAppt->created_at ?: now(),
                            'online'
                        );
                    }
                    $existingAppt->status = 'Completed';
                    $existingAppt->service = $request->service;
                    $existingAppt->save();
                    $finalSource = 'online';
                    $completedAppointment = $existingAppt;
                }
            }

            if ($finalSource !== 'online') {
                $appointment = new Appointment();
                $walkinAppointmentNumber = $appointmentNumber;
                if ($walkinAppointmentNumber === '' || Appointment::where('apt_id', $walkinAppointmentNumber)->exists()) {
                    $walkinAppointmentNumber = Appointment::generateAppointmentNumber(now(), 'walkin');
                }
                $appointment->apt_id     = $walkinAppointmentNumber;
                $appointment->user_id    = $student->id;
                $appointment->student_id = $student->student_id;
                $appointment->student_number = $student->student_number ?? null;
                $appointment->name       = $student->name;
                $appointment->email      = $student->email; 
                $appointment->service    = $request->service;
                $appointment->reason     = $request->input('reason_for_visit');
                $appointment->status     = 'Completed';
                $appointment->date       = now()->format('Y-m-d');
                $appointment->time       = now()->format('H:i:s'); 
                $appointment->type       = 'walkin';
                $appointment->user_type  = $patientType;
                $appointment->save();
                $completedAppointment = $appointment;
            }

            // Deduct every selected medicine atomically and keep a movement per item.
            $medicineRecords = [];
            foreach ($medicineLines as $line) {
                $item = Item::query()->lockForUpdate()->find($line['item_id']);
                $issuedQuantity = (float) $line['quantity'];

                if (!$item) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'item_id' => ['One of the selected medicines could not be found.'],
                    ]);
                }

                $availableDispensingQuantity = $item->availableDispensingQuantity();
                if ($issuedQuantity - $availableDispensingQuantity > 0.00001) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'issued_quantity' => ['One of the selected medicines no longer has enough stock.'],
                    ]);
                }

                $stockDeduction = $item->convertDispensingQuantityToStockQuantity($issuedQuantity);
                $stockBefore = (float) $item->quantity;
                $stockAfter = max(0, $stockBefore - $stockDeduction);
                $item->quantity = $stockAfter;
                $item->consumed = max(0, (float) ($item->consumed ?? 0)) + $stockDeduction;
                $item->save();

                InventoryMovement::create([
                    'item_id' => $item->id,
                    'user_id' => auth()->id(),
                    'type' => 'consumed',
                    'quantity' => -1 * $stockDeduction,
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter,
                    'unit' => $item->unit ?: 'pcs',
                    'batch_number' => $item->batch_number,
                    'supplier_source' => $item->supplier_source,
                    'notes' => 'Issued during consultation.',
                ]);

                $medicineRecords[] = [
                    'item_id' => $item->id,
                    'medicine' => $item->name,
                    'quantity' => $issuedQuantity,
                ];
            }

            $firstMedicine = $medicineRecords[0] ?? null;

            // --- SAVE TO CONSULTATIONS TABLE ---
            $consultation = Consultation::create([
                'user_id'              => $student->id,
                'attending_staff_id'   => auth()->id(),
                'attending_staff_name' => auth()->user()?->name ?? auth()->user()?->email ?? 'Clinic Staff',
                'name'                 => $student->name,
                'consultation_date'    => now()->format('Y-m-d'),
                'time_in'              => $consultationStartedAt,
                'time_out'             => now()->format('H:i:s'),
                'user_role'            => $patientType,
                'user_type'            => $patientType,
                'consultation_source'  => $finalSource,
                'service'              => $request->service,
                'medical_condition_id' => $request->condition_id,
                'height'               => $request->input('height'),
                'weight'               => $request->input('weight'),
                'temperature'          => $request->temp,
                'blood_pressure'       => $request->bp,
                'pulse_rate'           => $request->input('pulse_rate'),
                'respiratory_rate'     => $request->input('respiratory_rate'),
                'covid_status'         => $request->input('covid_status'),
                'covid_positive_date'  => $request->input('covid_positive_date'),
                'reason_for_visit'     => $request->input('reason_for_visit'),
                'certificate_type'     => $request->input('certificate_type') ?: 'none',
                'certificate_details'  => $requiresCertificateDetails ? trim((string) $request->input('certificate_details')) : null,
                'referral_type'        => $request->input('referral_type') ?: 'none',
                'referral_details'     => $request->input('referral_type') === 'others' ? $request->input('referral_details') : null,
                'laboratory_imaging_type' => in_array($request->input('laboratory_imaging_type'), ['laboratories_imaging', 'others'], true)
                    ? $request->input('laboratory_imaging_type') : null,
                'laboratory_imaging_request' => in_array($request->input('laboratory_imaging_type'), ['laboratories_imaging', 'others'], true)
                    ? trim((string) $request->input('laboratory_imaging_request')) : null,
                // Keep the first line in the legacy columns for existing reports and exports.
                'medicine'             => $firstMedicine['medicine'] ?? 'None',
                'item_id'              => $firstMedicine['item_id'] ?? null,
                'medicine_quantity'    => $firstMedicine['quantity'] ?? 0,
                'comments'             => $request->remarks,
            ]);

            if ($completedAppointment) {
                $completedAppointment->consultation_id = $consultation->id;
                $completedAppointment->save();
            }

            $certificateType = trim((string) ($request->input('certificate_type') ?: 'none'));
            if ($certificateType !== 'none') {
                try {
                    app(MarClearanceIssuanceService::class)->syncApprovedConsultation(
                        $consultation,
                        $student
                    );
                } catch (\Throwable $exception) {
                    Log::warning('Consultation saved but MAR issuance could not be recorded.', [
                        'consultation_id' => $consultation->id,
                        'user_id' => $student->id,
                        'certificate_type' => $certificateType,
                        ...SensitiveLogRedactor::exceptionContext($exception),
                    ]);
                }
            }

            foreach ($medicineRecords as $medicineRecord) {
                ConsultationMedicine::create([
                    'consultation_id' => $consultation->id,
                    'item_id' => $medicineRecord['item_id'],
                    'medicine' => $medicineRecord['medicine'],
                    'quantity' => $medicineRecord['quantity'],
                ]);
            }

            foreach ($supplyLines as $line) {
                $item = Item::query()->lockForUpdate()->find($line['item_id']);
                if (!$item || $item->category !== 'Supplies' || !$item->consultation_issuable
                    || ($item->expiration_date && $item->expiration_date->lt(now()->startOfDay()))) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'supply_item_id' => ['One of the selected supplies is no longer available.'],
                    ]);
                }
                if ($item->requiresDispensingConversion() && !$item->hasDispensingSetup()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'supply_item_id' => ['Set the dispensing unit and units per stock unit for packaged supplies before issuing them.'],
                    ]);
                }
                $issuedQuantity = $line['quantity'];
                if ($issuedQuantity - $item->availableDispensingQuantity() > 0.00001) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'supply_quantity' => ['One of the selected supplies no longer has enough stock.'],
                    ]);
                }

                $stockDeduction = $item->convertDispensingQuantityToStockQuantity($issuedQuantity);
                $stockBefore = (float) $item->quantity;
                $stockAfter = max(0, $stockBefore - $stockDeduction);
                $item->quantity = $stockAfter;
                $item->consumed = max(0, (float) ($item->consumed ?? 0)) + $stockDeduction;
                $item->save();

                InventoryMovement::create([
                    'item_id' => $item->id,
                    'user_id' => auth()->id(),
                    'type' => 'consumed',
                    'reason' => 'Dispensed to Patient',
                    'quantity' => -$stockDeduction,
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter,
                    'unit' => $item->unit ?: 'pcs',
                    'batch_number' => $item->batch_number,
                    'supplier_source' => $item->supplier_source,
                    'notes' => 'Issued during consultation #' . $consultation->id . '.',
                ]);

                ConsultationSupply::create([
                    'consultation_id' => $consultation->id,
                    'item_id' => $item->id,
                    'supply' => $item->name,
                    'quantity' => $issuedQuantity,
                    'unit' => $item->hasDispensingSetup() ? $item->dispensing_unit : ($item->unit ?: 'pcs'),
                ]);
            }

            return [
                'appointment' => $completedAppointment,
                'consultation_id' => $consultation->id,
            ];
        });

        $completedAppointment = $consultationResult['appointment'] ?? null;
        $consultationId = (int) ($consultationResult['consultation_id'] ?? 0);

        $request->session()->forget($consultationSessionKey);
        $request->session()->forget($appointmentNumberSessionKey);
        ConsultationDraft::query()
            ->where('patient_user_id', $student->id)
            ->where('consultation_source', $requestedSource)
            ->delete();

        $redirect = redirect()->route($this->walkinRouteName($request, 'form'), [
            'student_id' => $student->student_number ?: $student->student_id,
            'source' => $requestedSource,
        ])->with('success', 'Consultation completed successfully.');

        if ($consultationId > 0) {
            $redirect->with('consultation_evaluation_prompt', [
                'consultation_id' => $consultationId,
                'patient_name' => (string) $student->name,
            ]);
        }

        return $redirect;
    }

    public function updateHealthProfileInformation(Request $request, HealthProfile $healthProfile)
    {
        $validated = $request->validate([
            'birthday' => ['nullable', 'date'],
            'age' => ['nullable', 'integer', 'min:0', 'max:130'],
            'sex' => ['nullable', 'string', 'max:30'],
            'civil_status' => ['nullable', 'string', 'max:50'],
            'blood_type' => ['nullable', 'string', 'max:10'],
            'course_college' => ['nullable', 'string', 'max:255'],
            'course_code' => ['nullable', 'string', 'max:30'],
            'school_year' => ['nullable', 'string', 'max:30'],
            'contact_no' => ['nullable', 'string', 'max:30'],
            'cellphone' => ['nullable', 'string', 'max:30'],
            'landline' => ['nullable', 'string', 'max:30'],
            'guardian_name' => ['nullable', 'string', 'max:255'],
            'home_address' => ['nullable', 'string', 'max:500'],
            'zipcode' => ['nullable', 'string', 'max:20'],
            'has_illness' => ['nullable', 'string', 'max:10'],
            'medical_history' => ['nullable', 'string', 'max:1000'],
            'other_illness' => ['nullable', 'string', 'max:500'],
            'has_disability' => ['nullable', 'string', 'max:10'],
            'disability_type' => ['nullable', 'string', 'max:255'],
            'food_allergies' => ['nullable', 'string', 'max:500'],
            'no_allergies' => ['nullable', 'boolean'],
            'medicine_allergies' => ['nullable', 'string', 'max:1000'],
            'other_med_allergies' => ['nullable', 'string', 'max:500'],
            'is_smoker' => ['nullable', 'string', 'max:10'],
            'is_drinker' => ['nullable', 'string', 'max:10'],
            'covid_vaccinated' => ['nullable', 'string', 'max:10'],
            'vaccine_history' => ['nullable', 'array'],
            'vaccine_history.*.date' => ['nullable', 'date'],
            'vaccine_history.*.brand' => ['nullable', 'string', 'max:100'],
            'med_cert_findings' => ['nullable', 'string', 'max:100'],
            'med_cert_findings_details' => ['nullable', 'string', 'max:1000'],
            'doctor_name' => ['nullable', 'string', 'max:255'],
            'med_cert_date' => ['nullable', 'date'],
            'xray_findings' => ['nullable', 'string', 'max:100'],
            'xray_findings_details' => ['nullable', 'string', 'max:1000'],
            'xray_date' => ['nullable', 'date'],
        ]);

        $csvToArray = static function ($value): array {
            return array_values(array_filter(array_map(
                static fn ($item) => trim((string) $item),
                explode(',', (string) $value)
            )));
        };

        $submittedVaccineHistory = [];
        foreach (($validated['vaccine_history'] ?? []) as $doseKey => $dose) {
            $date = trim((string) ($dose['date'] ?? ''));
            $brand = trim((string) ($dose['brand'] ?? ''));

            if ($date !== '' || $brand !== '') {
                $submittedVaccineHistory[$doseKey] = [
                    'date' => $date,
                    'brand' => $brand,
                ];
            }
        }

        if (($validated['has_illness'] ?? null) !== 'Yes') {
            $validated['medical_history'] = '';
            $validated['other_illness'] = null;
        }

        $medicalHistory = $this->normalizeHealthProfileMedicalHistory(
            $csvToArray($validated['medical_history'] ?? ''),
            ($validated['has_illness'] ?? null) === 'Yes'
                ? (string) ($validated['other_illness'] ?? '')
                : null
        );

        if (($validated['has_disability'] ?? null) !== 'Yes') {
            $validated['disability_type'] = null;
        }

        if ((bool) ($validated['no_allergies'] ?? false)) {
            $validated['food_allergies'] = null;
            $validated['medicine_allergies'] = '';
            $validated['other_med_allergies'] = null;
        }

        $healthProfile->fill([
            'birthday' => $validated['birthday'] ?? null,
            'age' => $validated['age'] ?? null,
            'sex' => $validated['sex'] ?? null,
            'civil_status' => $validated['civil_status'] ?? null,
            'blood_type' => $validated['blood_type'] ?? null,
            'course_college' => $validated['course_college'] ?? null,
            'course_code' => $validated['course_code'] ?? null,
            'school_year' => $validated['school_year'] ?? null,
            'cellphone' => $validated['cellphone'] ?? null,
            'landline' => $validated['landline'] ?? null,
            'guardian_name' => $validated['guardian_name'] ?? null,
            'home_address' => $validated['home_address'] ?? null,
            'zipcode' => $validated['zipcode'] ?? null,
            'has_illness' => $validated['has_illness'] ?? null,
            'medical_history' => $medicalHistory['conditions'],
            'other_illness' => $medicalHistory['other_illness'] !== '' ? $medicalHistory['other_illness'] : null,
            'has_disability' => $validated['has_disability'] ?? null,
            'disability_type' => $validated['disability_type'] ?? null,
            'food_allergies' => $validated['food_allergies'] ?? null,
            'no_allergies' => (bool) ($validated['no_allergies'] ?? false),
            'medicine_allergies' => $csvToArray($validated['medicine_allergies'] ?? ''),
            'other_med_allergies' => $validated['other_med_allergies'] ?? null,
            'is_smoker' => $validated['is_smoker'] ?? null,
            'is_drinker' => $validated['is_drinker'] ?? null,
            'covid_vaccinated' => $validated['covid_vaccinated'] ?? null,
            'vaccine_history' => ($validated['covid_vaccinated'] ?? null) === 'Yes' ? $submittedVaccineHistory : [],
            'med_cert_findings' => $validated['med_cert_findings'] ?? null,
            'med_cert_findings_details' => $validated['med_cert_findings_details'] ?? null,
            'doctor_name' => $validated['doctor_name'] ?? null,
            'med_cert_date' => $validated['med_cert_date'] ?? null,
            'xray_findings' => $validated['xray_findings'] ?? null,
            'xray_findings_details' => $validated['xray_findings_details'] ?? null,
            'xray_date' => $validated['xray_date'] ?? null,
        ]);

        if ($healthProfile->user && array_key_exists('contact_no', $validated)) {
            $healthProfile->user->contact_no = $validated['contact_no'] ?? null;
            $healthProfile->user->save();
        }

        $healthProfile->save();
        $healthProfile->refresh()->loadMissing('user');

        $pendingHealthFormPdfWarning = null;
        try {
            app(HealthFormPdfSnapshotService::class)->refreshExistingSnapshot($healthProfile);
        } catch (\Throwable $exception) {
            Log::warning('Walk-in health information was saved, but its pending Health Form PDF could not be refreshed.', [
                'health_profile_id' => $healthProfile->id,
                'exception_type' => get_class($exception),
            ]);
            $pendingHealthFormPdfWarning = 'Health information was saved, but the pending Health Form PDF could not be refreshed. Please retry before approval.';
        }

        return response()->json([
            'success' => true,
            'message' => $pendingHealthFormPdfWarning ?: 'Health form information updated.',
            'pdf_refresh_warning' => $pendingHealthFormPdfWarning,
            'health_form_information' => $this->healthProfileInformationPayload($healthProfile),
        ]);
    }

    public function saveApplicantEncoding(Request $request, PuptasWebhookService $webhookService)
    {
        try {
            $validated = $request->validate([
                'reference_number' => ['required', 'string', 'max:120'],
                'height' => ['required', 'string', 'max:20'],
                'weight' => ['required', 'numeric', 'min:1', 'max:1100'],
                'blood_pressure' => ['required', 'string', 'max:20', 'regex:/^\d{2,3}\s*\/\s*\d{2,3}$/'],
                'pulse_rate' => ['required', 'integer', 'min:1', 'max:300'],
                'respiratory_rate' => ['required', 'integer', 'min:1', 'max:120'],
                'temperature' => ['required', 'numeric', 'min:30', 'max:45'],
                'covid_positive' => ['required', 'string', 'in:Yes,No'],
                'covid_positive_date' => ['required_if:covid_positive,Yes', 'nullable', 'date'],
                'encode_remarks' => ['nullable', 'string', 'max:2000'],
            ]);

            $referenceNumber = trim((string) $validated['reference_number']);
            $height = $this->normalizeHeightToDecimalFeet($validated['height']);
            if ($height === null) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'height' => ['Height must use feet and inches, e.g., 5\'6". Valid range: 1\'0"-10\'0".'],
                ]);
            }

            $applicantData = $webhookService->fetchApplicantByStudentNumber($referenceNumber);
            $localOnlyProfile = null;

            if ($applicantData) {
                $student = $this->resolveLocalUserFromApplicant($applicantData, true, $referenceNumber);
                if (!$student) {
                    return response()->json([
                        'success' => false,
                        'message' => 'This patient account is inactive and cannot be encoded in clinic records.',
                    ], 404);
                }
                $studentId = trim((string) ($applicantData['idp_user_id'] ?? $student->student_id ?? ''));
            } else {
                $localOnlyProfile = $this->findHealthProfileByReference($referenceNumber);
                if (!$localOnlyProfile) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Applicant not found in PUPTAS or local submitted health profiles.',
                    ], 404);
                }

                $student = $this->ensureLocalUserFromHealthProfile($localOnlyProfile, $referenceNumber);
                if (!$student) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Local health profile was found, but no linked student account is available.',
                    ], 404);
                }
                $studentId = trim((string) ($student->student_id ?? $localOnlyProfile->student_id ?? ''));
            }

            $existingProfile = HealthProfile::where('user_id', $student->id)
                ->orWhere('reference_number', $referenceNumber)
                ->first();

            if ($existingProfile
                && strcasecmp((string) $existingProfile->clearance_status, 'For Final Review') === 0
                && stripos((string) $existingProfile->physical_assessment_status, 'Encoded') !== false) {
                return response()->json([
                    'success' => false,
                    'message' => 'This applicant is already encoded and is ready for Final Review / Approval.',
                    'status' => 'For Final Review',
                ], 409);
            }

            $profile = DB::transaction(function () use ($student, $studentId, $referenceNumber, $validated, $height) {
                $profile = HealthProfile::firstOrNew(['user_id' => $student->id]);
                $profile->student_id = (string) ($student->student_id ?: $studentId ?: $referenceNumber);
                $profile->student_number = (string) ($student->student_number ?: $profile->student_number ?: '');
                $profile->reference_number = $referenceNumber;
                $profile->course_college = (string) ($profile->course_college ?: $student->course);
                $profile->birthday = $profile->birthday ?: $student->DOB;
                $profile->sex = (string) ($profile->sex ?: $student->gender);
                $profile->height = $height;
                $profile->weight = (string) $validated['weight'];
                $profile->blood_pressure = preg_replace('/\s+/', '', (string) $validated['blood_pressure']);
                $profile->pulse_rate = (int) $validated['pulse_rate'];
                $profile->respiratory_rate = (int) $validated['respiratory_rate'];
                $profile->temperature = (float) $validated['temperature'];
                $profile->covid_positive = (string) $validated['covid_positive'];
                $profile->covid_positive_date = $validated['covid_positive'] === 'Yes'
                    ? $validated['covid_positive_date']
                    : null;
                $profile->clearance_status = 'For Final Review';
                $profile->physical_assessment_status = 'Encoded / For Final Review';
                $profile->encode_remarks = trim((string) ($validated['encode_remarks'] ?? '')) ?: null;
                $profile->verified_at = null;
                $profile->approved_by_user_id = null;
                $profile->puptas_sync_status = null;
                $profile->puptas_synced_at = null;
                $profile->puptas_sync_message = null;
                $profile->save();

                return $profile;
            });

            ActivityLog::create([
                'user_id' => auth()->id(),
                'user_name' => auth()->user()?->name ?? auth()->user()?->email ?? 'System',
                'user_role' => strtolower((string) (auth()->user()?->user_role ?? '')),
                'action' => 'Applicant Assessment Encoded',
                'module' => 'Patient Intake',
                'event_type' => 'applicant_assessment_encoded',
                'description' => 'Applicant assessment encoded for final review.',
                'route_name' => optional($request->route())->getName(),
                'http_method' => 'POST',
                'request_path' => '/' . ltrim((string) $request->path(), '/'),
                'status_code' => 200,
                'subject_type' => HealthProfile::class,
                'subject_id' => (string) $profile->id,
                'metadata' => [
                    'reference_number' => SensitiveLogRedactor::identifier($referenceNumber),
                    'health_profile_id' => $profile->id,
                    'clearance_status' => 'For Final Review',
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Assessment saved for final review.',
                'status' => 'For Final Review',
                'health_profile_id' => $profile->id,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Please check the assessment details.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Applicant encoding exception', [
                'reference_number' => SensitiveLogRedactor::identifier((string) $request->input('reference_number')),
                'user_id' => auth()->id(),
                ...SensitiveLogRedactor::exceptionContext($e),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to save assessment right now.',
            ], 500);
        }
    }

    public function saveStudentAssessmentDraft(Request $request)
    {
        $validated = $request->validate([
            'reference_number' => ['required', 'string', 'max:120'],
            'lookup_scope' => ['required', 'in:student_local'],
        ]);
        $profile = $this->findHealthProfileByReference($validated['reference_number']);
        if (!$profile) {
            $student = $this->findUserByEmployeeIdNumber($validated['reference_number'])
                ?: $this->findUserByIdentifier($validated['reference_number']);
            $profile = $student?->healthProfile;
        }
        if (!$profile || !$this->isStudentOjtHealthProfileUser($profile->user)) {
            return response()->json(['success' => false, 'message' => 'Student health profile was not found.'], 404);
        }

        DB::transaction(function () use ($request, $profile) {
            $locked = HealthProfile::with('user')->lockForUpdate()->findOrFail($profile->id);
            app(\App\Services\MedicalClearanceService::class)->validateReviewDraft($request, $locked);
            // Store unfinished inputs only; do not change the actual assessment or approval status.
            $locked->final_review_draft_data = $request->except(['_token', 'reference_number']);
            $locked->save();
        });

        return response()->json([
            'success' => true,
            'message' => 'Student assessment draft saved successfully.',
            'saved_at' => now()->toIso8601String(),
        ]);
    }

    public function saveEmployeeDraft(Request $request)
    {
        $validated = $request->validate([
            'reference_number' => ['required', 'string', 'max:120'],
            'lookup_scope' => ['required', 'in:employee_local,clinic_local'],
        ]);

        $employeeProfile = $this->findEmployeeHealthProfileByReference($validated['reference_number']);
        if (!$employeeProfile) {
            return response()->json([
                'success' => false,
                'message' => 'Employee record was not found in local health profiles.',
            ], 404);
        }

        DB::transaction(function () use ($request, $employeeProfile) {
            $locked = EmployeeHealthProfile::with('user')->lockForUpdate()->findOrFail($employeeProfile->id);
            app(\App\Services\MedicalClearanceService::class)->validateReviewDraft($request, $locked);
            $locked->draft_data = $request->except(['_token', 'reference_number', 'lookup_scope']);
            if (!$request->has('medical_clearance_review') && !in_array(strtolower(trim((string) $locked->submission_status)), ['approved', 'completed'], true)) {
                $locked->submission_status = 'draft';
                $locked->clearance_status = 'Draft';
            }
            $locked->save();
        });

        return response()->json([
            'success' => true,
            'message' => 'Employee draft saved successfully.',
            'saved_at' => now()->toIso8601String(),
        ]);
    }

    public function saveApplicantFinalReviewDraft(Request $request)
    {
        $validated = $request->validate([
            'reference_number' => ['required', 'string', 'max:120'],
            'lookup_scope' => ['nullable', 'in:default,final_review'],
        ]);

        $profile = $this->findHealthProfileByReference($validated['reference_number']);
        if (!$profile) {
            return response()->json([
                'success' => false,
                'message' => 'Applicant health profile was not found.',
            ], 404);
        }

        if (strcasecmp(trim((string) $profile->clearance_status), 'For Final Review') !== 0) {
            return response()->json([
                'success' => false,
                'message' => 'Only applicants waiting for final review can save a draft.',
            ], 422);
        }

        $profile->final_review_draft_data = $request->except([
            '_token',
            'reference_number',
            'lookup_scope',
        ]);
        $profile->save();

        return response()->json([
            'success' => true,
            'message' => 'Applicant final review draft saved successfully.',
            'saved_at' => now()->toIso8601String(),
        ]);
    }

    private function approveEmployeeHealthProfile(
        Request $request,
        array $validated,
        string $referenceNumber,
        string $clearanceStatus,
        bool $hasPendingFinding,
        bool $hasIncompleteRequirements,
        array $resubmissionRequiredDocuments,
        array $pendingReasons,
        string $findingsStatus,
        string $medicalCondition,
        string $conditionRemarks,
        string $medAssessmentRemarks
    ) {
        $employeeProfile = $this->findEmployeeHealthProfileByReference($referenceNumber);
        if (!$employeeProfile) {
            return response()->json([
                'success' => false,
                'message' => 'Employee record was not found in local employee health profiles.',
            ], 404);
        }

        $employeeProfile->loadMissing('user');
        $previousClearanceStatus = trim((string) $employeeProfile->clearance_status);
        if (!$this->hasSubmittedClinicHealthForm($employeeProfile)) {
            return $this->healthFormNotSubmittedResponse();
        }
        $this->requireReviewableClinicSubmission($employeeProfile);
        $clearanceInput = app(\App\Services\MedicalClearanceService::class)->approvalInput($request, !$hasPendingFinding,
            in_array($employeeProfile->user?->clinicAccountTypeKey(), ['faculty', 'non_teaching_staff'], true));
        $issuedMedicalClearance = null;
        $employeeProfile = DB::transaction(function () use (
            $clearanceInput, &$issuedMedicalClearance,
            $request,
            $validated,
            $employeeProfile,
            $referenceNumber,
            $clearanceStatus,
            $hasPendingFinding,
            $hasIncompleteRequirements,
            $resubmissionRequiredDocuments,
            $pendingReasons,
            $findingsStatus,
            $medicalCondition,
            $conditionRemarks,
            $medAssessmentRemarks
        ) {
            EmployeeHealthProfile::query()->whereKey($employeeProfile->id)->lockForUpdate()->firstOrFail();
            $this->requireReviewableClinicSubmission($employeeProfile);
            $height = trim((string) $request->input('employee_exam_height', $validated['height'] ?? ''));
            $weight = trim((string) $request->input('employee_exam_weight', $validated['weight'] ?? ''));
            $bp = trim((string) $request->input('employee_exam_bp', $validated['blood_pressure'] ?? ''));
            $hr = trim((string) $request->input('employee_exam_hr', $validated['pulse_rate'] ?? ''));
            $rr = trim((string) $request->input('employee_exam_rr', $validated['respiratory_rate'] ?? ''));
            $temperature = trim((string) $request->input('employee_exam_temperature', $validated['temperature'] ?? ''));

            $employeeProfile->employee_number = trim((string) ($employeeProfile->employee_number ?: $referenceNumber));
            $employeeProfile->vital_signs_distress_status = $this->formatEmployeeExamValue($request->input('employee_exam_distress')) ?: $employeeProfile->vital_signs_distress_status;
            $employeeProfile->height = $height !== '' ? $height : $employeeProfile->height;
            $employeeProfile->weight = $weight !== '' ? $weight : $employeeProfile->weight;
            $employeeProfile->bmi = trim((string) $request->input('employee_exam_bmi', $employeeProfile->bmi));
            $employeeProfile->bp = $bp !== '' ? preg_replace('/\s+/', '', $bp) : $employeeProfile->bp;
            $employeeProfile->hr = $hr !== '' ? $hr : $employeeProfile->hr;
            $employeeProfile->rr = $rr !== '' ? $rr : $employeeProfile->rr;
            $employeeProfile->temperature = $temperature !== '' ? $temperature : $employeeProfile->temperature;
            $employeeProfile->head_findings = $this->formatEmployeeExamArray($request->input('employee_exam_head', $employeeProfile->head_findings));
            $employeeProfile->eyes_findings = $this->formatEmployeeExamArray($request->input('employee_exam_eyes', $employeeProfile->eyes_findings));
            $employeeProfile->ears_findings = $this->formatEmployeeExamArray($request->input('employee_exam_ears', $employeeProfile->ears_findings));
            $employeeProfile->throat_findings = $this->formatEmployeeExamArray($request->input('employee_exam_throat', $employeeProfile->throat_findings));
            $employeeProfile->chest_lungs_findings = $this->formatEmployeeExamArray($request->input('employee_exam_chest_lungs', $employeeProfile->chest_lungs_findings));
            $employeeProfile->chest_xray_result = $this->formatEmployeeExamValue($request->input('employee_exam_chest_xray')) ?: ($findingsStatus === 'With Findings' ? 'With Findings' : $employeeProfile->chest_xray_result);
            $employeeProfile->breast_findings = $this->formatEmployeeExamValue(collect($request->input('employee_exam_breast', []))->first()) ?: $employeeProfile->breast_findings;
            $employeeProfile->heart_murmur = $this->formatEmployeeExamValue($request->input('employee_exam_heart_murmur')) ?: $employeeProfile->heart_murmur;
            $employeeProfile->heart_rhythm = $this->formatEmployeeExamValue($request->input('employee_exam_heart_rhythm')) ?: $employeeProfile->heart_rhythm;
            $employeeProfile->abdomen_findings = $this->formatEmployeeExamValue(collect($request->input('employee_exam_abdomen', []))->first()) ?: $employeeProfile->abdomen_findings;
            $employeeProfile->genito_urinary_date_lmp = $request->input('employee_exam_last_menstruation') ?: $employeeProfile->genito_urinary_date_lmp;
            $employeeProfile->extremities_findings = $this->formatEmployeeExamValue(collect($request->input('employee_exam_extremities', []))->first()) ?: $employeeProfile->extremities_findings;
            $employeeProfile->vertebral_column_findings = $this->formatEmployeeExamValue($request->input('employee_exam_vertebral_column')) ?: $employeeProfile->vertebral_column_findings;
            $employeeProfile->skin_findings = $this->formatEmployeeExamArray($request->input('employee_exam_skin', $employeeProfile->skin_findings));
            if (\Schema::hasColumn('health_profile_emp', 'scars_findings')) {
                $employeeProfile->scars_findings = $this->formatEmployeeExamValue($request->input('employee_exam_scars')) ?: $employeeProfile->scars_findings;
            }
            $employeeProfile->working_impression = trim((string) $request->input('employee_exam_working_impression', $employeeProfile->working_impression));
            $fitStatus = trim((string) $request->input('employee_exam_fit', $employeeProfile->fit_status));
            $fitOther = trim((string) $request->input('employee_exam_fit_other', ''));
            if ($fitStatus === 'Others' && $fitOther !== '') {
                $fitStatus = 'Others: ' . $fitOther;
            }
            $employeeProfile->fit_status = $fitStatus;
            $employeeProfile->for_work_up = trim((string) $request->input('employee_exam_for_work_up', $employeeProfile->for_work_up));
            $employeeProfile->referred_to = $this->formatEmployeeExamArray($request->input('employee_exam_referred_to', $employeeProfile->referred_to));
            $employeeProfile->referred_to_others = trim((string) $request->input('employee_exam_referred_to_others', $employeeProfile->referred_to_others));
            $employeeProfile->follow_up_on = $request->input('employee_exam_follow_up_on') ?: $employeeProfile->follow_up_on;
            $employeeProfile->clearance_status = $clearanceStatus;
            $employeeProfile->submission_status = $hasPendingFinding ? 'pending' : 'approved';
            $employeeProfile->documents_valid = !$hasPendingFinding;
            $employeeProfile->pending_reason = $hasPendingFinding
                ? trim(implode('; ', $pendingReasons)
                    . ($conditionRemarks !== '' ? "\n" . $conditionRemarks : '')
                    . ($medicalCondition !== '' ? "\nMedical condition: " . $medicalCondition : ''))
                : null;
            $employeeProfile->resubmission_required_fields = $hasIncompleteRequirements
                ? $resubmissionRequiredDocuments
                : null;
            $employeeProfile->resubmission_requested_at = $hasIncompleteRequirements ? now() : null;
            if ($hasIncompleteRequirements) {
                $employeeProfile->pending_compliance_reminder_sent_at = null;
                $employeeProfile->pending_compliance_reminder_count = 0;
            }
            $employeeProfile->verified_at = $hasPendingFinding ? null : now();
            $employeeProfile->approved_by_user_id = $hasPendingFinding ? null : auth()->id();
            $employeeProfile->certified_at = $hasPendingFinding ? $employeeProfile->certified_at : ($employeeProfile->certified_at ?: now());

            if (!$hasPendingFinding && trim((string) $employeeProfile->fit_status) === '') {
                $employeeProfile->fit_status = 'Fit';
            }
            if (!$hasPendingFinding && trim((string) $employeeProfile->working_impression) === '') {
                $employeeProfile->working_impression = $medAssessmentRemarks !== '' ? $medAssessmentRemarks : 'Fit to proceed';
            }

            $employeeProfile->save();

            if (!$hasPendingFinding) {
                $this->generateEmployeeHealthFormPdf($employeeProfile);
                app(EmployeeHealthFormHistoryService::class)->finalizeLatestSubmission($employeeProfile->fresh(['user', 'approvedBy']));
            }

            if ($employeeProfile->user) {
                $employeeProfile->user->is_health_profile_completed = $hasPendingFinding ? 0 : 1;
                $employeeProfile->user->save();
            }

            if ($clearanceInput) {
                $issuedMedicalClearance = app(\App\Services\MedicalClearanceService::class)->issueForApproval('employee', $employeeProfile->id, $clearanceInput, auth()->user());
            }

            return $employeeProfile->fresh('user');
        });

        if (!$hasPendingFinding) {
            HealthProfileCorrectionRequest::query()
                ->where('employee_health_profile_id', $employeeProfile->id)
                ->whereIn('status', [
                    HealthProfileCorrectionRequest::STATUS_PENDING,
                    HealthProfileCorrectionRequest::STATUS_SUBMITTED,
                    HealthProfileCorrectionRequest::STATUS_UNDER_REVIEW,
                ])
                ->update([
                    'status' => HealthProfileCorrectionRequest::STATUS_APPROVED,
                    'reviewed_at' => now(),
                    'reviewed_by_user_id' => auth()->id(),
                ]);
        }

        try {
            $employeeIssuanceService = app(MarClearanceIssuanceService::class);
            $employeeIssuanceService->syncApprovedEmployeeHealthProfile(
                $employeeProfile,
                !$hasPendingFinding
            );
        } catch (\Throwable $exception) {
            Log::warning('Employee MAR issuance synchronization failed.', [
                'employee_profile_id' => $employeeProfile->id,
                'reference_number' => SensitiveLogRedactor::identifier($referenceNumber),
                'clearance_status' => $clearanceStatus,
                ...SensitiveLogRedactor::exceptionContext($exception),
            ]);
        }

        ActivityLog::create([
            'user_id' => auth()->id(),
            'user_name' => auth()->user()?->name ?? auth()->user()?->email ?? 'System',
            'user_role' => strtolower((string) (auth()->user()?->user_role ?? '')),
            'action' => $hasPendingFinding ? 'Employee Pending Compliance' : 'Employee Approval',
            'module' => 'Patient Intake',
            'event_type' => $hasPendingFinding ? 'employee_pending_compliance' : 'employee_approval',
            'description' => $hasPendingFinding
                ? 'Employee set to pending compliance.'
                : 'Employee approved and Health Examination PDF saved.',
            'route_name' => optional($request->route())->getName(),
            'http_method' => 'POST',
            'request_path' => '/' . ltrim((string) $request->path(), '/'),
            'status_code' => 200,
            'subject_type' => EmployeeHealthProfile::class,
            'subject_id' => (string) $employeeProfile->id,
            'metadata' => [
                'reference_number' => SensitiveLogRedactor::identifier($referenceNumber),
                'employee_profile_id' => $employeeProfile->id,
                'clearance_status' => $clearanceStatus,
                'findings_status' => $findingsStatus,
                'has_pending_reasons' => filled($pendingReasons),
                'pdf_generated' => filled($employeeProfile->staff_health_form_pdf_path),
                'lookup_source' => 'local_employee_reference',
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        if ($employeeProfile->user) {
            if (!$hasPendingFinding && !in_array($previousClearanceStatus, ['Issued', 'Fully Cleared'], true)) {
                app(StudentNotificationMailer::class)->sendHealthRecordNotice($employeeProfile->user, 'approved', [
                    'approved_at' => optional($employeeProfile->verified_at ?: $employeeProfile->certified_at)->format('F j, Y'),
                    'reference_number' => trim((string) ($employeeProfile->employee_number ?: $referenceNumber)),
                ]);
            } elseif ($clearanceStatus === 'Pending Resubmission') {
                app(StudentNotificationMailer::class)->sendHealthRecordNotice($employeeProfile->user, 'resubmission');
            }
        }

        return response()->json([
            'success' => true,
            'status' => $clearanceStatus,
            'message' => $hasPendingFinding
                ? 'Employee saved under Pending Compliance.'
                : ($issuedMedicalClearance
                    ? 'Employee approved, Medical Certificate issued, and Health Examination Record PDF saved.'
                    : 'Employee approved and Health Examination Record PDF saved. No Medical Certificate was issued.'),
            'lookup_source' => 'local_employee_reference',
            'medical_clearance_issued' => (bool) $issuedMedicalClearance,
            'medical_clearance_url' => $issuedMedicalClearance ? route('admin.medical_clearances.show', ['employee', $employeeProfile->id, $issuedMedicalClearance->id]) : null,
            'pdf_path' => $employeeProfile->staff_health_form_pdf_path,
            'evaluation_source_type' => $hasPendingFinding ? null : 'employee_approval',
            'evaluation_source_id' => $hasPendingFinding ? null : $employeeProfile->id,
        ]);
    }

    public function approveApplicant(Request $request, PuptasWebhookService $webhookService)
    {
        try {
            $lookupScopeInput = strtolower(trim((string) $request->input('lookup_scope', 'default')));
            $isLocalEmployeeRequest = in_array($lookupScopeInput, ['employee_local', 'clinic_local'], true);
            $validated = $request->validate([
                'reference_number' => ['required', 'string', 'max:120'],
                'lookup_scope' => ['nullable', 'string', 'max:40'],
                'findings_status' => ['required', 'string', 'in:No Findings / Normal,With Findings'],
                'clearance_decision' => ['required', 'string', 'in:approve,pending'],
                'has_medical_condition' => ['nullable', 'boolean'],
                'incomplete_requirements' => ['nullable', 'boolean'],
                'resubmission_required_documents' => ['nullable', 'array'],
                'resubmission_required_documents.*' => ['string', 'in:student_photo,health_declaration,medical_certificate,chest_xray_result,pwd_id_proof'],
                'needs_physician_evaluation' => ['nullable', 'boolean'],
                'needs_further_evaluation' => ['nullable', 'boolean'],
                'needs_health_form_correction' => ['nullable', 'boolean'],
                'other_pending_reason' => ['nullable', 'string', 'max:1000'],
                'medical_condition' => ['required_if:has_medical_condition,true', 'nullable', 'string', 'max:1000'],
                'referral_required' => ['nullable', 'boolean'],
                'referral_to' => ['nullable', 'string', 'max:255'],
                'referral_notes' => ['nullable', 'string', 'max:2000'],
                'condition_remarks' => ['nullable', 'string', 'max:2000'],
                'med_assessment_remarks' => ['nullable', 'string', 'max:2000'],
                'height' => [$isLocalEmployeeRequest ? 'nullable' : 'required', 'string', 'max:20'],
                'weight' => [$isLocalEmployeeRequest ? 'nullable' : 'required', 'numeric', 'min:1', 'max:1100'],
                'blood_pressure' => [$isLocalEmployeeRequest ? 'nullable' : 'required', 'string', 'max:20', 'regex:/^\d{2,3}\s*\/\s*\d{2,3}$/'],
                'pulse_rate' => [$isLocalEmployeeRequest ? 'nullable' : 'required', 'integer', 'min:1', 'max:300'],
                'respiratory_rate' => [$isLocalEmployeeRequest ? 'nullable' : 'required', 'integer', 'min:1', 'max:120'],
                'temperature' => [$isLocalEmployeeRequest ? 'nullable' : 'required', 'numeric', 'min:30', 'max:45'],
                'covid_positive' => [$isLocalEmployeeRequest ? 'nullable' : 'required', 'string', 'in:Yes,No'],
                'covid_positive_date' => [$isLocalEmployeeRequest ? 'nullable' : 'required_if:covid_positive,Yes', 'nullable', 'date'],
            ]);
            if ($isLocalEmployeeRequest) {
                $request->validate([
                    'employee_exam_height' => ['required', 'string', 'max:20'],
                    'employee_exam_weight' => ['required', 'numeric', 'min:1', 'max:1100'],
                    'employee_exam_bp' => ['required', 'string', 'max:20', 'regex:/^\d{2,3}\s*\/\s*\d{2,3}$/'],
                    'employee_exam_hr' => ['required', 'integer', 'min:1', 'max:300'],
                    'employee_exam_rr' => ['required', 'integer', 'min:1', 'max:120'],
                    'employee_exam_temperature' => ['required', 'numeric', 'min:30', 'max:45'],
                ]);
            }
            $referenceNumber = trim((string) $validated['reference_number']);
            $lookupScope = strtolower(trim((string) ($validated['lookup_scope'] ?? 'default')));
            $forceLocalEmployeeApproval = $isLocalEmployeeRequest;
            $findingsStatus = (string) $validated['findings_status'];
            $clearanceDecision = (string) $validated['clearance_decision'];
            $hasPendingFinding = $clearanceDecision === 'pending';
            $hasMedicalCondition = $findingsStatus === 'With Findings' && $request->boolean('has_medical_condition');
            $referralRequired = !$isLocalEmployeeRequest
                && $findingsStatus === 'With Findings'
                && $request->boolean('referral_required');
            $referralTo = trim((string) ($validated['referral_to'] ?? ''));
            if ($referralRequired && $referralTo === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Please enter the referral destination.',
                    'errors' => ['referral_to' => ['Please enter the referral destination.']],
                ], 422);
            }
            $referralDetails = $referralRequired
                ? [
                    'required' => true,
                    'referred_to' => $referralTo,
                    'notes' => trim((string) ($validated['referral_notes'] ?? '')),
                ]
                : null;
            $hasIncompleteRequirements = $hasPendingFinding && $request->boolean('incomplete_requirements');
            $resubmissionRequiredDocuments = $hasIncompleteRequirements
                ? array_values($validated['resubmission_required_documents'] ?? [])
                : [];
            if ($hasIncompleteRequirements && empty($resubmissionRequiredDocuments)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please select at least one document for resubmission.',
                ], 422);
            }
            $needsPhysicianEvaluation = $hasPendingFinding && $request->boolean('needs_physician_evaluation');
            $needsFurtherEvaluation = $hasPendingFinding && $request->boolean('needs_further_evaluation');
            $needsHealthFormCorrection = $hasPendingFinding && $request->boolean('needs_health_form_correction');
            $medicalCondition = trim((string) $request->input('medical_condition', ''));
            $otherPendingReason = $hasPendingFinding
                ? trim((string) $request->input('other_pending_reason', ''))
                : '';
            $conditionRemarks = trim((string) $request->input('condition_remarks', ''));
            $medAssessmentRemarks = trim((string) $request->input('med_assessment_remarks', ''));
            $height = $this->normalizeHeightToDecimalFeet($validated['height'] ?? null);
            if (!$isLocalEmployeeRequest && $height === null) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'height' => ['Height must use feet and inches, e.g., 5\'6". Valid range: 1\'0"-10\'0".'],
                ]);
            }
            $weight = (string) ($validated['weight'] ?? '');
            $bloodPressure = preg_replace('/\s+/', '', (string) ($validated['blood_pressure'] ?? ''));
            $pulseRate = (int) ($validated['pulse_rate'] ?? 0);
            $respiratoryRate = (int) ($validated['respiratory_rate'] ?? 0);
            $temperature = (float) ($validated['temperature'] ?? 0);
            $covidPositive = (string) ($validated['covid_positive'] ?? '');
            $covidPositiveDate = $covidPositive === 'Yes'
                ? ($validated['covid_positive_date'] ?? null)
                : null;

            $pendingReasons = [];
            if ($hasIncompleteRequirements) {
                $documentLabels = collect($resubmissionRequiredDocuments)
                    ->map(fn ($document) => match ($document) {
                        'student_photo' => '2x2 Photo',
                        'health_declaration' => 'Health Declaration',
                        'medical_certificate' => 'Medical Certificate',
                        'chest_xray_result' => 'Chest X-ray Result',
                        'pwd_id_proof' => 'PWD ID Proof',
                        default => $document,
                    })
                    ->implode(', ');
                $pendingReasons[] = $documentLabels !== ''
                    ? 'Document Resubmission: ' . $documentLabels
                    : 'Document Resubmission';
            }
            if ($needsPhysicianEvaluation) {
                $pendingReasons[] = 'For Physician Evaluation';
            }
            if ($needsFurtherEvaluation) {
                $pendingReasons[] = 'For Further Evaluation';
            }
            if ($needsHealthFormCorrection) {
                $pendingReasons[] = 'Health Form Correction';
            }
            if ($otherPendingReason !== '') {
                $pendingReasons[] = 'Others: ' . $otherPendingReason;
            }

            if ($hasPendingFinding && empty($pendingReasons)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please select at least one pending reason.',
                ], 422);
            }

            $clearanceStatus = $hasPendingFinding
                ? ($hasIncompleteRequirements ? 'Pending Resubmission' : 'Pending/Conditional')
                : 'Fully Cleared';

            if ($forceLocalEmployeeApproval) {
                return $this->approveEmployeeHealthProfile(
                    $request,
                    $validated,
                    $referenceNumber,
                    $clearanceStatus,
                    $hasPendingFinding,
                    $hasIncompleteRequirements,
                    $resubmissionRequiredDocuments,
                    $pendingReasons,
                    $findingsStatus,
                    $medicalCondition,
                    $conditionRemarks,
                    $medAssessmentRemarks
                );
            }

            app(\App\Services\MedicalClearanceService::class)->approvalInput($request, !$hasPendingFinding, false);
            // Fetch applicant details to get student ID
            $applicantData = $forceLocalEmployeeApproval
                ? null
                : $webhookService->fetchApplicantByStudentNumber($referenceNumber);
            $localOnlyProfile = null;
            $isLocalOnlyApproval = $forceLocalEmployeeApproval;

            if (!$applicantData) {
                $localOnlyProfile = $this->findHealthProfileByReference($referenceNumber);
                if (!$localOnlyProfile) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Applicant not found in PUPTAS or local submitted health profiles.'
                    ], 404);
                }

                $student = $this->ensureLocalUserFromHealthProfile($localOnlyProfile, $referenceNumber);
                if (!$student) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Local health profile was found, but no linked student account is available.'
                    ], 404);
                }

                $isLocalOnlyApproval = true;
                $applicantData = null;
            }

            if (!$isLocalOnlyApproval) {
                $idpStudentId = trim((string) ($applicantData['idp_user_id'] ?? ''));
                $studentId = $idpStudentId !== '' ? $idpStudentId : $referenceNumber;
                $student = $this->resolveLocalUserFromApplicant($applicantData, true, $referenceNumber);
                if (!$student) {
                    return response()->json([
                        'success' => false,
                        'message' => 'This patient account is inactive and cannot be approved in clinic records.',
                    ], 404);
                }

                $matchedHealthProfile = $this->findHealthProfileByReference($referenceNumber);
                if ($matchedHealthProfile
                    && $matchedHealthProfile->user
                    && $this->healthProfileMatchesResolvedApplicant($matchedHealthProfile, $student)) {
                    $localOnlyProfile = $matchedHealthProfile;
                    if ((int) $matchedHealthProfile->user_id !== (int) $student->id) {
                        $student = $matchedHealthProfile->user;
                    }
                    $student->setRelation('healthProfile', $matchedHealthProfile);
                }
            } else {
                $idpStudentId = trim((string) ($student->student_id ?? $localOnlyProfile?->student_id ?? ''));
                $studentId = $idpStudentId !== '' ? $idpStudentId : $referenceNumber;
            }

            if (!$isLocalEmployeeRequest && !$this->hasCompletedHealthForm($localOnlyProfile, $student)) {
                return response()->json([
                    'success' => false,
                    'code' => 'health_form_not_completed',
                    'message' => 'This applicant has not completed the Health Form yet. Please ask the applicant to submit the form before proceeding to Final Review.',
                ], 422);
            }

            // Save the local decision first; PUPTAS sync happens after the DB transaction.
            $webhookResult = $isLocalOnlyApproval
                ? [
                    'success' => false,
                    'skipped' => true,
                    'message' => 'Local employee record decision saved without PUPTAS sync.',
                ]
                : [
                    'success' => false,
                    'skipped' => true,
                    'message' => $hasPendingFinding
                        ? 'PUPTAS sync skipped because the student is not yet medically cleared.'
                        : 'PUPTAS sync pending after local approval save.',
                ];

            $profile = DB::transaction(function () use (
                $student,
                $studentId,
                $referenceNumber,
                $clearanceStatus,
                $hasMedicalCondition,
                $hasIncompleteRequirements,
                $hasPendingFinding,
                $pendingReasons,
                $medicalCondition,
                $referralDetails,
                $conditionRemarks,
                $medAssessmentRemarks,
                $findingsStatus,
                $height,
                $weight,
                $localOnlyProfile,
                $resubmissionRequiredDocuments,
                $bloodPressure,
                $pulseRate,
                $respiratoryRate,
                $temperature,
                $covidPositive,
                $covidPositiveDate,
                $webhookResult,
                $isLocalOnlyApproval
            ) {
                $pendingAssessment = \Schema::hasTable('pending_medical_assessments')
                    ? \App\Models\PendingMedicalAssessment::query()
                        ->where('reference_number', $referenceNumber)
                        ->latest()
                        ->first()
                    : null;

                if ($pendingAssessment && !$pendingAssessment->user_id) {
                    $pendingAssessment->user_id = $student->id;
                    $pendingAssessment->save();
                }

                $profile = $localOnlyProfile ?: HealthProfile::firstOrNew(['user_id' => $student->id]);
                $profile->student_id = (string) ($student->student_id ?: $studentId);
                $profile->student_number = (string) ($student->student_number ?: '');
                $profile->reference_number = $referenceNumber;
                $profile->course_college = (string) ($profile->course_college ?: $student->course);
                $profile->birthday = $profile->birthday ?: $student->DOB;
                $profile->sex = (string) ($profile->sex ?: $student->gender);
                $profile->med_cert_findings = $findingsStatus;
                if (\Schema::hasColumn('health_profiles', 'final_review_findings_status')) {
                    $profile->final_review_findings_status = $findingsStatus;
                }
                $profile->xray_findings = trim((string) $profile->xray_findings) !== ''
                    ? $profile->xray_findings
                    : ($findingsStatus === 'No Findings / Normal' ? 'Normal' : 'With Findings');
                $profile->height = $height;
                $profile->weight = $weight;
                $profile->blood_pressure = $bloodPressure;
                $profile->pulse_rate = $pulseRate;
                $profile->respiratory_rate = $respiratoryRate;
                $profile->temperature = $temperature;
                $profile->covid_positive = $covidPositive;
                $profile->covid_positive_date = $covidPositiveDate;
                $profile->medical_certificate_issued_by = $profile->doctor_name;
                $profile->medical_certificate_issued_at = $profile->med_cert_date;
                $profile->chest_xray_result_text = $this->normalizeMedicalAssessmentXrayResult($profile->xray_findings);
                $profile->chest_xray_date = $profile->xray_date;
                $profile->assessment_date = $hasPendingFinding ? $profile->assessment_date : now()->toDateString();
                $profile->clearance_status = $clearanceStatus;
                $profile->pending_reason = $hasPendingFinding
                    ? trim(implode('; ', $pendingReasons)
                        . ($conditionRemarks !== '' ? "\n" . $conditionRemarks : ''))
                    : null;
                $profile->medical_condition_remarks = $hasMedicalCondition
                    ? trim($medicalCondition !== '' ? $medicalCondition : 'With findings')
                    : null;
                $profile->referral_details = $referralDetails;
                $profile->assessment_remarks = !$hasPendingFinding && $medAssessmentRemarks !== ''
                    ? $medAssessmentRemarks
                    : $profile->assessment_remarks;
                $profile->med_assessment_remarks = $medAssessmentRemarks !== ''
                    ? $medAssessmentRemarks
                    : null;
                $profile->has_illness = $hasMedicalCondition ? 'Yes' : ($profile->has_illness ?: 'No');
                $profile->other_illness = $hasMedicalCondition ? $medicalCondition : $profile->other_illness;
                $profile->physical_assessment_status = $hasPendingFinding
                    ? 'Not Yet Conducted'
                    : 'Completed / Passed';
                $profile->documents_valid = !$hasPendingFinding;
                $profile->resubmission_required_documents = $hasIncompleteRequirements
                    ? $resubmissionRequiredDocuments
                    : null;
                $profile->resubmission_requested_at = $hasIncompleteRequirements
                    ? now()
                    : null;
                $approvalDate = $hasPendingFinding ? null : now();
                $profile->verified_at = $approvalDate;
                $profile->review_closed_at = $hasPendingFinding ? null : $approvalDate;
                $profile->approved_by_user_id = $hasPendingFinding ? null : auth()->id();
                $profile->puptas_sync_status = null;
                $profile->puptas_synced_at = null;
                $profile->puptas_sync_message = $webhookResult['message'] ?? null;
                $profile->final_review_draft_data = null;

                if (!$profile->medical_assessment_upload && $pendingAssessment) {
                    $profile->medical_assessment_upload = $pendingAssessment->file_path;
                }

                $profile->save();

                if (!$hasPendingFinding) {
                    $profile->medical_assessment_upload = $this->generateMedicalAssessmentCopy($profile);
                    $profile->save();
                    $approvedSubmission = app(HealthFormPdfSnapshotService::class)->saveApprovedSnapshot($profile->fresh('user'));
                    $approvedSubmission->forceFill([
                        'approved_by_user_id' => auth()->id(),
                        'status_changed_by_user_id' => auth()->id(),
                    ])->save();
                }

                $student->is_health_profile_completed = $hasPendingFinding ? 0 : 1;
                $student->save();

                return $profile;
            });

            try {
                $issuanceService = app(MarClearanceIssuanceService::class);
                $issuanceService->syncApprovedHealthProfileForWorkflow(
                    $profile->fresh('user'),
                    MarClearanceSubcategorySource::APPLICANT_FINAL_REVIEW,
                    !$hasPendingFinding
                );
            } catch (\Throwable $exception) {
                Log::warning('Applicant MAR issuance synchronization failed.', [
                    'health_profile_id' => $profile->id,
                    'reference_number' => SensitiveLogRedactor::identifier($referenceNumber),
                    'clearance_status' => $clearanceStatus,
                    ...SensitiveLogRedactor::exceptionContext($exception),
                ]);
            }

            if (!$isLocalOnlyApproval && !$hasPendingFinding) {
                $profile->puptas_sync_status = 'syncing';
                $profile->puptas_sync_message = 'Local approval saved. Syncing approved health clearance to PUPTAS.';
                $profile->puptas_synced_at = null;
                $profile->save();

                $webhookResult = $webhookService->sendMedicalClearance(
                    $referenceNumber,
                    $idpStudentId,
                    true
                );

                $profile->puptas_sync_status = ($webhookResult['success'] ?? false) ? 'synced' : 'failed';
                $profile->puptas_synced_at = ($webhookResult['success'] ?? false) ? now() : null;
                $profile->puptas_sync_message = $webhookResult['message'] ?? null;
                $profile->save();
            }

            Log::info('Applicant reference decision saved', [
                'reference_number' => SensitiveLogRedactor::identifier($referenceNumber),
                'student_id' => SensitiveLogRedactor::identifier($studentId),
                'health_profile_id' => $profile->id,
                'clearance_status' => $clearanceStatus,
                'webhook_success' => (bool) ($webhookResult['success'] ?? false),
                'user_id' => auth()->id(),
            ]);

            if ($hasPendingFinding && $needsHealthFormCorrection) {
                $submission = HealthFormSubmission::query()
                    ->where(function ($query) use ($profile) {
                        $query->where('health_profile_id', $profile->id)
                            ->orWhere('user_id', $profile->user_id);
                    })
                    ->whereNull('approved_at')
                    ->whereIn('status', [
                        HealthFormSubmission::STATUS_SUBMITTED,
                        HealthFormSubmission::STATUS_NEEDS_CORRECTION,
                    ])
                    ->latest('submitted_at')
                    ->latest('approved_at')
                    ->latest('id')
                    ->first();

                if ($submission) {
                    $submission->status = HealthFormSubmission::STATUS_NEEDS_CORRECTION;
                    $submission->approved_at = null;
                    $submission->status_changed_by_user_id = auth()->id();
                    $submission->save();
                }
            }

            ActivityLog::create([
                'user_id' => auth()->id(),
                'user_name' => auth()->user()?->name ?? auth()->user()?->email ?? 'System',
                'user_role' => strtolower((string) (auth()->user()?->user_role ?? '')),
                'action' => $hasPendingFinding ? 'Applicant Pending Compliance' : 'Applicant Approval',
                'module' => 'Patient Intake',
                'event_type' => $hasPendingFinding ? 'applicant_pending_compliance' : 'applicant_approval',
                'description' => $hasPendingFinding
                    ? 'Applicant set to pending compliance.'
                    : 'Applicant approved.',
                'route_name' => optional($request->route())->getName(),
                'http_method' => 'POST',
                'request_path' => '/' . ltrim((string) $request->path(), '/'),
                'status_code' => 200,
                'subject_type' => HealthProfile::class,
                'subject_id' => (string) $profile->id,
                'metadata' => [
                    'reference_number' => SensitiveLogRedactor::identifier($referenceNumber),
                    'student_id' => SensitiveLogRedactor::identifier($studentId),
                    'health_profile_id' => $profile->id,
                    'clearance_status' => $clearanceStatus,
                    'findings_status' => $findingsStatus,
                    'has_pending_reasons' => filled($pendingReasons),
                    'webhook_status' => ($webhookResult['success'] ?? false) ? 'success' : 'failed',
                    'lookup_source' => $isLocalOnlyApproval ? 'local_employee_reference' : 'puptas',
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);

            $redirectUrl = route('admin.health_records')
                . ($hasPendingFinding
                    ? '?tab=pending_conditional&highlight_health=' . $profile->id
                    : '?highlight_health=' . $profile->id);

            return response()->json([
                'success' => true,
                'status' => $clearanceStatus,
                'message' => $hasPendingFinding
                    ? 'Applicant saved under Pending Compliance.'
                    : (($webhookResult['success'] ?? false)
                        ? 'Applicant approved and synced to PUPTAS.'
                        : 'Applicant approved locally. PUPTAS sync still needs attention.'),
                'redirect_url' => $redirectUrl,
                'webhook_synced' => (bool) ($webhookResult['success'] ?? false),
                'lookup_source' => $isLocalOnlyApproval ? 'local_employee_reference' : 'puptas',
                'evaluation_source_type' => $hasPendingFinding ? null : 'applicant_approval',
                'evaluation_source_id' => $hasPendingFinding ? null : $profile->id,
            ]);
        } catch (\Exception $e) {
            Log::error('Applicant approval exception', [
                'reference_number' => SensitiveLogRedactor::identifier((string) $request->input('reference_number')),
                'user_id' => auth()->id(),
                ...SensitiveLogRedactor::exceptionContext($e),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'An error occurred during approval. Please try again.'
            ], 500);
        }
    }

    public function saveStudentAssessment(Request $request)
    {
        try {
            $validated = $request->validate([
                'reference_number' => ['required', 'string', 'max:120'],
                'findings_status' => ['nullable', 'string', 'in:No Findings / Normal,With Findings'],
                'clearance_decision' => ['nullable', 'string', 'in:approve,pending'],
                'has_medical_condition' => ['nullable', 'boolean'],
                'medical_condition' => ['nullable', 'string', 'max:1000'],
                'referral_required' => ['nullable', 'boolean'],
                'referral_to' => ['nullable', 'string', 'max:255'],
                'referral_notes' => ['nullable', 'string', 'max:2000'],
                'condition_remarks' => ['nullable', 'string', 'max:2000'],
                'med_assessment_remarks' => ['nullable', 'string', 'max:2000'],
                'height' => ['nullable', 'string', 'max:20'],
                'weight' => ['nullable', 'numeric', 'min:1', 'max:1100'],
                'blood_pressure' => ['nullable', 'string', 'max:20', 'regex:/^\d{2,3}\s*\/\s*\d{2,3}$/'],
                'pulse_rate' => ['nullable', 'integer', 'min:1', 'max:300'],
                'respiratory_rate' => ['nullable', 'integer', 'min:1', 'max:120'],
                'temperature' => ['nullable', 'numeric', 'min:30', 'max:45'],
                'covid_positive' => ['nullable', 'string', 'in:Yes,No'],
                'covid_positive_date' => ['nullable', 'date'],
            ]);

            $referenceNumber = trim((string) $validated['reference_number']);
            $referralRequired = ($validated['findings_status'] ?? '') === 'With Findings'
                && $request->boolean('referral_required');
            $referralTo = trim((string) ($validated['referral_to'] ?? ''));
            if ($referralRequired && $referralTo === '') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'referral_to' => ['Please enter the referral destination.'],
                ]);
            }
            $referralDetails = $referralRequired
                ? [
                    'required' => true,
                    'referred_to' => $referralTo,
                    'notes' => trim((string) ($validated['referral_notes'] ?? '')),
                ]
                : null;
            $healthProfile = $this->findHealthProfileByReference($referenceNumber);
            $student = $healthProfile?->user
                ?: $this->findUserByEmployeeIdNumber($referenceNumber)
                ?: $this->findUserByIdentifier($referenceNumber);

            $student?->loadMissing('healthProfile', 'dependentProfile', 'employeeHealthProfile');
            $isAssessmentPatient = $student
                && (
                    $this->isStudentOjtHealthProfileUser($student)
                    || $this->isDependentHealthProfileUser($student)
                );

            if (!$isAssessmentPatient) {
                return response()->json([
                    'success' => false,
                    'message' => 'Patient health profile was not found for that Patient ID Number.',
                ], 404);
            }

            $dependentMarkers = strtolower(trim(implode(' ', array_filter([
                (string) ($student->user_type ?? ''),
                (string) ($student->user_role ?? ''),
                (string) ($student->idp_role ?? ''),
            ]))));
            $employeeHealthProfile = \Schema::hasTable('health_profile_emp')
                ? EmployeeHealthProfile::query()->where('user_id', $student->id)->latest('id')->first()
                : null;
            $isDependentAssessment = $student->clinicAccountTypeKey() === 'dependent'
                || (bool) $student->dependentProfile
                || str_contains($dependentMarkers, 'dependent')
                || strtolower(trim((string) $employeeHealthProfile?->health_form_category)) === 'dependent';
            if ($isDependentAssessment && !$employeeHealthProfile) {
                return response()->json([
                    'success' => false,
                    'message' => 'The dependent health form record was not found. Please verify the dependent record before saving the assessment.',
                ], 404);
            }

            if (!$this->hasSubmittedClinicHealthForm($isDependentAssessment ? $employeeHealthProfile : ($healthProfile ?: $student->healthProfile))) {
                return $this->healthFormNotSubmittedResponse();
            }
            $pendingSubmission = $this->requireReviewableClinicSubmission($isDependentAssessment ? $employeeHealthProfile : ($healthProfile ?: $student->healthProfile));
            if (data_get($pendingSubmission->profile_snapshot, 'medical_certificate_request.purpose')
                && !optional($request->user())->canAccessPermission('walkin.final_review')) {
                return response()->json(['success' => false,
                    'message' => 'Medical certificate requests require Super Admin approval. Save the assessment as a draft instead.'], 403);
            }
            $clearanceInput = app(\App\Services\MedicalClearanceService::class)->approvalInput($request,
                ($validated['clearance_decision'] ?? '') === 'approve', $isDependentAssessment || $student->clinicAccountTypeKey() === 'student');
            $issuedMedicalClearance = null;

            $dependentExam = [];
            if ($isDependentAssessment) {
                $dependentExam = $request->validate([
                    'employee_exam_distress' => ['nullable', 'string', 'in:not_in_distress,in_distress'],
                    'employee_exam_height' => ['required', 'string', 'max:20'],
                    'employee_exam_weight' => ['required', 'numeric', 'min:1', 'max:1100'],
                    'employee_exam_bmi' => ['nullable', 'string', 'max:20'],
                    'employee_exam_bp' => ['required', 'string', 'max:20', 'regex:/^\d{2,3}\s*\/\s*\d{2,3}$/'],
                    'employee_exam_hr' => ['required', 'integer', 'min:1', 'max:300'],
                    'employee_exam_rr' => ['required', 'integer', 'min:1', 'max:120'],
                    'employee_exam_temperature' => ['required', 'numeric', 'min:30', 'max:45'],
                    'employee_exam_head' => ['nullable', 'array'],
                    'employee_exam_head.*' => ['string', 'in:wound,mass,alopecia'],
                    'employee_exam_eyes' => ['nullable', 'array'],
                    'employee_exam_eyes.*' => ['string', 'in:without_glasses,with_glasses,anicteric_sclera,pink_palpebral_conjunctiva'],
                    'employee_exam_ears' => ['nullable', 'array'],
                    'employee_exam_ears.*' => ['string', 'in:no_gross_deformity,no_discharge'],
                    'employee_exam_throat' => ['nullable', 'array'],
                    'employee_exam_throat.*' => ['string', 'in:no_tpc,no_mass,no_lymphadenopathy'],
                    'employee_exam_chest_lungs' => ['nullable', 'string', 'in:normal,wheeze,rales'],
                    'employee_exam_chest_xray' => ['nullable', 'string', 'in:normal,with_findings,na'],
                    'employee_exam_breast' => ['nullable', 'array'],
                    'employee_exam_breast.*' => ['string', 'in:normal'],
                    'employee_exam_heart_murmur' => ['nullable', 'string', 'in:present,absent,na'],
                    'employee_exam_heart_rhythm' => ['nullable', 'string', 'in:regular,irregular,na'],
                    'employee_exam_abdomen' => ['nullable', 'array'],
                    'employee_exam_abdomen.*' => ['string', 'in:normal'],
                    'employee_exam_last_menstruation' => ['nullable', 'date'],
                    'employee_exam_extremities' => ['nullable', 'array'],
                    'employee_exam_extremities.*' => ['string', 'in:no_deformities'],
                    'employee_exam_vertebral_column' => ['nullable', 'string', 'in:normal,with_deformity'],
                    'employee_exam_skin' => ['nullable', 'array'],
                    'employee_exam_skin.*' => ['string', 'in:pallor,rashes,lesions'],
                    'employee_exam_scars' => ['nullable', 'string', 'in:absent,present'],
                    'employee_exam_working_impression' => ['nullable', 'string', 'max:2000'],
                    'employee_exam_fit' => ['nullable', 'string', 'in:Fit for Work,Fit for School,Fit for Duty,Fit for Internship,Fit for Clinic Duty,Others'],
                    'employee_exam_fit_other' => ['nullable', 'string', 'max:255'],
                    'employee_exam_for_work_up' => ['nullable', 'string', 'max:2000'],
                    'employee_exam_referred_to' => ['nullable', 'array'],
                    'employee_exam_referred_to.*' => ['string', 'in:cardio,derma,ent,optha,pulmo'],
                    'employee_exam_referred_to_others' => ['nullable', 'string', 'max:255'],
                    'employee_exam_follow_up_on' => ['nullable', 'date'],
                ]);
            }

            $assessmentWorkflow = $this->isDependentHealthProfileUser($student)
                ? MarClearanceSubcategorySource::PATIENT_INTAKE
                : MarClearanceSubcategorySource::STUDENT_NURSE_REVIEW;
            $healthProfile = $healthProfile ?: $this->ensureWalkinHealthProfile($student);

            $height = null;
            $heightInput = trim((string) ($validated['height'] ?? ''));
            if ($heightInput !== '') {
                $height = $this->normalizeHeightToDecimalFeet($heightInput);
                if ($height === null) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'height' => ['Height must use feet and inches, e.g., 5\'6". Valid range: 1\'0"-10\'0".'],
                    ]);
                }
            }

            $profile = DB::transaction(function () use ($student, $healthProfile, $referenceNumber, $validated, $height, $heightInput, $referralDetails, $employeeHealthProfile, $isDependentAssessment, $dependentExam, $clearanceInput, &$issuedMedicalClearance) {
                $reviewProfile = $isDependentAssessment ? $employeeHealthProfile : $healthProfile;
                $reviewProfile->newQuery()->whereKey($reviewProfile->id)->lockForUpdate()->firstOrFail();
                $reviewSubmission = $this->requireReviewableClinicSubmission($reviewProfile);
                $profile = $healthProfile ?: HealthProfile::firstOrNew(['user_id' => $student->id]);
                $profile->user_id = $student->id;
                $profile->student_id = (string) ($profile->student_id ?: $student->student_id ?: $referenceNumber);
                $profile->student_number = (string) ($profile->student_number ?: $student->student_number ?: $referenceNumber);
                $profile->reference_number = (string) ($profile->reference_number ?: $student->reference_number ?: $student->student_number ?: $referenceNumber);
                $profile->course_college = (string) ($profile->course_college ?: ($student->course ?? ''));
                $profile->birthday = $profile->birthday ?: $student->DOB;
                $profile->sex = (string) ($profile->sex ?: $student->gender);

                $hasAssessmentValue = false;
                $setIfPresent = function (string $inputKey, string $profileKey, callable $normalize = null) use ($validated, $profile, &$hasAssessmentValue): void {
                    if (!array_key_exists($inputKey, $validated)) {
                        return;
                    }

                    $value = $validated[$inputKey];
                    if (is_string($value)) {
                        $value = trim($value);
                    }
                    if ($value === '') {
                        $value = null;
                    }

                    $profile->{$profileKey} = $normalize && $value !== null ? $normalize($value) : $value;
                    if ($value !== null) {
                        $hasAssessmentValue = true;
                    }
                };

                if ($heightInput !== '') {
                    $profile->height = $height;
                    $hasAssessmentValue = true;
                }
                $setIfPresent('weight', 'weight');
                $setIfPresent('blood_pressure', 'blood_pressure', fn ($value) => preg_replace('/\s+/', '', (string) $value));
                $setIfPresent('pulse_rate', 'pulse_rate', fn ($value) => (int) $value);
                $setIfPresent('respiratory_rate', 'respiratory_rate', fn ($value) => (int) $value);
                $setIfPresent('temperature', 'temperature', fn ($value) => (float) $value);
                $setIfPresent('covid_positive', 'covid_positive');
                $setIfPresent('covid_positive_date', 'covid_positive_date');

                $findingsStatus = trim((string) ($validated['findings_status'] ?? ''));
                if ($findingsStatus !== '') {
                    $profile->med_cert_findings = $findingsStatus;
                    if (trim((string) $profile->xray_findings) === '') {
                        $profile->xray_findings = $findingsStatus === 'No Findings / Normal' ? 'Normal' : 'With Findings';
                    }
                    $hasAssessmentValue = true;
                }

                $medicalCondition = trim((string) ($validated['medical_condition'] ?? ''));
                $hasMedicalCondition = (bool) ($validated['has_medical_condition'] ?? false) && $medicalCondition !== '';
                if ($hasMedicalCondition) {
                    $profile->has_illness = 'Yes';
                    $profile->other_illness = $medicalCondition;
                    $profile->medical_condition_remarks = $medicalCondition;
                    $hasAssessmentValue = true;
                }

                if (array_key_exists('referral_required', $validated)) {
                    $profile->referral_details = $referralDetails;
                    $hasAssessmentValue = $hasAssessmentValue || $referralDetails !== null;
                }

                $medAssessmentRemarks = trim((string) ($validated['med_assessment_remarks'] ?? ''));
                $conditionRemarks = trim((string) ($validated['condition_remarks'] ?? ''));
                if ($medAssessmentRemarks !== '') {
                    $profile->med_assessment_remarks = $medAssessmentRemarks;
                    $profile->assessment_remarks = $medAssessmentRemarks;
                    $hasAssessmentValue = true;
                } elseif ($conditionRemarks !== '') {
                    $profile->assessment_remarks = $conditionRemarks;
                    $hasAssessmentValue = true;
                }

                $clearanceDecision = trim((string) ($validated['clearance_decision'] ?? ''));
                if ($clearanceDecision === 'approve') {
                    $profile->clearance_status = 'Fully Cleared';
                    $profile->clearance_revoked_at = null;
                    $profile->documents_valid = true;
                    $profile->verified_at = now();
                    $profile->review_closed_at = now();
                    $profile->approved_by_user_id = auth()->id();
                    $profile->pending_reason = null;
                    $hasAssessmentValue = true;

                    if ($isDependentAssessment && $employeeHealthProfile) {
                        $employeeHealthProfile->clearance_status = 'Fully Cleared';
                        $employeeHealthProfile->submission_status = 'approved';
                        $employeeHealthProfile->documents_valid = true;
                        $employeeHealthProfile->verified_at = now();
                        $employeeHealthProfile->certified_at = $employeeHealthProfile->certified_at ?: now();
                        $employeeHealthProfile->approved_by_user_id = auth()->id();
                        $employeeHealthProfile->pending_reason = null;
                    }

                    $student->is_health_profile_completed = 1;
                    $student->save();
                } elseif ($clearanceDecision === 'pending') {
                    $profile->clearance_status = 'Pending/Conditional';
                    $profile->clearance_revoked_at = null;
                    $profile->documents_valid = false;
                    $profile->verified_at = null;
                    $profile->approved_by_user_id = null;
                    $profile->pending_reason = $conditionRemarks !== '' ? $conditionRemarks : $medAssessmentRemarks;
                    $hasAssessmentValue = true;

                    if ($isDependentAssessment && $employeeHealthProfile) {
                        $employeeHealthProfile->clearance_status = 'Pending/Conditional';
                        $employeeHealthProfile->submission_status = 'pending';
                        $employeeHealthProfile->documents_valid = false;
                        $employeeHealthProfile->verified_at = null;
                        $employeeHealthProfile->approved_by_user_id = null;
                        $employeeHealthProfile->pending_reason = $conditionRemarks !== '' ? $conditionRemarks : $medAssessmentRemarks;
                    }
                }

                if ($hasAssessmentValue) {
                    $profile->assessment_date = $profile->assessment_date ?: now()->toDateString();
                    $profile->physical_assessment_status = $profile->physical_assessment_status ?: 'Patient Assessment Saved';
                }

                $profile->final_review_draft_data = null;
                $profile->save();

                if (!$isDependentAssessment && ($validated['clearance_decision'] ?? '') === 'approve') {
                    $approvedSubmission = app(HealthFormPdfSnapshotService::class)->saveApprovedSnapshot(
                        $profile->fresh('user'), category: $reviewSubmission->category, targetSubmission: $reviewSubmission
                    );
                    $approvedSubmission->forceFill([
                        'approved_by_user_id' => auth()->id(),
                        'status_changed_by_user_id' => auth()->id(),
                    ])->save();
                }

                if ($isDependentAssessment && $employeeHealthProfile) {
                    $employeeHealthProfile->vital_signs_distress_status = $this->formatEmployeeExamValue($dependentExam['employee_exam_distress'] ?? null);
                    $employeeHealthProfile->height = trim((string) $dependentExam['employee_exam_height']);
                    $employeeHealthProfile->weight = (string) $dependentExam['employee_exam_weight'];
                    $employeeHealthProfile->bmi = trim((string) ($dependentExam['employee_exam_bmi'] ?? '')) ?: null;
                    $employeeHealthProfile->bp = preg_replace('/\s+/', '', (string) $dependentExam['employee_exam_bp']);
                    $employeeHealthProfile->hr = (string) $dependentExam['employee_exam_hr'];
                    $employeeHealthProfile->rr = (string) $dependentExam['employee_exam_rr'];
                    $employeeHealthProfile->temperature = (string) $dependentExam['employee_exam_temperature'];
                    $employeeHealthProfile->head_findings = $this->formatEmployeeExamArray($dependentExam['employee_exam_head'] ?? []);
                    $employeeHealthProfile->eyes_findings = $this->formatEmployeeExamArray($dependentExam['employee_exam_eyes'] ?? []);
                    $employeeHealthProfile->ears_findings = $this->formatEmployeeExamArray($dependentExam['employee_exam_ears'] ?? []);
                    $employeeHealthProfile->throat_findings = $this->formatEmployeeExamArray($dependentExam['employee_exam_throat'] ?? []);
                    $employeeHealthProfile->chest_lungs_findings = $this->formatEmployeeExamArray($dependentExam['employee_exam_chest_lungs'] ?? []);
                    $employeeHealthProfile->chest_xray_result = $this->formatEmployeeExamValue($dependentExam['employee_exam_chest_xray'] ?? null);
                    $employeeHealthProfile->breast_findings = $this->formatEmployeeExamValue(collect($dependentExam['employee_exam_breast'] ?? [])->first());
                    $employeeHealthProfile->heart_murmur = $this->formatEmployeeExamValue($dependentExam['employee_exam_heart_murmur'] ?? null);
                    $employeeHealthProfile->heart_rhythm = $this->formatEmployeeExamValue($dependentExam['employee_exam_heart_rhythm'] ?? null);
                    $employeeHealthProfile->abdomen_findings = $this->formatEmployeeExamValue(collect($dependentExam['employee_exam_abdomen'] ?? [])->first());
                    $employeeHealthProfile->genito_urinary_date_lmp = $dependentExam['employee_exam_last_menstruation'] ?? null;
                    $employeeHealthProfile->extremities_findings = $this->formatEmployeeExamValue(collect($dependentExam['employee_exam_extremities'] ?? [])->first());
                    $employeeHealthProfile->vertebral_column_findings = $this->formatEmployeeExamValue($dependentExam['employee_exam_vertebral_column'] ?? null);
                    $employeeHealthProfile->skin_findings = $this->formatEmployeeExamArray($dependentExam['employee_exam_skin'] ?? []);
                    if (\Schema::hasColumn('health_profile_emp', 'scars_findings')) {
                        $employeeHealthProfile->scars_findings = $this->formatEmployeeExamValue($dependentExam['employee_exam_scars'] ?? null);
                    }
                    $employeeHealthProfile->working_impression = trim((string) ($dependentExam['employee_exam_working_impression'] ?? '')) ?: null;
                    $fitStatus = trim((string) ($dependentExam['employee_exam_fit'] ?? ''));
                    $fitOther = trim((string) ($dependentExam['employee_exam_fit_other'] ?? ''));
                    $employeeHealthProfile->fit_status = $fitStatus === 'Others' && $fitOther !== ''
                        ? 'Others: ' . $fitOther
                        : ($fitStatus ?: null);
                    $employeeHealthProfile->for_work_up = trim((string) ($dependentExam['employee_exam_for_work_up'] ?? '')) ?: null;
                    $employeeHealthProfile->referred_to = $this->formatEmployeeExamArray($dependentExam['employee_exam_referred_to'] ?? []);
                    $employeeHealthProfile->referred_to_others = trim((string) ($dependentExam['employee_exam_referred_to_others'] ?? '')) ?: null;
                    $employeeHealthProfile->follow_up_on = $dependentExam['employee_exam_follow_up_on'] ?? null;
                    $employeeHealthProfile->save();

                    if ($clearanceDecision === 'approve') {
                        $this->generateEmployeeHealthFormPdf($employeeHealthProfile);
                        app(EmployeeHealthFormHistoryService::class)->finalizeLatestSubmission($employeeHealthProfile->fresh(['user', 'approvedBy']));
                        HealthProfileCorrectionRequest::query()
                            ->where('employee_health_profile_id', $employeeHealthProfile->id)
                            ->where('health_form_submission_id', $reviewSubmission->id)
                            ->whereIn('status', [
                                HealthProfileCorrectionRequest::STATUS_PENDING,
                                HealthProfileCorrectionRequest::STATUS_SUBMITTED,
                                HealthProfileCorrectionRequest::STATUS_UNDER_REVIEW,
                            ])->update([
                                'status' => HealthProfileCorrectionRequest::STATUS_APPROVED,
                                'reviewed_at' => now(), 'reviewed_by_user_id' => auth()->id(),
                            ]);
                    }
                }

                if ($clearanceInput) {
                    $issuedMedicalClearance = app(\App\Services\MedicalClearanceService::class)->issueForApproval(
                        $isDependentAssessment ? 'employee' : 'student',
                        $isDependentAssessment ? $employeeHealthProfile->id : $profile->id,
                        $clearanceInput, auth()->user()
                    );
                }

                return $profile;
            });

            // Re-read this outside the transaction for the MAR synchronization below.
            $clearanceDecision = trim((string) ($validated['clearance_decision'] ?? ''));
            if ($clearanceDecision !== '') {
                try {
                    $studentIssuanceService = app(MarClearanceIssuanceService::class);
                    $studentIssuanceService->syncApprovedHealthProfileForWorkflow(
                        $profile->fresh('user'),
                        $assessmentWorkflow,
                        $clearanceDecision === 'approve'
                    );
                } catch (\Throwable $exception) {
                    Log::warning('Student MAR issuance synchronization failed.', [
                        'health_profile_id' => $profile->id,
                        'reference_number' => SensitiveLogRedactor::identifier($referenceNumber),
                        'clearance_status' => $profile->clearance_status,
                        ...SensitiveLogRedactor::exceptionContext($exception),
                    ]);
                }
            }

            ActivityLog::create([
                'user_id' => auth()->id(),
                'user_name' => auth()->user()?->name ?? auth()->user()?->email ?? 'System',
                'user_role' => strtolower((string) (auth()->user()?->user_role ?? '')),
                'action' => $isDependentAssessment ? 'Dependent Assessment Saved' : 'Student/OJT Assessment Saved',
                'module' => 'Patient Intake',
                'event_type' => $isDependentAssessment ? 'dependent_assessment_saved' : 'student_assessment_saved',
                'description' => $isDependentAssessment ? 'Dependent assessment saved.' : 'Student/OJT assessment saved.',
                'route_name' => optional($request->route())->getName(),
                'http_method' => 'POST',
                'request_path' => '/' . ltrim((string) $request->path(), '/'),
                'status_code' => 200,
                'subject_type' => HealthProfile::class,
                'subject_id' => (string) $profile->id,
                'metadata' => [
                    'reference_number' => SensitiveLogRedactor::identifier($referenceNumber),
                    'health_profile_id' => $profile->id,
                    'clearance_status' => $profile->clearance_status,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);

            return response()->json([
                'success' => true,
                'message' => $isDependentAssessment
                    ? 'Dependent assessment saved.'
                    : ($clearanceDecision === 'approve'
                        ? ($issuedMedicalClearance
                            ? 'Student/OJT Health Form approved and Medical Certificate issued.'
                            : 'Student/OJT Health Form approved. No Medical Certificate was issued.')
                        : 'Student/OJT assessment saved.'),
                'medical_clearance_issued' => (bool) $issuedMedicalClearance,
                'medical_clearance_url' => $issuedMedicalClearance ? route('admin.medical_clearances.show', [
                    $isDependentAssessment ? 'employee' : 'student',
                    $isDependentAssessment ? $employeeHealthProfile->id : $profile->id,
                    $issuedMedicalClearance->id,
                ]) : null,
                'status' => $profile->clearance_status,
                'health_profile_id' => $profile->id,
                'evaluation_source_type' => !$isDependentAssessment && $clearanceDecision === 'approve' ? 'student_approval' : null,
                'evaluation_source_id' => !$isDependentAssessment && $clearanceDecision === 'approve' ? $profile->id : null,
                'assessment_review' => $this->healthProfileAssessmentReview($profile->fresh()),
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Please check the student assessment details.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Student/OJT assessment save exception', [
                'reference_number' => SensitiveLogRedactor::identifier((string) $request->input('reference_number')),
                'user_id' => auth()->id(),
                ...SensitiveLogRedactor::exceptionContext($e),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to save the student/OJT assessment right now.',
            ], 500);
        }
    }

    private function linkPendingMedicalAssessments(User $user, string $email): void
    {
        if (!class_exists('App\Models\PendingMedicalAssessment')) {
            return;
        }

        try {
            $pendingAssessments = \App\Models\PendingMedicalAssessment::where('email', $email)
                ->whereNull('user_id')
                ->get();

            foreach ($pendingAssessments as $assessment) {
                $assessment->update(['user_id' => $user->id]);

                \Log::info('Linked pending medical assessment to user', [
                    'user_id' => $user->id,
                    'assessment_id' => $assessment->id,
                    'reference_number' => SensitiveLogRedactor::identifier((string) $assessment->reference_number),
                    'email' => SensitiveLogRedactor::email($email),
                ]);
            }
        } catch (\Exception $e) {
            \Log::warning('Failed to link pending medical assessments', [
                'user_id' => $user->id,
                'email' => SensitiveLogRedactor::email($email),
                ...SensitiveLogRedactor::exceptionContext($e),
            ]);
        }
    }
}
