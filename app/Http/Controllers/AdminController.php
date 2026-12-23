<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\EmergencyAccount;
use App\Models\Announcement;
use App\Models\Faq;
use App\Models\Appointment;
use App\Models\ActivityLog;
use App\Models\Consultation;
use App\Models\ClinicServiceOption;
use App\Models\MarClearanceType;
use App\Models\MarClearanceSubcategory;
use App\Models\HealthFormSubmission;
use App\Models\HealthFormCategory;
use App\Models\HealthProfileCorrectionRequest;
use App\Models\InventoryMovement;
use App\Models\AppointmentInventoryIssuance;
use App\Services\AppointmentInventoryDispensing;
use App\Models\Item;
use App\Models\MedicineType;
use App\Models\Setting;
use App\Models\SystemSetting;
use App\Models\Admin;
use App\Models\AdminHub;
use App\Services\FacultySyncService;
use App\Services\AnnouncementContent;
use App\Services\GuisisApiService;
use App\Services\HealthFileStorage;
use App\Services\HealthFormPdfSnapshotService;
use App\Services\EmployeeHealthFormHistoryService;
use App\Services\HealthProfileSnapshotService;
use App\Services\HealthRecordHistoryService;
use App\Services\InventoryImportAnalyzer;
use App\Services\InventoryDataNormalizer;
use App\Services\PuptasWebhookService;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Response; 
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use App\Models\HealthProfile;
use App\Models\StudentMedicalAssessment;
use App\Models\EmployeeHealthProfile;
use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Models\IntegrationClient;
use App\Services\StudentNotificationMailer;
use App\Services\EmergencyTwoFactorService;
use App\Services\MarClearanceIssuanceService;
use App\Support\SensitiveLogRedactor;
use App\Support\ClinicBranding;

class AdminController extends Controller
{
    private function healthFiles(): HealthFileStorage
    {
        return app(HealthFileStorage::class);
    }

    private function shouldGenerateStudentDeclarationTemplate(?HealthProfile $healthProfile, ?string $category = null, ?string $referenceNumber = null): bool
    {
        $category = strtolower(trim((string) ($category ?? $healthProfile?->health_form_category ?? '')));
        if ($category === '' || $category === 'general') {
            return false;
        }

        if (str_contains($category, 'ojt') || str_contains($category, 'on-the-job') || str_contains($category, 'student')) {
            return true;
        }

        $referenceNumber = strtoupper(trim((string) ($referenceNumber ?? $healthProfile?->reference_number ?? '')));
        $looksLikeApplicantReference = (bool) preg_match('/^\d{4}-\d{4}-\d{4}/', $referenceNumber)
            || (bool) preg_match('/^\d{4}-[A-Z]+-\d+/', $referenceNumber);

        return !$looksLikeApplicantReference
            && $referenceNumber !== ''
            && trim((string) ($healthProfile?->student_number ?? '')) !== '';
    }

    private function studentDeclarationPurposeText(?string $category, ?string $studentType = null): array
    {
        return app(\App\Services\StudentHealthDeclarationService::class)->purpose($category, $studentType);
    }

    private function updateCurrentHealthFormSubmissionStatus(HealthProfile $profile, string $status): ?HealthFormSubmission
    {
        $submission = HealthFormSubmission::query()
            ->where('health_profile_id', $profile->id)
            ->whereIn('status', [
                HealthFormSubmission::STATUS_SUBMITTED,
                HealthFormSubmission::STATUS_APPROVED,
                HealthFormSubmission::STATUS_NEEDS_CORRECTION,
            ])
            ->latest('id')
            ->lockForUpdate()
            ->first();

        if (!$submission) {
            return null;
        }

        $submission->status = $status;
        if ($status !== HealthFormSubmission::STATUS_APPROVED) {
            $submission->approved_at = null;
        }
        $submission->save();

        return $submission->fresh();
    }

    private function formatInventoryQuantity(float $value): string
    {
        $rounded = round($value, 6);
        if (abs($rounded - round($rounded)) < 0.00001) {
            return (string) (int) round($rounded);
        }

        return rtrim(rtrim(number_format($rounded, 6, '.', ''), '0'), '.');
    }

    private function applyHealthProfileUserTypeFilter($query, string $userTypeFilter): void
    {
        $userTypeFilter = strtolower(trim($userTypeFilter));

        if ($userTypeFilter === '') {
            return;
        }

        $roleAliases = [
            'applicant' => ['applicant', 'applicants'],
            'student' => ['student', 'students'],
            'faculty' => ['faculty'],
            'admin' => ['admin', 'superadmin', 'super_admin', 'clinic_staff', 'clinic staff', 'nurse'],
            'dependent' => ['dependent', 'dependents'],
        ];

        $aliases = $roleAliases[$userTypeFilter] ?? [$userTypeFilter];
        $adminHubEmails = $userTypeFilter === 'admin' ? $this->adminHubEmailSubquery() : null;

        if (in_array($userTypeFilter, ['faculty', 'admin', 'dependent'], true)) {
            $query->where(function ($recordQuery) use ($aliases, $userTypeFilter, $adminHubEmails) {
                $recordQuery->whereHas('user', function ($userQuery) use ($aliases) {
                    $userQuery->where(function ($builder) use ($aliases) {
                        foreach ($aliases as $alias) {
                            foreach (['user_type', 'user_role', 'idp_role'] as $roleColumn) {
                                $builder->orWhereRaw("LOWER(COALESCE({$roleColumn}, '')) LIKE ?", ['%' . $alias . '%']);
                            }
                        }
                    });
                });

                if ($userTypeFilter === 'admin') {
                    $recordQuery->orWhereHas('user.adminHubProfile');
                    if ($adminHubEmails) {
                        $recordQuery->orWhereHas('user', function ($userQuery) use ($adminHubEmails) {
                            $userQuery->whereIn('email', clone $adminHubEmails);
                        });
                    }
                }
            });

            return;
        }

        $studentNumberPattern = '^[0-9]{4}-[0-9]{5}-[A-Za-z]{2}-[0-9]+$';
        $issuedClearanceStatuses = ['Issued', 'Fully Cleared'];

        $realStudentNumberQuery = function ($builder) use ($studentNumberPattern): void {
            $builder->where(function ($numberQuery) use ($studentNumberPattern) {
                $numberQuery->whereNotNull('student_number')
                    ->where('student_number', '!=', '')
                    ->whereRaw('student_number REGEXP ?', [$studentNumberPattern]);
                })
                ->orWhereHas('user', function ($userQuery) use ($studentNumberPattern) {
                    $userQuery->whereNotNull('student_number')
                        ->where('student_number', '!=', '')
                        ->whereRaw('student_number REGEXP ?', [$studentNumberPattern]);
                });
        };

        if ($userTypeFilter === 'student') {
            $query->where(function ($builder) use ($realStudentNumberQuery) {
                $builder->where($realStudentNumberQuery);
            })
                ->where(function ($builder) use ($studentNumberPattern, $issuedClearanceStatuses) {
                    $builder->whereIn('clearance_status', $issuedClearanceStatuses)
                        ->orWhereNull('reference_number')
                        ->orWhere('reference_number', '')
                        ->orWhereRaw('UPPER(reference_number) LIKE ?', ['CLN-%'])
                        ->orWhereRaw('UPPER(reference_number) LIKE ?', ['LOC-%'])
                        ->orWhereRaw('UPPER(reference_number) LIKE ?', ['TEST-LOCAL%'])
                        ->orWhereRaw('reference_number REGEXP ?', [$studentNumberPattern]);
                });

            return;
        }

        if ($userTypeFilter === 'applicant') {
            $adminHubEmails = $this->adminHubEmailSubquery();
            $query->where(function ($missingNumberQuery) use ($studentNumberPattern, $adminHubEmails) {
                $missingNumberQuery
                    ->where(function ($profileNumberQuery) use ($studentNumberPattern) {
                        $profileNumberQuery->whereNull('student_number')
                            ->orWhere('student_number', '')
                            ->orWhereRaw('student_number NOT REGEXP ?', [$studentNumberPattern]);
                    })
                    ->whereDoesntHave('user', function ($userQuery) use ($studentNumberPattern) {
                        $userQuery->whereNotNull('student_number')
                            ->where('student_number', '!=', '')
                            ->whereRaw('student_number REGEXP ?', [$studentNumberPattern]);
                    })
                    ->whereDoesntHave('user', function ($userQuery) {
                        $userQuery->where(function ($roleQuery) {
                            foreach (['faculty', 'admin', 'superadmin', 'super_admin', 'clinic_staff', 'clinic staff', 'nurse', 'employee', 'non_teaching', 'staff'] as $role) {
                                foreach (['user_type', 'user_role', 'idp_role'] as $roleColumn) {
                                    $roleQuery->orWhereRaw("LOWER(COALESCE({$roleColumn}, '')) LIKE ?", ['%' . $role . '%']);
                                }
                            }
                        });
                    })
                    ->whereDoesntHave('user.adminHubProfile');

                if ($adminHubEmails) {
                    $missingNumberQuery->whereDoesntHave('user', function ($userQuery) use ($adminHubEmails) {
                        $userQuery->whereIn('email', clone $adminHubEmails);
                    });
                }
            });
        }
    }

    private function applyStaffHealthProfileUserTypeFilter($query, string $userTypeFilter): void
    {
        $userTypeFilter = strtolower(trim($userTypeFilter));

        if ($userTypeFilter === '') {
            return;
        }

        if (in_array($userTypeFilter, ['applicant', 'student'], true)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $roleAliases = [
            'faculty' => ['faculty'],
            'admin' => ['admin', 'superadmin', 'super_admin', 'clinic_staff', 'clinic staff', 'nurse'],
            'dependent' => ['dependent', 'dependents'],
        ];
        $aliases = $roleAliases[$userTypeFilter] ?? [$userTypeFilter];
        $adminHubEmails = $userTypeFilter === 'admin' ? $this->adminHubEmailSubquery() : null;

        $query->where(function ($recordQuery) use ($aliases, $userTypeFilter, $adminHubEmails) {
            $recordQuery->whereHas('user', function ($userQuery) use ($aliases) {
                $userQuery->where(function ($builder) use ($aliases) {
                    foreach ($aliases as $alias) {
                        foreach (['user_type', 'user_role', 'idp_role'] as $roleColumn) {
                            $builder->orWhereRaw("LOWER(COALESCE({$roleColumn}, '')) LIKE ?", ['%' . $alias . '%']);
                        }
                    }
                });
            });

            if ($userTypeFilter === 'admin') {
                $recordQuery->orWhereHas('user.adminHubProfile');
                if ($adminHubEmails) {
                    $recordQuery->orWhereHas('user', function ($userQuery) use ($adminHubEmails) {
                        $userQuery->whereIn('email', clone $adminHubEmails);
                    });
                }
            }
        });
    }

    private function healthRecordCourseChoices(\App\Services\HealthRecordCourseFilter $filter): array
    {
        $choices = [];
        foreach (['', 'student', 'applicant', 'faculty', 'admin', 'dependent'] as $type) {
            if ($type === '' || $type === 'dependent') {
                $options = $filter->options();
            } else {
                $health = HealthProfile::query()->notPulledOut();
                $this->applyHealthProfileUserTypeFilter($health, $type);
                $employees = null;
                if ($filter::isOfficeAudience($type)) {
                    $employees = EmployeeHealthProfile::query();
                    $this->applyStaffHealthProfileUserTypeFilter($employees, $type);
                }
                $options = $filter->scopedOptions($health, $employees, $type);
            }
            $choices[$type] = [
                'label' => $filter::fieldLabel($type),
                'placeholder' => $filter::placeholder($type),
                'options' => $options->map(fn ($value) => [
                    'value' => $value, 'label' => $filter::optionLabel($value, $type),
                ])->all(),
            ];
        }

        return $choices;
    }

    private function adminHubEmailSubquery()
    {
        if (!Schema::hasTable('admin_hub') || !AdminHub::hasColumn('email')) {
            return null;
        }

        $query = DB::table('admin_hub')
            ->select('email')
            ->whereNotNull('email')
            ->where('email', '!=', '');

        if (AdminHub::hasColumn('role')) {
            $query->whereIn('role', ['admin_designee', 'designee']);
        } elseif (AdminHub::hasColumn('access_level')) {
            $query->where('access_level', 'designee');
        }

        return $query;
    }

    private function attachAdminHubProfilesByEmail($records): void
    {
        if (!Schema::hasTable('admin_hub') || !AdminHub::hasColumn('email')) {
            return;
        }

        $users = collect($records)
            ->map(fn ($record) => $record->user ?? null)
            ->filter()
            ->unique('id')
            ->values();
        $emails = $users
            ->pluck('email')
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->filter()
            ->unique()
            ->values();

        if ($emails->isEmpty()) {
            return;
        }

        $profilesByEmail = AdminHub::query()
            ->whereIn(DB::raw('LOWER(email)'), $emails->all())
            ->orderBy('id')
            ->get()
            ->groupBy(fn (AdminHub $profile) => strtolower(trim((string) $profile->email)));

        foreach ($users as $user) {
            if ($user->adminHubProfile) {
                continue;
            }

            $email = strtolower(trim((string) $user->email));
            $profile = $profilesByEmail->get($email)?->first();
            if ($profile) {
                $user->setRelation('adminHubProfile', $profile);
            }
        }
    }

    private function employeeHealthFormCategoryAudience(?User $user): string
    {
        if ($user?->clinicAccountTypeKey() === 'dependent') {
            return 'dependent';
        }

        $markers = strtolower(trim(implode(' ', array_filter([
            (string) ($user?->user_type ?? ''),
            (string) ($user?->user_role ?? ''),
            (string) ($user?->idp_role ?? ''),
        ]))));

        return str_contains($markers, 'faculty') ? 'faculty' : 'admin';
    }

    private function recordInventoryMovement(Item $item, string $type, float $quantity, float $stockBefore, float $stockAfter, ?string $notes = null, ?string $movementDate = null, ?string $reason = null, array $auditDetails = []): void
    {
        $movementData = [
            'item_id' => $item->id,
            'user_id' => auth()->id(),
            'type' => $type,
            'quantity' => $quantity,
            'stock_before' => $stockBefore,
            'stock_after' => $stockAfter,
            'unit' => $item->unit ?: 'pcs',
            'batch_number' => $item->batch_number,
            'supplier_source' => $item->supplier_source,
            'notes' => $notes,
        ];

        foreach ([
            'patient_type', 'patient_name', 'patient_identifier_type',
            'patient_identifier', 'appointment_reference', 'request_token',
        ] as $column) {
            if (array_key_exists($column, $auditDetails) && Schema::hasColumn('inventory_movements', $column)) {
                $movementData[$column] = $auditDetails[$column];
            }
        }

        if (Schema::hasColumn('inventory_movements', 'movement_date')) {
            $movementData['movement_date'] = $movementDate ?: now()->toDateString();
        }

        if (Schema::hasColumn('inventory_movements', 'reason')) {
            $movementData['reason'] = $reason;
        }

        InventoryMovement::create($movementData);
    }

    private function inventoryItemAuditValues(Item $item): array
    {
        $item->loadMissing(['medicineType', 'illnessCategory']);
        $unit = trim((string) ($item->unit ?: 'pcs')) ?: 'pcs';
        $text = static fn ($value): string => trim((string) ($value ?? ''));
        $quantity = function ($value) use ($unit): string {
            return $value === null ? '' : $this->formatInventoryQuantity((float) $value) . ' ' . $unit;
        };

        return [
            'Name' => $text($item->name),
            'Category' => $text($item->category),
            'Stock Number' => $text($item->stock_number),
            'Medicine Type' => $text($item->medicine_type ?: $item->medicineType?->name),
            'Illness Category' => $text($item->illnessCategory?->name),
            'Current Stock' => $quantity($item->quantity),
            'Consumed' => $quantity($item->consumed),
            'Minimum Stock' => $quantity($item->minimum_stock),
            'Unit' => $text($item->unit),
            'Dispensing Unit' => $text($item->dispensing_unit),
            'Units per Stock Unit' => $text($item->units_per_stock_unit),
            'Batch Number' => $text($item->batch_number),
            'Supplier / Source' => $text($item->supplier_source),
            'Date Added' => optional($item->date_added)->format('Y-m-d') ?: '',
            'Expiration Date' => optional($item->expiration_date)->format('Y-m-d') ?: '',
            'Expiration Precision' => $text($item->expiration_precision),
            'Description' => $text($item->description),
        ];
    }

    private function consumedStockQuantityForItem(Item $item, float $consumedTotal): float
    {
        return $item->convertDispensingQuantityToStockQuantity($consumedTotal);
    }

    private function inventoryReportCategoryLabel(Item $item): string
    {
        if ($item->category === 'Medicine') {
            if (!empty($item->medicine_type)) {
                return 'Medicine (' . $item->medicine_type . ')';
            }
        }

        return (string) $item->category;
    }

    private function isStudentAssistantAccount(User $user): bool
    {
        if (User::normalizeRole((string) $user->user_role) !== User::ROLE_ADMIN) {
            return false;
        }

        $userType = strtolower(trim((string) ($user->user_type ?? '')));
        return in_array($userType, ['assistant', 'student assistant', 'student_assistant'], true);
    }

    private function isSuperadminAccount(User $user): bool
    {
        return User::normalizeRole($user->user_role) === User::ROLE_SUPERADMIN;
    }

    private function canAccessApiTesting(User $user): bool
    {
        $developerEmail = strtolower(trim((string) config('app.system_developer_email', 'pupocms2027@gmail.com')));
        $email = strtolower(trim((string) ($user->email ?? '')));

        return $developerEmail !== ''
            && $email !== ''
            && hash_equals($developerEmail, $email);
    }

    private function currentAdminUser(): ?User
    {
        $user = Auth::guard('admin')->user() ?? Auth::user();

        return $user instanceof User ? $user : null;
    }

    private function emergencyAccessSettings(): array
    {
        $configEnabled = (bool) config('services.emergency.enabled', false);
        $configEmail = (string) config('services.emergency.email', '');
        $configHash = trim((string) config('services.emergency.password_hash', ''));
        $configPassword = (string) config('services.emergency.password', '');
        $configRole = (string) config('services.emergency.role', User::ROLE_ADMIN);

        return [
            'enabled' => $configEnabled,
            'email' => $configEmail,
            'password_hash' => $configHash,
            'password' => $configPassword,
            'role' => $configRole,
            'configured' => $configHash !== '' || $configPassword !== '',
            'source' => 'environment',
        ];
    }

    private function emergencyAdditionalAccounts(): array
    {
        $encoded = trim((string) env('EMERGENCY_ADMIN_ADDITIONAL_ACCOUNTS', ''));
        if ($encoded === '') {
            return [];
        }

        $decoded = base64_decode($encoded, true);
        if ($decoded === false) {
            return [];
        }

        $accounts = json_decode($decoded, true);
        return is_array($accounts) ? array_values(array_filter($accounts, fn ($account) => is_array($account))) : [];
    }

    private function writeEnvironmentValues(array $values): void
    {
        $path = base_path('.env');
        abort_unless(is_file($path) && is_writable($path), 503, '.env is not writable.');

        $content = (string) file_get_contents($path);
        foreach ($values as $key => $value) {
            $line = $key . '=' . $this->formatEnvironmentValue((string) $value);
            if (preg_match('/^' . preg_quote($key, '/') . '=.*$/m', $content)) {
                $content = preg_replace_callback(
                    '/^' . preg_quote($key, '/') . '=.*$/m',
                    static fn () => $line,
                    $content
                );
            } else {
                $content = rtrim($content) . PHP_EOL . $line . PHP_EOL;
            }
        }

        $writtenBytes = file_put_contents($path, $content, LOCK_EX);
        abort_unless($writtenBytes !== false && $writtenBytes === strlen($content), 503, 'Emergency credentials could not be saved to .env.');

        foreach ($values as $key => $value) {
            $value = (string) $value;
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        if (array_key_exists('EMERGENCY_ACCESS_ENABLED', $values)) {
            config([
                'services.emergency.enabled' => filter_var($values['EMERGENCY_ACCESS_ENABLED'], FILTER_VALIDATE_BOOL),
                'services.emergency.email' => $values['EMERGENCY_ADMIN_EMAIL'] ?? config('services.emergency.email'),
                'services.emergency.role' => $values['EMERGENCY_ADMIN_ROLE'] ?? config('services.emergency.role'),
                'services.emergency.password' => $values['EMERGENCY_ADMIN_PASSWORD'] ?? config('services.emergency.password'),
                'services.emergency.password_hash' => $values['EMERGENCY_ADMIN_PASSWORD_HASH'] ?? config('services.emergency.password_hash'),
            ]);
        }
    }

    private function clearConfigurationCacheAfterEnvironmentWrite(): void
    {
        try {
            Artisan::call('config:clear');
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function formatEnvironmentValue(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (preg_match('/^[A-Za-z0-9_@.\/:+-]+$/', $value)) {
            return $value;
        }

        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }

    private function emergencyPasswordMatches(string $password): bool
    {
        $settings = $this->emergencyAccessSettings();
        $configuredHash = trim((string) ($settings['password_hash'] ?? ''));
        $configuredPassword = (string) ($settings['password'] ?? '');

        return $configuredHash !== ''
            ? Hash::check($password, $configuredHash)
            : ($configuredPassword !== '' && hash_equals($configuredPassword, $password));
    }

    private function logDeveloperSecurityAction(User $user, string $action, string $description, int $statusCode = 200): void
    {
        try {
            ActivityLog::create([
                'user_id' => $user->id,
                'user_name' => $user->name ?? $user->email ?? 'Unknown User',
                'user_role' => strtolower((string) ($user->user_role ?? '')),
                'action' => $action,
                'module' => 'developer_tools',
                'event_type' => $statusCode >= 400 ? 'error' : 'administrative_action',
                'description' => $description,
                'route_name' => optional(request()->route())->getName(),
                'http_method' => strtoupper((string) request()->method()),
                'request_path' => '/' . ltrim((string) request()->path(), '/'),
                'status_code' => $statusCode,
                'subject_type' => 'system_setting',
                'subject_id' => 'emergency_access',
                'metadata' => [
                    'security_setting' => 'emergency_access',
                ],
                'ip_address' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 255),
            ]);
        } catch (\Throwable) {
            // Recovery controls should remain usable even if audit storage is temporarily unavailable.
        }
    }

    private function findLinkedAdminProfile(User $user): ?Admin
    {
        return $this->findLinkedAdminProfileByEmails([
            trim((string) ($user->email ?? '')),
        ]);
    }

    private function findLinkedAdminProfileByEmails(array $emails): ?Admin
    {
        if (!Schema::hasTable('admins')) {
            return null;
        }

        $emails = array_values(array_filter(array_unique(array_map(static function ($value) {
            return trim((string) $value);
        }, $emails))));

        if ($emails === []) {
            return null;
        }

        $query = Admin::query();

        $query->where(function ($builder) use ($emails) {
            if (Admin::hasColumn('email')) {
                $builder->orWhereIn('email', $emails);
            }

            if (Admin::hasColumn('email_address')) {
                $builder->orWhereIn('email_address', $emails);
            }
        });

        return $query->first();
    }

    private function splitDisplayName(string $name): array
    {
        $name = trim($name);
        if ($name === '') {
            return ['', '', '', ''];
        }

        $suffixes = ['jr', 'jr.', 'sr', 'sr.', 'ii', 'iii', 'iv', 'v'];
        $parts = preg_split('/\s+/', $name) ?: [$name];
        $suffix = '';

        if (count($parts) > 1) {
            $lastPart = strtolower((string) end($parts));
            if (in_array($lastPart, $suffixes, true)) {
                $suffix = (string) array_pop($parts);
            }
        }

        $parts = array_values($parts);
        $firstName = $parts[0] ?? '';
        $middleName = count($parts) > 2 ? implode(' ', array_slice($parts, 1, -1)) : '';
        $lastName = count($parts) > 1 ? ($parts[count($parts) - 1] ?? '') : '';

        return [$firstName, $middleName, $lastName, $suffix];
    }

    private function buildCmsAdminProfile(User $user): array
    {
        $isStudentAssistant = $this->isStudentAssistantAccount($user);
        $isSuperadmin = $this->isSuperadminAccount($user);
        $linkedAdmin = $isSuperadmin ? $this->findLinkedAdminProfile($user) : null;
        $employeeHealthProfile = $user->relationLoaded('employeeHealthProfile')
            ? $user->employeeHealthProfile
            : $user->employeeHealthProfile()->first();

        $birthday = $employeeHealthProfile?->birthday ?: ($linkedAdmin?->birthday ?: $user->DOB);
        $age = null;
        if ($birthday) {
            try {
                $birthdayCarbon = Carbon::parse($birthday);
                $birthday = $birthdayCarbon->format('Y-m-d');
                $age = $birthdayCarbon->age;
            } catch (\Throwable $exception) {
                $age = null;
            }
        }

        $resolvedRole = $linkedAdmin?->access_level
            ?? ($isStudentAssistant ? 'student_assistant' : User::normalizeRole($user->user_role));

        $resolvedStatus = $linkedAdmin?->status ?? ($isStudentAssistant ? null : 'active');
        $addressProfile = $isSuperadmin && $linkedAdmin && (filled($linkedAdmin->address) || collect(['street', 'barangay', 'municipality', 'province'])
            ->contains(fn ($field) => filled($linkedAdmin->{$field})))
            ? $linkedAdmin
            : ($employeeHealthProfile ?: $linkedAdmin);
        $resolvedAddress = $addressProfile === $linkedAdmin
            ? ($linkedAdmin?->address ?: $employeeHealthProfile?->home_address)
            : ($employeeHealthProfile?->home_address ?: $linkedAdmin?->address);
        $addressParts = [
            'street' => trim((string) ($addressProfile?->street ?? '')),
            'barangay' => trim((string) ($addressProfile?->barangay ?? '')),
            'municipality' => trim((string) ($addressProfile?->municipality ?? '')),
            'province' => trim((string) ($addressProfile?->province ?? '')),
        ];
        if (!array_filter($addressParts) && filled($resolvedAddress)) {
            $legacyParts = array_values(array_filter(array_map('trim', explode(',', (string) $resolvedAddress))));
            if (count($legacyParts) >= 4) {
                $addressParts = [
                    'street' => $legacyParts[0],
                    'barangay' => $legacyParts[1],
                    'municipality' => $legacyParts[2],
                    'province' => implode(', ', array_slice($legacyParts, 3)),
                ];
            } else {
                $addressParts['street'] = (string) $resolvedAddress;
            }
        }
        $resolvedContactNumber = $employeeHealthProfile?->contact_no
            ?: ($linkedAdmin?->contact_no ?? $linkedAdmin?->emergency_contact_no ?? $user->contact_no);
        $resolvedFirstName = $employeeHealthProfile?->first_name
            ?: ($linkedAdmin?->first_name ?: ($user->first_name ?? ''));
        $resolvedMiddleName = $employeeHealthProfile?->middle_name ?: $linkedAdmin?->middle_name;
        $resolvedLastName = $employeeHealthProfile?->last_name
            ?: ($linkedAdmin?->last_name ?: ($user->last_name ?? ''));
        $resolvedSuffixName = $employeeHealthProfile?->suffix_name ?: $linkedAdmin?->suffix_name;
        $resolvedGender = $employeeHealthProfile?->sex ?: ($linkedAdmin?->gender ?: $user->gender);
        $resolvedCivilStatus = $employeeHealthProfile?->civil_status ?: $linkedAdmin?->civil_status;
        $resolvedEmergencyContactPerson = $employeeHealthProfile?->emergency_contact_person
            ?: $linkedAdmin?->emergency_contact_person;
        $resolvedEmergencyContactNo = $employeeHealthProfile?->emergency_contact_no
            ?: $linkedAdmin?->emergency_contact_no;
        $resolvedOffice = $employeeHealthProfile?->office ?: $linkedAdmin?->office;
        $resolvedName = trim(implode(' ', array_filter([
            $resolvedFirstName,
            $resolvedMiddleName,
            $resolvedLastName,
            $resolvedSuffixName,
        ])));

        return [
            'admin_id' => $linkedAdmin?->admin_id,
            'name' => $resolvedName !== '' ? $resolvedName : ($linkedAdmin?->name ?: ($user->name ?? '')),
            'first_name' => $resolvedFirstName,
            'last_name' => $resolvedLastName,
            'email' => $linkedAdmin?->email ?: ($linkedAdmin?->email_address ?: ($user->email ?? '')),
            'middle_name' => $linkedAdmin?->middle_name,
            'suffix_name' => $linkedAdmin?->suffix_name,
            'birthday' => $birthday,
            'age' => $age,
            'address' => $resolvedAddress,
            'address_street' => $addressParts['street'],
            'address_barangay' => $addressParts['barangay'],
            'address_municipality' => $addressParts['municipality'],
            'address_province' => $addressParts['province'],
            'contact_number' => $resolvedContactNumber,
            'emergency_contact_person' => $resolvedEmergencyContactPerson,
            'emergency_contact_no' => $resolvedEmergencyContactNo,
            'office' => $resolvedOffice,
            'gender' => $resolvedGender,
            'civil_status' => $resolvedCivilStatus,
            'role' => $resolvedRole,
            'status' => $resolvedStatus,
            'source' => $employeeHealthProfile
                ? 'health_profile_emp'
                : ($isSuperadmin ? 'admins' : ($isStudentAssistant ? 'external_pending' : 'display_only')),
            'is_student_assistant' => $isStudentAssistant,
            'is_superadmin' => $isSuperadmin,
            'has_local_admin_profile' => (bool) $linkedAdmin,
        ];
    }

    private function canSignHealthClearance(): bool
    {
        $role = User::normalizeRole(optional(Auth::user())->user_role ?? '');
        return $role === User::ROLE_SUPERADMIN;
    }

    private function looksLikeIdpIdentifier(?string $value): bool
    {
        $value = trim((string) $value);
        if ($value === '') {
            return false;
        }

        if (str_starts_with(strtolower($value), 'idp-')) {
            return true;
        }

        return (bool) preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $value
        );
    }

    private function resolvePuptasReferenceNumber(HealthProfile $record): string
    {
        $user = $record->user;
        $candidateNumbers = [
            trim((string) ($record->reference_number ?? '')),
            trim((string) $record->student_number),
            trim((string) optional($user)->student_number),
        ];

        $knownIdpIdentifiers = array_filter([
            trim((string) optional($user)->student_id),
            trim((string) $record->student_id),
        ]);

        foreach ($candidateNumbers as $candidate) {
            if ($candidate === '') {
                continue;
            }

            if (in_array($candidate, $knownIdpIdentifiers, true) || $this->looksLikeIdpIdentifier($candidate)) {
                continue;
            }

            return $candidate;
        }

        $idpUserId = trim((string) optional($user)->student_id);
        if ($idpUserId === '') {
            $idpUserId = trim((string) $record->student_id);
        }

        if ($idpUserId === '') {
            return '';
        }

        $applicant = app(PuptasWebhookService::class)->fetchApplicantByIdpUserId($idpUserId);
        $referenceNumber = trim((string) data_get($applicant, 'reference_number'));
        if ($referenceNumber === '') {
            $referenceNumber = trim((string) data_get($applicant, 'student_number'));
        }

        if ($referenceNumber === '' || $referenceNumber === $idpUserId || $this->looksLikeIdpIdentifier($referenceNumber)) {
            return '';
        }

        if ($user && trim((string) $user->student_number) === '') {
            $user->student_number = $referenceNumber;
            $user->save();
        }

        $recordNeedsSave = false;
        if (Schema::hasColumn('health_profiles', 'reference_number') && trim((string) ($record->reference_number ?? '')) === '') {
            $record->reference_number = $referenceNumber;
            $recordNeedsSave = true;
        }
        if (trim((string) $record->student_number) === '' || $record->student_number === $idpUserId) {
            $record->student_number = $referenceNumber;
            $recordNeedsSave = true;
        }
        if ($recordNeedsSave) {
            $record->save();
        }

        return $referenceNumber;
    }

    private function resolvePuptasIdpStudentId(HealthProfile $record): string
    {
        $user = $record->user;

        return trim((string) (optional($user)->student_id ?: $record->student_id));
    }

    private function updatePuptasSyncState(HealthProfile $record, ?string $status, ?string $message = null, bool $markSyncedAt = false): void
    {
        if (!Schema::hasColumn('health_profiles', 'puptas_sync_status')) {
            return;
        }

        $updates = [
            'puptas_sync_status' => $status,
        ];

        if (Schema::hasColumn('health_profiles', 'puptas_sync_message')) {
            $updates['puptas_sync_message'] = $message ? trim($message) : null;
        }

        if (Schema::hasColumn('health_profiles', 'puptas_synced_at')) {
            $updates['puptas_synced_at'] = $markSyncedAt ? now() : null;
        }

        $record->forceFill($updates)->save();
    }

    private function logActivity(string $action, string $description, ?string $module = null, ?string $eventType = null): void
    {
        $user = Auth::user();
        if (!$user) {
            return;
        }

        ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name ?? $user->email ?? 'Unknown User',
            'user_role' => strtolower((string) ($user->user_role ?? '')),
            'action' => $action,
            'module' => $module,
            'event_type' => $eventType,
            'description' => $description,
            'route_name' => optional(request()->route())->getName(),
            'http_method' => strtoupper((string) request()->method()),
            'request_path' => '/' . ltrim((string) request()->path(), '/'),
            'status_code' => 200,
            'ip_address' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
        ]);
    }

    // ==========================================
    //  PART 1: VIEW METHODS (Loading the Pages)
    // ==========================================

    public function dashboard()
    {
        Appointment::expireOverduePending();

        $total = Appointment::count();
        $pending = Appointment::where('status', 'Pending')->count();
        $upcoming = Appointment::where('status', 'Approved')
            ->whereDate('date', today())
            ->count();
        $completed = Appointment::where('status', 'Completed')->count();
        $cancelled = Appointment::whereIn('status', ['Cancelled', 'Rejected'])->count();

        $inventoryTotal = Item::count();
        $inventoryInStock = Item::where('quantity', '>', 0)
            ->whereColumn('quantity', '>', 'minimum_stock')
            ->count();
        $inventoryLowStock = Item::where('quantity', '>', 0)
            ->whereColumn('quantity', '<=', 'minimum_stock')
            ->count();
        $inventoryOutOfStock = Item::where('quantity', '<=', 0)->count();
        $nearExpiryStart = Carbon::today();
        $nearExpiryEnd = $nearExpiryStart->copy()->addMonths(3);
        $nearExpiryItems = Item::query()
            ->whereIn('category', ['Medicine', 'Supplies'])
            ->where('quantity', '>', 0)
            ->whereNotNull('expiration_date')
            ->whereDate('expiration_date', '>=', $nearExpiryStart->toDateString())
            ->whereDate('expiration_date', '<=', $nearExpiryEnd->toDateString())
            ->count();

        $dashboardRole = User::normalizeRole((string) (Auth::user()?->user_role ?? ''));
        $appointmentsUrl = $dashboardRole === User::ROLE_ADMIN
            ? url('/assistant/appointments')
            : url('/admin/appointments');
        $healthRecordsUrl = route('admin.health_records');
        $inventoryUrl = $dashboardRole === User::ROLE_ADMIN
            ? url('/assistant/inventory')
            : url('/admin/inventory');

        $activityPeriodOptions = [
            'today' => 'Today',
            'yesterday' => 'Yesterday',
            'week' => 'Last One Week',
            'two_weeks' => 'Last Two Weeks',
        ];
        $activityPeriod = (string) request()->query('activity_period', 'today');
        $activityPeriod = array_key_exists($activityPeriod, $activityPeriodOptions) ? $activityPeriod : 'today';

        $today = today();
        [$periodStart, $periodEnd, $activityPeriodPhrase] = match ($activityPeriod) {
            'yesterday' => [
                today()->subDay()->startOfDay(),
                today()->subDay()->endOfDay(),
                'yesterday',
            ],
            'week' => [
                today()->subDays(6)->startOfDay(),
                now()->endOfDay(),
                'in the last 7 days',
            ],
            'two_weeks' => [
                today()->subDays(13)->startOfDay(),
                now()->endOfDay(),
                'in the last 14 days',
            ],
            default => [
                today()->startOfDay(),
                now()->endOfDay(),
                'today',
            ],
        };
        $periodDays = max(1, $periodStart->diffInDays($periodEnd) + 1);
        $previousPeriodStart = $periodStart->copy()->subDays($periodDays);
        $previousPeriodEnd = $periodStart->copy()->subSecond();
        $movementDateColumn = Schema::hasColumn('inventory_movements', 'movement_date') ? 'movement_date' : 'created_at';
        $movementDateRange = function ($query, Carbon $start, Carbon $end) use ($movementDateColumn) {
            if ($movementDateColumn === 'movement_date') {
                return $query->whereBetween($movementDateColumn, [$start->toDateString(), $end->toDateString()]);
            }

            return $query->whereBetween($movementDateColumn, [$start, $end]);
        };
        $trendFor = function (int $current, int $previous): array {
            if ($previous <= 0) {
                $percent = $current > 0 ? 100 : 0;
            } else {
                $percent = (int) round((($current - $previous) / $previous) * 100);
            }

            return [
                'value' => abs($percent),
                'direction' => $percent > 0 ? 'up' : ($percent < 0 ? 'down' : 'flat'),
            ];
        };

        $completedAppointments = Appointment::where('status', 'Completed')
            ->whereBetween('updated_at', [$periodStart, $periodEnd])
            ->count();
        $previousCompletedAppointments = Appointment::where('status', 'Completed')
            ->whereBetween('updated_at', [$previousPeriodStart, $previousPeriodEnd])
            ->count();
        $firstCompletedAppointmentAt = Appointment::where('status', 'Completed')->min('updated_at');
        $totalCompletedAppointments = Appointment::where('status', 'Completed')->count();
        $completedAverageDays = $firstCompletedAppointmentAt
            ? max(1, Carbon::parse($firstCompletedAppointmentAt)->startOfDay()->diffInDays(today()) + 1)
            : 1;
        $completedDailyAverage = $totalCompletedAppointments > 0
            ? max(1, (int) ceil($totalCompletedAppointments / $completedAverageDays))
            : 1;
        $medicineDispensed = $movementDateRange(
            InventoryMovement::whereIn('type', ['issued', 'consumed'])
                ->whereHas('item', fn ($query) => $query->where('category', 'Medicine')),
            $periodStart,
            $periodEnd
        )->count();
        $previousMedicineDispensed = $movementDateRange(
            InventoryMovement::whereIn('type', ['issued', 'consumed'])
                ->whereHas('item', fn ($query) => $query->where('category', 'Medicine')),
            $previousPeriodStart,
            $previousPeriodEnd
        )->count();
        $inventoryAdded = $movementDateRange(
            InventoryMovement::whereIn('type', ['created', 'restocked']),
            $periodStart,
            $periodEnd
        )->count();
        $previousInventoryAdded = $movementDateRange(
            InventoryMovement::whereIn('type', ['created', 'restocked']),
            $previousPeriodStart,
            $previousPeriodEnd
        )->count();
        $issuedClearanceStatuses = ['Approved', 'Issued', 'Fully Cleared', 'Cleared'];
        $todayClearances = HealthProfile::whereIn('clearance_status', $issuedClearanceStatuses)
            ->whereBetween('verified_at', [$periodStart, $periodEnd])
            ->count()
            + EmployeeHealthProfile::whereIn('clearance_status', $issuedClearanceStatuses)
                ->whereBetween('verified_at', [$periodStart, $periodEnd])
                ->count();
        $yesterdayClearances = HealthProfile::whereIn('clearance_status', $issuedClearanceStatuses)
            ->whereBetween('verified_at', [$previousPeriodStart, $previousPeriodEnd])
            ->count()
            + EmployeeHealthProfile::whereIn('clearance_status', $issuedClearanceStatuses)
                ->whereBetween('verified_at', [$previousPeriodStart, $previousPeriodEnd])
                ->count();

        $clinicActivityBase = [
            [
                'title' => 'Appointments Completed',
                'description' => 'Completed ' . $activityPeriodPhrase,
                'value' => $completedAppointments,
                'previous' => $previousCompletedAppointments,
                'icon' => 'document-check',
                'tone' => 'rose',
                'progress_base' => $completedDailyAverage,
            ],
            [
                'title' => 'Medicine Dispensed',
                'description' => 'Dispensed ' . $activityPeriodPhrase,
                'value' => $medicineDispensed,
                'previous' => $previousMedicineDispensed,
                'icon' => 'heart-pulse',
                'tone' => 'violet',
            ],
            [
                'title' => 'Inventory Added',
                'description' => 'Stock added ' . $activityPeriodPhrase,
                'value' => $inventoryAdded,
                'previous' => $previousInventoryAdded,
                'icon' => 'cube',
                'tone' => 'green',
            ],
            [
                'title' => 'Medical Clearances Issued',
                'description' => 'Issued ' . $activityPeriodPhrase,
                'value' => $todayClearances,
                'previous' => $yesterdayClearances,
                'icon' => 'medical-clearance-issued',
                'tone' => 'amber',
            ],
        ];
        $clinicActivityMax = max(1, ...array_map(fn ($item) => (int) $item['value'], $clinicActivityBase));
        $clinicActivityItems = collect($clinicActivityBase)->map(function (array $item) use ($clinicActivityMax, $trendFor) {
            $progressBase = max(1, (float) ($item['progress_base'] ?? $clinicActivityMax));
            $item['trend'] = $trendFor((int) $item['value'], (int) $item['previous']);
            $item['progress'] = (int) min(100, max(6, round(((int) $item['value'] / $progressBase) * 100)));

            return $item;
        });

        $needsAttentionItems = collect([
            [
                'title' => 'Pending Requests',
                'description' => 'Appointments request',
                'value' => $pending,
                'icon' => 'exclamation-circle',
                'tone' => 'rose',
                'url' => $appointmentsUrl,
            ],
            [
                'title' => 'For Consultation',
                'description' => 'Scheduled today',
                'value' => $upcoming,
                'icon' => 'calendar-days',
                'tone' => 'violet',
                'url' => $appointmentsUrl,
            ],
            [
                'title' => 'Near-Expiry Items',
                'description' => 'Medicines & supplies expiring within 3 months',
                'value' => $nearExpiryItems,
                'icon' => 'exclamation-triangle',
                'tone' => 'rose',
                'url' => $inventoryUrl,
            ],
            [
                'title' => 'Low Stock Items',
                'description' => 'Below minimum stock',
                'value' => $inventoryLowStock,
                'icon' => 'cube',
                'tone' => 'amber',
                'url' => $inventoryUrl,
            ],
        ]);

        $appointmentChartStats = [
            ['label' => 'Pending', 'value' => $pending, 'class' => 'warning'],
            ['label' => 'Scheduled Today', 'value' => $upcoming, 'class' => 'success'],
            ['label' => 'Completed', 'value' => $completed, 'class' => 'info'],
            ['label' => 'Cancelled / Rejected', 'value' => $cancelled, 'class' => 'danger'],
        ];

        $inventoryChartStats = [
            ['label' => 'In Stock', 'value' => $inventoryInStock, 'class' => 'success'],
            ['label' => 'Low Stock', 'value' => $inventoryLowStock, 'class' => 'warning'],
            ['label' => 'Out', 'value' => $inventoryOutOfStock, 'class' => 'danger'],
        ];

        $recentAppointmentActivities = Appointment::query()
            ->latest()
            ->take(20)
            ->get()
            ->map(function (Appointment $appointment) use ($appointmentsUrl) {
                $activityAt = $appointment->updated_at ?: $appointment->created_at;
                $appointmentDate = $appointment->date
                    ? Carbon::parse($appointment->date)->format('M d')
                    : optional($activityAt)->format('M d');
                $appointmentTime = $appointment->time
                    ? Carbon::parse($appointment->time)->format('g:i A')
                    : optional($activityAt)->format('g:i A');

                return (object) [
                    'kind' => 'appointment',
                    'name' => trim((string) ($appointment->name ?? 'Unknown patient')),
                    'identifier' => trim((string) ($appointment->student_number ?: $appointment->student_id)),
                    'activity' => trim((string) ($appointment->service ?? 'Appointment')),
                    'activity_at' => $activityAt,
                    'date_label' => trim(implode(' ', array_filter([$appointmentDate, $appointmentTime ? '- ' . $appointmentTime : '']))),
                    'status' => trim((string) ($appointment->status ?? 'Pending')),
                    'status_class' => 'st-' . Str::slug(strtolower((string) ($appointment->status ?? 'pending'))),
                    'url' => $appointmentsUrl . '?highlight_appointment=' . $appointment->id,
                ];
            });

        $approvedHealthStatuses = ['Approved', 'Issued', 'Fully Cleared', 'Cleared'];

        $recentHealthActivities = HealthProfile::query()
            ->with('user')
            ->whereIn('clearance_status', $approvedHealthStatuses)
            ->latest('verified_at')
            ->take(20)
            ->get()
            ->map(function (HealthProfile $profile) use ($healthRecordsUrl) {
                $user = $profile->user;
                $activityAt = $profile->verified_at ?: $profile->updated_at ?: $profile->created_at;

                return (object) [
                    'kind' => 'health',
                    'name' => trim((string) ($user->name ?? $profile->full_name ?? 'Health record')),
                    'identifier' => trim((string) ($user->student_number ?? $profile->student_number ?? $user->student_id ?? '')),
                    'activity' => 'Health Form Approved',
                    'activity_at' => $activityAt,
                    'date_label' => optional($activityAt)->format('M d - g:i A') ?: 'Recently',
                    'status' => 'Issued',
                    'status_class' => 'st-health',
                    'url' => $healthRecordsUrl . '?tab=approved&highlight_health=' . $profile->id,
                ];
            });

        $recentEmployeeHealthActivities = EmployeeHealthProfile::query()
            ->with('user')
            ->whereIn('clearance_status', $approvedHealthStatuses)
            ->latest('verified_at')
            ->take(20)
            ->get()
            ->map(function (EmployeeHealthProfile $profile) use ($healthRecordsUrl) {
                $user = $profile->user;
                $activityAt = $profile->verified_at ?: $profile->updated_at ?: $profile->created_at;

                return (object) [
                    'kind' => 'health',
                    'name' => trim((string) ($user->name ?? $profile->full_name ?? 'Employee record')),
                    'identifier' => trim((string) ($user->employee_number ?? $profile->employee_number ?? $user->email ?? '')),
                    'activity' => 'Health Form Approved',
                    'activity_at' => $activityAt,
                    'date_label' => optional($activityAt)->format('M d - g:i A') ?: 'Recently',
                    'status' => 'Issued',
                    'status_class' => 'st-health',
                    'url' => $healthRecordsUrl . '?tab=approved&highlight_employee_health=' . $profile->id,
                ];
            });

        $recentActivities = $recentAppointmentActivities
            ->concat($recentHealthActivities)
            ->concat($recentEmployeeHealthActivities)
            ->sortByDesc(fn ($activity) => optional($activity->activity_at)->timestamp ?? 0)
            ->take(20)
            ->values();

        return view('admin.dashboard', compact(
            'total',
            'pending',
            'upcoming',
            'completed',
            'cancelled',
            'inventoryTotal',
            'appointmentChartStats',
            'inventoryChartStats',
            'clinicActivityItems',
            'needsAttentionItems',
            'activityPeriod',
            'activityPeriodOptions',
            'recentActivities'
        ));
    }

    public function announcements()
    {
        $announcements = Announcement::latest()->get();
        $activeBulletins = Announcement::query()
            ->where('status', '!=', Announcement::STATUS_ARCHIVED)
            ->latest()
            ->paginate(5, ['*'], 'bulletin_page');
        $totalAnnouncements = $announcements->count();
        $activeAnnouncements = $announcements->where('status', Announcement::STATUS_ACTIVE);
        $announcementStats = [
            'active' => $activeAnnouncements->count(),
            'urgent' => $activeAnnouncements->where('priority', 'urgent')->count(),
            'scheduled' => $activeAnnouncements->filter(fn (Announcement $announcement) => $announcement->expires_at !== null)->count(),
            'archived' => $announcements->where('status', Announcement::STATUS_ARCHIVED)->count(),
        ];
        $lastUpdatedAnnouncement = $announcements->max('updated_at');

        return view('admin.announcements', compact(
            'announcements',
            'activeBulletins',
            'totalAnnouncements',
            'announcementStats',
            'lastUpdatedAnnouncement'
        ));
    }

    public function storeAnnouncement(Request $request)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:140'],
            'priority' => ['required', Rule::in(['urgent', 'info', 'warning', 'health', 'event'])],
            'message' => ['required', 'string', 'max:10000'],
            'show_on_landing' => ['nullable', 'boolean'],
            'show_in_portal' => ['nullable', 'boolean'],
            'images' => ['nullable', 'array', 'max:5'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp,gif', 'max:500'],
            'remove_image_indexes' => ['nullable', 'array'],
            'remove_image_indexes.*' => ['integer', 'min:0'],
            'expires_at' => ['nullable', 'date'],
        ]);

        $validated['message'] = AnnouncementContent::sanitizeEditorHtml($validated['message']);
        $validated['show_on_landing'] = $request->boolean('show_on_landing');
        $validated['show_in_portal'] = $request->boolean('show_in_portal');

        if (! $validated['show_on_landing'] && ! $validated['show_in_portal']) {
            throw ValidationException::withMessages([
                'show_in_portal' => 'Select at least one announcement visibility option.',
            ]);
        }

        if ($validated['message'] === '' || mb_strlen(AnnouncementContent::toPlainText($validated['message'])) > 2000) {
            throw ValidationException::withMessages([
                'message' => 'The announcement message must contain up to 2,000 characters.',
            ]);
        }

        $imagePaths = [];
        if ($request->hasFile('images')) {
            $directory = public_path('images/announcements');
            File::ensureDirectoryExists($directory);
            foreach ($request->file('images') as $image) {
                $filename = $image->hashName();
                $image->move($directory, $filename);
                $imagePaths[] = 'announcements/' . $filename;
            }
        }

        unset($validated['images']);

        Announcement::create([
            ...$validated,
            'image_paths' => $imagePaths,
            'target_audience' => 'all',
            'status' => Announcement::STATUS_ACTIVE,
            'created_by' => optional(Auth::user())->id,
        ]);

        return back()->with('success', 'Announcement published.');
    }

    public function archiveAnnouncement(Announcement $announcement)
    {
        $announcement->update(['status' => Announcement::STATUS_ARCHIVED]);

        return back()->with('success', 'Announcement archived.');
    }

    public function updateAnnouncement(Request $request, Announcement $announcement)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:140'],
            'priority' => ['required', Rule::in(['urgent', 'info', 'warning', 'health', 'event'])],
            'message' => ['required', 'string', 'max:10000'],
            'show_on_landing' => ['nullable', 'boolean'],
            'show_in_portal' => ['nullable', 'boolean'],
            'images' => ['nullable', 'array', 'max:5'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp,gif', 'max:500'],
            'remove_image_indexes' => ['nullable', 'array'],
            'remove_image_indexes.*' => ['integer', 'min:0'],
            'expires_at' => ['nullable', 'date'],
        ]);

        $validated['message'] = AnnouncementContent::sanitizeEditorHtml($validated['message']);
        $validated['expires_at'] = $request->filled('expires_at') ? $validated['expires_at'] : null;
        $validated['show_on_landing'] = $request->boolean('show_on_landing');
        $validated['show_in_portal'] = $request->boolean('show_in_portal');

        if (! $validated['show_on_landing'] && ! $validated['show_in_portal']) {
            throw ValidationException::withMessages([
                'show_in_portal' => 'Select at least one announcement visibility option.',
            ]);
        }

        if ($validated['message'] === '' || mb_strlen(AnnouncementContent::toPlainText($validated['message'])) > 2000) {
            throw ValidationException::withMessages([
                'message' => 'The announcement message must contain up to 2,000 characters.',
            ]);
        }

        $existingImagePaths = array_values($announcement->image_paths ?? []);
        $removeImageIndexes = collect($validated['remove_image_indexes'] ?? [])
            ->map(fn ($index) => (int) $index)
            ->unique()
            ->filter(fn ($index) => array_key_exists($index, $existingImagePaths))
            ->values();
        $removedImagePaths = $removeImageIndexes
            ->map(fn ($index) => $existingImagePaths[$index])
            ->all();
        $imagePaths = array_values(array_filter(
            $existingImagePaths,
            fn ($path, $index) => ! $removeImageIndexes->contains($index),
            ARRAY_FILTER_USE_BOTH
        ));
        $newImages = $request->file('images', []);

        if (count($imagePaths) + count($newImages) > 5) {
            throw ValidationException::withMessages([
                'images' => 'An announcement can have up to 5 images in total.',
            ]);
        }

        if ($request->hasFile('images')) {
            $directory = public_path('images/announcements');
            File::ensureDirectoryExists($directory);
            foreach ($newImages as $image) {
                $filename = $image->hashName();
                $image->move($directory, $filename);
                $imagePaths[] = 'announcements/' . $filename;
            }
        }

        unset($validated['images'], $validated['remove_image_indexes']);
        $announcement->update([
            ...$validated,
            'image_paths' => $imagePaths,
        ]);

        foreach ($removedImagePaths as $imagePath) {
            $path = trim((string) $imagePath);
            if ($path !== '') {
                File::delete(public_path('images/' . ltrim($path, '/')));
            }
        }

        return back()->with('success', 'Announcement updated.');
    }

    public function restoreAnnouncement(Announcement $announcement)
    {
        $announcement->update(['status' => Announcement::STATUS_ACTIVE]);

        return back()->with('success', 'Announcement restored.');
    }

    public function destroyAnnouncement(Announcement $announcement)
    {
        $imagePaths = $announcement->image_paths ?? [];
        $announcement->delete();

        foreach ($imagePaths as $imagePath) {
            $path = trim((string) $imagePath);
            if ($path !== '') {
                File::delete(public_path('images/' . ltrim($path, '/')));
            }
        }

        return back()->with('success', 'Announcement deleted.');
    }

    public function developerTools(EmergencyTwoFactorService $twoFactor)
    {
        $user = $this->currentAdminUser();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user), 403);

        $configuredEmail = strtolower(trim((string) config('services.emergency.email', '')));
        $resetOtpLockedUntil = $twoFactor->emergencyPasswordResetLockedUntil($configuredEmail) ?? 0;
        $resetHasAuthenticator = $twoFactor->hasAuthenticator($configuredEmail);

        $testAccountCreationEnabled = DeveloperTestAccountController::isToolEnabled();

        return view('admin.developer_tools', compact('resetOtpLockedUntil', 'resetHasAuthenticator', 'testAccountCreationEnabled'));
    }

    public function updateClinicLogo(Request $request)
    {
        $user = $this->currentAdminUser();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user), 403);

        $validated = $request->validate([
            'clinic_logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096', 'dimensions:max_width=4000,max_height=4000'],
        ]);

        $file = $validated['clinic_logo'];
        $relativePath = 'uploads/clinic-branding/clinic-logo-' . Str::uuid() . '.' . $file->extension();
        $absolutePath = public_path($relativePath);
        File::ensureDirectoryExists(dirname($absolutePath), 0755, true);
        $file->move(dirname($absolutePath), basename($absolutePath));

        try {
            $previousPath = SystemSetting::getValue('clinic_logo_path');
            DB::transaction(fn () => SystemSetting::putValue('clinic_logo_path', $relativePath));
        } catch (\Throwable $exception) {
            File::delete($absolutePath);
            throw $exception;
        }

        ClinicBranding::forgetCachedLogoPath();

        if (is_string($previousPath) && ClinicBranding::isManagedLogoPath($previousPath)) {
            File::delete(public_path($previousPath));
        }

        return back()
            ->with('success', 'Clinic logo updated successfully.')
            ->with('open_developer_options', true);
    }

    public function apiTesting(Request $request, FacultySyncService $facultySyncService, GuisisApiService $guisisApiService)
    {
        $user = $this->currentAdminUser();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user), 403);

        $search = trim((string) $request->query('search', ''));
        $source = trim((string) $request->query('source', 'faculty'));
        $dbTable = trim((string) $request->query('db_table', 'users'));
        $availableSystems = $this->externalApiTestingSystems();
        $selectedSystem = trim((string) $request->query('system', ($availableSystems[0] ?? '')));
        $results = [];
        $databaseInfo = [];
        $apiResponseMeta = null;
        $errorMessage = null;
        $errorDetails = null;
        $studentNumberSyncPendingCount = $this->studentNumberSyncCandidateQuery()->count();

        $canRunWithoutSearch = in_array($source, ['admin_api', 'admin_options', 'database_info', 'guisis_profiles'], true);

        if ($search !== '' || $canRunWithoutSearch) {
            $facultyEndpoint = trim((string) config('services.pupt_flss.faculty_profiles_url', ''));
            $internalAdminEndpoint = url('/api/external/admins');
            $internalAdminOptionsEndpoint = url('/api/external/admins/options');
            $configuredTempEndpoint = trim((string) config('services.temp_api_testing.url', ''));
            $guisisBaseUrl = $guisisApiService->configuredBaseUrl();

            if ($source === 'database_info') {
                $endpoint = 'local-database://' . $dbTable;
            } elseif ($source === 'admin_api') {
                $endpoint = $internalAdminEndpoint;
            } elseif ($source === 'admin_options') {
                $endpoint = $internalAdminOptionsEndpoint;
            } elseif ($source === 'guisis_profile') {
                $endpoint = $guisisBaseUrl . '/integrations/students/profile?email={email}';
            } elseif ($source === 'guisis_profiles') {
                $endpoint = $guisisBaseUrl . '/integrations/students/profiles';
            } elseif ($source === 'guisis_student') {
                $endpoint = $guisisBaseUrl . '/integrations/students/{studentNumber}';
            } elseif ($source === 'guisis_addresses') {
                $endpoint = $guisisBaseUrl . '/integrations/students/{studentNumber}/addresses';
            } elseif ($source === 'guisis_personal_info') {
                $endpoint = $guisisBaseUrl . '/integrations/students/{studentNumber}/personalInfo';
            } elseif ($source === 'puptas_applicant') {
                $endpoint = 'PUPTAS /api/v1/medical/applicants/{studentNumber}';
            } elseif ($source === 'puptas_applicant_idp') {
                $endpoint = 'PUPTAS /api/v1/medical/applicants/idp/{idpUserId}';
            } elseif ($source === 'custom' && $configuredTempEndpoint !== '') {
                $endpoint = $configuredTempEndpoint;
            } else {
                $source = 'faculty';
                $endpoint = $configuredTempEndpoint !== '' ? $configuredTempEndpoint : $facultyEndpoint;
            }

            if ($endpoint === '') {
                $errorMessage = 'Temporary API testing URL is not configured yet.';
            } else {
                try {
                    if ($source === 'admin_api') {
                        [$systemIsValid, $systemMeta, $systemError] = $this->resolveExternalApiTestingSystemMeta($selectedSystem);
                        if (!$systemIsValid) {
                            $errorMessage = $systemError;
                        } else {
                        $results = $this->searchLocalAdminsForApiTesting($search);
                        $apiResponseMeta = [
                            'status' => 200,
                            'ok' => true,
                            'endpoint' => $internalAdminEndpoint,
                            'result_count' => count($results),
                            'auth_mode' => $systemMeta['auth_mode'],
                            'source' => $source,
                            'system' => $systemMeta['system'],
                            'header_name' => $systemMeta['header_name'],
                            'system_header_name' => $systemMeta['system_header_name'],
                            'api_key_preview' => $systemMeta['api_key_preview'] ?? null,
                            'auth_note' => $systemMeta['auth_note'] ?? null,
                        ];

                        if (empty($results)) {
                            $errorMessage = 'No matching records were found for the current search.';
                        }
                        }

                        return view('admin.api-testing', [
                            'search' => $search,
                            'source' => $source,
                            'selectedSystem' => $selectedSystem,
                            'availableSystems' => $availableSystems,
                            'results' => $results,
                            'apiResponseMeta' => $apiResponseMeta,
                            'errorMessage' => $errorMessage,
                            'errorDetails' => $errorDetails,
                            'studentNumberSyncPendingCount' => $studentNumberSyncPendingCount,
                        ]);
                    }

                    if ($source === 'admin_options') {
                        [$systemIsValid, $systemMeta, $systemError] = $this->resolveExternalApiTestingSystemMeta($selectedSystem);
                        if (!$systemIsValid) {
                            $errorMessage = $systemError;
                        } else {
                        $results = $this->searchLocalAdminOptionsForApiTesting($search);
                        $apiResponseMeta = [
                            'status' => 200,
                            'ok' => true,
                            'endpoint' => $internalAdminOptionsEndpoint,
                            'result_count' => count($results),
                            'auth_mode' => $systemMeta['auth_mode'],
                            'source' => $source,
                            'system' => $systemMeta['system'],
                            'header_name' => $systemMeta['header_name'],
                            'system_header_name' => $systemMeta['system_header_name'],
                            'api_key_preview' => $systemMeta['api_key_preview'] ?? null,
                            'auth_note' => $systemMeta['auth_note'] ?? null,
                        ];

                        if (empty($results)) {
                            $errorMessage = 'No matching records were found for the current search.';
                        }
                        }

                        return view('admin.api-testing', [
                            'search' => $search,
                            'source' => $source,
                            'selectedSystem' => $selectedSystem,
                            'availableSystems' => $availableSystems,
                            'results' => $results,
                            'apiResponseMeta' => $apiResponseMeta,
                            'errorMessage' => $errorMessage,
                            'errorDetails' => $errorDetails,
                            'studentNumberSyncPendingCount' => $studentNumberSyncPendingCount,
                        ]);
                    }

                    if ($source === 'faculty') {
                        $faculties = $facultySyncService->fetchFaculties($search);
                        $payload = ['faculties' => $faculties];
                        $results = $this->normalizeApiTestingResults($payload, $search);
                        $apiResponseMeta = [
                            'status' => 200,
                            'ok' => true,
                            'endpoint' => $facultyEndpoint,
                            'result_count' => count($results),
                            'auth_mode' => 'faculty-hmac',
                            'source' => $source,
                        ];

                        if (empty($results)) {
                            $errorMessage = 'No matching records were found for the current search.';
                        }
                    } elseif ($source === 'guisis_profile') {
                        $lookupResult = $guisisApiService->getStudentByEmailDetailed($search);
                        $payload = $lookupResult['data'] ?? null;
                        $results = $payload ? $this->normalizeApiTestingResults($payload, $search) : [];
                        $apiResponseMeta = [
                            'status' => $lookupResult['status'] ?? ($results ? 200 : 404),
                            'ok' => !empty($results),
                            'endpoint' => $endpoint,
                            'result_count' => count($results),
                            'auth_mode' => 'guisis-m2m-bearer',
                            'source' => $source,
                            'auth_status' => data_get($lookupResult, 'auth.status'),
                            'auth_token_source' => data_get($lookupResult, 'auth.source'),
                            'auth_endpoint' => data_get($lookupResult, 'auth.endpoint'),
                        ];

                        if (empty($results)) {
                            $errorMessage = trim((string) ($lookupResult['message'] ?? '')) ?: 'No GuiSIS student record matched the provided email.';
                            $errorDetails = trim((string) ($lookupResult['body'] ?? ''));
                        }
                    } elseif ($source === 'guisis_profiles') {
                        $lookupResult = $guisisApiService->listStudentsDetailed([
                            'search' => $search !== '' ? $search : null,
                            'page' => 1,
                            'page_size' => 10,
                        ]);
                        $payload = $lookupResult['data'] ?? null;
                        $results = $this->normalizeGuisisStudentResults($payload, $search);
                        $apiResponseMeta = [
                            'status' => $lookupResult['status'] ?? 200,
                            'ok' => ($lookupResult['ok'] ?? false) && !empty($results),
                            'endpoint' => $endpoint,
                            'result_count' => count($results),
                            'auth_mode' => 'guisis-m2m-bearer',
                            'source' => $source,
                            'auth_status' => data_get($lookupResult, 'auth.status'),
                            'auth_token_source' => data_get($lookupResult, 'auth.source'),
                            'auth_endpoint' => data_get($lookupResult, 'auth.endpoint'),
                        ];

                        if (!$lookupResult['ok']) {
                            $errorMessage = trim((string) ($lookupResult['message'] ?? '')) ?: 'GuiSIS list-students request failed.';
                            $errorDetails = trim((string) ($lookupResult['body'] ?? ''));
                        } elseif (empty($results)) {
                            $errorMessage = 'No GuiSIS student records matched the current search.';
                        }
                    } elseif ($source === 'guisis_student') {
                        $lookupResult = $guisisApiService->getStudentByStudentNumberDetailed($search);
                        $payload = $lookupResult['data'] ?? null;
                        $results = $payload ? $this->normalizeApiTestingResults($payload, $search) : [];
                        $apiResponseMeta = [
                            'status' => $lookupResult['status'] ?? ($results ? 200 : 404),
                            'ok' => !empty($results),
                            'endpoint' => $endpoint,
                            'result_count' => count($results),
                            'auth_mode' => 'guisis-m2m-bearer',
                            'source' => $source,
                            'auth_status' => data_get($lookupResult, 'auth.status'),
                            'auth_token_source' => data_get($lookupResult, 'auth.source'),
                            'auth_endpoint' => data_get($lookupResult, 'auth.endpoint'),
                        ];

                        if (empty($results)) {
                            $errorMessage = trim((string) ($lookupResult['message'] ?? '')) ?: 'No GuiSIS student record matched the provided student number.';
                            $errorDetails = trim((string) ($lookupResult['body'] ?? ''));
                        }
                    } elseif ($source === 'guisis_addresses') {
                        $lookupResult = $guisisApiService->getStudentAddressesDetailed($search);
                        $payload = $lookupResult['data'] ?? null;
                        $results = is_array($payload) ? [$payload] : [];
                        $apiResponseMeta = [
                            'status' => $lookupResult['status'] ?? ($results ? 200 : 404),
                            'ok' => !empty($results),
                            'endpoint' => $endpoint,
                            'result_count' => count($results),
                            'auth_mode' => 'guisis-m2m-bearer',
                            'source' => $source,
                            'auth_status' => data_get($lookupResult, 'auth.status'),
                            'auth_token_source' => data_get($lookupResult, 'auth.source'),
                            'auth_endpoint' => data_get($lookupResult, 'auth.endpoint'),
                        ];

                        if (empty($results)) {
                            $errorMessage = trim((string) ($lookupResult['message'] ?? '')) ?: 'No GuiSIS address record matched the provided student number.';
                            $errorDetails = trim((string) ($lookupResult['body'] ?? ''));
                        }
                    } elseif ($source === 'guisis_personal_info') {
                        $lookupResult = $guisisApiService->getStudentPersonalInfoDetailed($search);
                        $payload = $lookupResult['data'] ?? null;
                        $results = is_array($payload) ? [$payload] : [];
                        $apiResponseMeta = [
                            'status' => $lookupResult['status'] ?? ($results ? 200 : 404),
                            'ok' => !empty($results),
                            'endpoint' => $endpoint,
                            'result_count' => count($results),
                            'auth_mode' => 'guisis-m2m-bearer',
                            'source' => $source,
                            'auth_status' => data_get($lookupResult, 'auth.status'),
                            'auth_token_source' => data_get($lookupResult, 'auth.source'),
                            'auth_endpoint' => data_get($lookupResult, 'auth.endpoint'),
                        ];

                        if (empty($results)) {
                            $errorMessage = trim((string) ($lookupResult['message'] ?? '')) ?: 'No GuiSIS personal-info record matched the provided student number.';
                            $errorDetails = trim((string) ($lookupResult['body'] ?? ''));
                        }
                    } elseif ($source === 'puptas_applicant') {
                        $lookupResult = app(PuptasWebhookService::class)->fetchApplicantByStudentNumberDetailed($search);
                        $applicant = $lookupResult['data'] ?? null;
                        $results = $applicant ? [$applicant] : [];
                        $apiResponseMeta = [
                            'status' => $lookupResult['status'] ?? ($applicant ? 200 : 404),
                            'ok' => !empty($results),
                            'endpoint' => $endpoint,
                            'result_count' => count($results),
                            'auth_mode' => 'oauth-client-credentials',
                            'source' => $source,
                        ];

                        if (empty($results)) {
                            $errorMessage = trim((string) ($lookupResult['message'] ?? '')) ?: 'No PUPTAS applicant record matched the provided student number.';
                            $errorDetails = trim((string) ($lookupResult['body'] ?? ''));
                        }
                    } elseif ($source === 'puptas_applicant_idp') {
                        $lookupResult = app(PuptasWebhookService::class)->fetchApplicantByIdpUserIdDetailed($search);
                        $applicant = $lookupResult['data'] ?? null;
                        $results = $applicant ? [$applicant] : [];
                        $apiResponseMeta = [
                            'status' => $lookupResult['status'] ?? ($applicant ? 200 : 404),
                            'ok' => !empty($results),
                            'endpoint' => $endpoint,
                            'result_count' => count($results),
                            'auth_mode' => 'oauth-client-credentials',
                            'source' => $source,
                        ];

                        if (empty($results)) {
                            $errorMessage = trim((string) ($lookupResult['message'] ?? '')) ?: 'No PUPTAS applicant record matched the provided IDP user ID.';
                            $errorDetails = trim((string) ($lookupResult['body'] ?? ''));
                        }
                    } elseif ($source === 'database_info') {
                        $dbTable = in_array($dbTable, ['users', 'admins'], true) ? $dbTable : 'users';
                        $databaseInfo = $this->searchDatabaseInfoRecords($dbTable, $search);
                        $apiResponseMeta = [
                            'status' => 200,
                            'ok' => true,
                            'endpoint' => $endpoint,
                            'result_count' => count($databaseInfo),
                            'auth_mode' => 'superadmin-local',
                            'source' => $source,
                        ];

                        if (empty($databaseInfo)) {
                            $errorMessage = 'No database records matched the current search.';
                        }
                    } else {
                        $queryParams = [
                            'search' => $search,
                            'query'  => $search,
                            'q'      => $search,
                        ];
                        $fullUrlWithQuery = $endpoint . (str_contains($endpoint, '?') ? '&' : '?') . http_build_query($queryParams);

                        $client = Http::timeout((int) config('services.temp_api_testing.timeout', 20))
                            ->acceptJson();

                        $apiKey = trim((string) config('services.temp_api_testing.api_key', ''));
                        $apiHeader = trim((string) config('services.temp_api_testing.header', 'X-External-Api-Key'));
                        $authMode = 'none';

                        if ($apiKey !== '') {
                            $client = $client->withHeaders([$apiHeader => $apiKey]);
                            $authMode = 'custom-header';
                        }

                        $response = $client->get($fullUrlWithQuery);

                        $payload = $response->json();
                        $results = $this->normalizeApiTestingResults($payload, $search);
                        $apiResponseMeta = [
                            'status' => $response->status(),
                            'ok' => $response->successful(),
                            'endpoint' => $endpoint,
                            'result_count' => count($results),
                            'auth_mode' => $authMode,
                            'source' => $source,
                        ];

                        if (!$response->successful()) {
                            $errorMessage = 'The API request returned an error response.';
                            $errorDetails = trim((string) $response->body());
                        } elseif (empty($results)) {
                            $errorMessage = 'No matching records were found for the current search.';
                        }
                    }
                } catch (RequestException $exception) {
                    $response = $exception->response;
                    $status = $response?->status() ?? 500;
                    $body = trim((string) ($response?->body() ?? ''));

                    if ($source === 'faculty') {
                        $errorMessage = "FLSS returned an error response (HTTP {$status}).";
                        $apiResponseMeta = [
                            'status' => $status,
                            'ok' => false,
                            'endpoint' => $facultyEndpoint ?: $endpoint,
                            'result_count' => 0,
                            'auth_mode' => 'faculty-hmac',
                            'source' => $source,
                        ];
                    } else {
                        $errorMessage = "The external API returned an error response (HTTP {$status}).";
                    }

                    $errorDetails = $body !== '' ? $body : $exception->getMessage();
                } catch (\Throwable $exception) {
                    $errorMessage = 'Unable to reach the external API right now: ' . $exception->getMessage();
                    $errorDetails = $exception->getMessage();
                }
            }
        }

        return view('admin.api-testing', [
            'search' => $search,
            'source' => $source,
            'dbTable' => $dbTable,
            'selectedSystem' => $selectedSystem,
            'availableSystems' => $availableSystems,
            'results' => $results,
            'databaseInfo' => $databaseInfo,
            'apiResponseMeta' => $apiResponseMeta,
            'errorMessage' => $errorMessage,
            'errorDetails' => $errorDetails,
            'studentNumberSyncPendingCount' => $studentNumberSyncPendingCount,
        ]);
    }

    public function syncMissingStudentNumbers(Request $request, GuisisApiService $guisisApiService)
    {
        $admin = $this->currentAdminUser();
        abort_unless($admin instanceof User && $this->canAccessApiTesting($admin), 403);

        $singleUserId = max(0, (int) $request->input('user_id', 0));
        $mode = $singleUserId > 0 || $request->input('mode') === 'apply' ? 'apply' : 'preview';
        $batchSize = $singleUserId > 0 ? 1 : min(max((int) $request->input('batch_size', 25), 1), 25);
        $syncCursorKey = 'guisis_student_number_sync_cursor';
        $syncCursor = max(0, (int) SystemSetting::getValue($syncCursorKey, 0));
        $candidateQuery = $this->studentNumberSyncCandidateQuery()
            ->with('healthProfile');
        $candidates = $singleUserId > 0
            ? $candidateQuery->where('users.id', $singleUserId)->get()
            : $candidateQuery->where('users.id', '>', $syncCursor)
                ->orderBy('id')
                ->limit($batchSize)
                ->get();

        $summary = [
            'mode' => $mode,
            'batch_size' => $batchSize,
            'candidates' => $candidates->count(),
            'synced' => 0,
            'already_complete' => 0,
            'no_match' => 0,
            'missing_email' => 0,
            'failed' => 0,
            'manual_review' => 0,
            'appointment_records_updated' => 0,
            'cycle_completed' => false,
            'details' => [],
        ];

        if ($singleUserId > 0 && $candidates->isEmpty()) {
            $summary['failed']++;
            $summary['details'][] = [
                'user_id' => $singleUserId,
                'name' => 'Selected record',
                'email' => '',
                'status' => 'failed',
                'message' => 'This record no longer meets the current sync eligibility rules. No changes were made.',
            ];
            $summary['remaining'] = $this->studentNumberSyncCandidateQuery()->count();

            return redirect()
                ->route('admin.api-testing')
                ->with('student_number_sync_summary', $summary);
        }

        if ($singleUserId === 0 && $candidates->isEmpty() && $syncCursor > 0) {
            SystemSetting::putValue($syncCursorKey, '0');
            $summary['cycle_completed'] = true;
            $summary['remaining'] = $this->studentNumberSyncCandidateQuery()->count();
            $summary['details'][] = [
                'name' => 'Sync cycle complete',
                'email' => '',
                'status' => 'cycle_completed',
                'message' => 'The previous batch cycle reached the end of the candidate list. The next sync starts a new audit cycle.',
            ];

            return redirect()
                ->route('admin.api-testing')
                ->with('student_number_sync_summary', $summary);
        }

        foreach ($candidates as $user) {
            $email = strtolower(trim((string) $user->email));
            if ($email === '') {
                $summary['missing_email']++;
                $summary['details'][] = [
                    'user_id' => $user->id,
                    'name' => trim((string) ($user->name ?: implode(' ', array_filter([$user->first_name, $user->last_name])))) ?: 'Unnamed user',
                    'email' => '',
                    'status' => 'missing_email',
                    'message' => 'No local email address is available for GuiSIS lookup.',
                ];
                continue;
            }

            $duplicateLocalEmailCount = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->where('id', '!=', $user->id)
                ->count();
            if ($duplicateLocalEmailCount > 0) {
                $summary['manual_review']++;
                $summary['details'][] = [
                    'user_id' => $user->id,
                    'name' => trim((string) ($user->name ?: implode(' ', array_filter([$user->first_name, $user->last_name])))) ?: 'Unnamed user',
                    'email' => $email,
                    'status' => 'manual_review',
                    'message' => 'The email address is used by more than one local user, so this record was not matched automatically.',
                ];
                continue;
            }

            try {
                $localIdpUuid = strtolower($this->normalizeSyncIdentifier($user->student_id));
                $lookupRequests = [];
                if ($localIdpUuid !== '') {
                    $lookupRequests[] = [
                        'type' => 'idp',
                        'search' => trim((string) $user->student_id),
                    ];
                }
                if ($email !== '') {
                    $lookupRequests[] = [
                        'type' => 'email',
                        'search' => $email,
                    ];
                }
                $studentsByKey = [];
                $failedLookups = [];

                foreach ($lookupRequests as $lookupRequest) {
                    $lookupSearch = $lookupRequest['search'];
                    $lookupResult = $lookupRequest['type'] === 'email'
                        ? $guisisApiService->getStudentByEmailDetailed($lookupSearch)
                        : $guisisApiService->listStudentsDetailed([
                            'search' => $lookupSearch,
                            'page' => 1,
                            'page_size' => 25,
                        ]);

                    if (!($lookupResult['ok'] ?? false)) {
                        $failedLookups[] = trim((string) ($lookupResult['message'] ?? 'GuiSIS request failed.'));
                        continue;
                    }

                    foreach ($this->normalizeGuisisStudentResults($lookupResult['data'] ?? null, $lookupSearch) as $studentResult) {
                        $studentKey = strtolower(trim((string) ($studentResult['idp_uuid'] ?? '')));
                        $studentKey = $studentKey !== '' ? 'idp:' . $studentKey : strtolower(trim((string) ($studentResult['email'] ?? '')));
                        $studentKey = $studentKey !== '' ? $studentKey : 'record:' . sha1(json_encode($studentResult));
                        $studentsByKey[$studentKey] = $studentResult;
                    }
                }

                if ($studentsByKey === [] && $failedLookups !== []) {
                    $summary['failed']++;
                    $summary['details'][] = [
                        'user_id' => $user->id,
                        'name' => trim((string) ($user->name ?: implode(' ', array_filter([$user->first_name, $user->last_name])))) ?: 'Unnamed user',
                        'email' => $email,
                        'status' => 'failed',
                        'message' => $failedLookups[0] ?? 'GuiSIS request failed.',
                    ];
                    continue;
                }

                $students = array_values($studentsByKey);
                $emailMatches = collect($students)->filter(function (array $student) use ($email): bool {
                    return strtolower(trim((string) ($student['email'] ?? ''))) === $email;
                });
                $idpMatches = $localIdpUuid !== ''
                    ? collect($students)->filter(function (array $student) use ($localIdpUuid): bool {
                        return strtolower(trim((string) ($student['idp_uuid'] ?? ''))) === $localIdpUuid;
                    })
                    : collect();
                $emailMatch = $emailMatches->count() === 1 ? $emailMatches->first() : null;
                $idpMatch = $idpMatches->count() === 1 ? $idpMatches->first() : null;

                if ($emailMatches->count() > 1 || $idpMatches->count() > 1) {
                    $summary['manual_review']++;
                    $summary['details'][] = [
                        'user_id' => $user->id,
                        'name' => $emailMatch['name'] ?? 'Unnamed user',
                        'email' => $email,
                        'status' => 'manual_review',
                        'message' => 'GuiSIS returned multiple possible matches for this record.',
                    ];
                    continue;
                }

                if ($localIdpUuid !== '' && !$idpMatch && $emailMatch) {
                    $summary['manual_review']++;
                    $summary['details'][] = [
                        'user_id' => $user->id,
                        'name' => $emailMatch['name'] ?? 'Unnamed user',
                        'email' => $email,
                        'status' => 'manual_review',
                        'message' => trim((string) ($emailMatch['idp_uuid'] ?? '')) === ''
                            ? 'The local IDP UUID could not be verified against the GuiSIS email match.'
                            : 'The local IDP UUID does not match the GuiSIS record found by email.',
                    ];
                    continue;
                }

                $student = $localIdpUuid !== '' ? $idpMatch : $emailMatch;
                if (!$student) {
                    $summary['no_match']++;
                    $summary['details'][] = [
                        'user_id' => $user->id,
                        'name' => trim((string) ($user->name ?: implode(' ', array_filter([$user->first_name, $user->last_name])))) ?: 'Unnamed user',
                        'email' => $email,
                        'status' => 'no_match',
                        'message' => 'No exact GuiSIS email or IDP UUID match was found.',
                    ];
                    continue;
                }

                $studentNumber = trim((string) ($student['student_number'] ?? ''));
                $idpUuid = $this->normalizeSyncIdentifier($student['idp_uuid'] ?? '');
                $yearLevel = trim((string) ($student['year_level'] ?? ''));
                $section = trim((string) ($student['section'] ?? ''));
                $studentNumber = strtoupper($studentNumber) === 'N/A' ? '' : $studentNumber;
                $yearLevel = strtoupper($yearLevel) === 'N/A' ? '' : $yearLevel;
                $section = strtoupper($section) === 'N/A' ? '' : $section;
                $matchedBy = $localIdpUuid !== '' && $idpMatch ? 'IDP UUID' : 'Exact email';

                if (!$this->isOfficialStudentNumber($studentNumber)) {
                    $summary['no_match']++;
                    $summary['details'][] = [
                        'user_id' => $user->id,
                        'name' => $student['name'] ?? 'Unnamed user',
                        'email' => $email,
                        'matched_by' => $matchedBy,
                        'status' => 'no_student_number',
                        'message' => 'GuiSIS matched the student but returned no student number.',
                    ];
                    continue;
                }

                $profile = $user->healthProfile;
                $localUserStudentNumber = trim((string) ($user->student_number ?? ''));
                $localProfileStudentNumber = trim((string) optional($profile)->student_number);
                $localProfileIdpUuid = strtolower($this->normalizeSyncIdentifier(optional($profile)->student_id));
                if ($idpUuid !== '' && $localProfileIdpUuid !== '' && $localProfileIdpUuid !== $idpUuid) {
                    $summary['manual_review']++;
                    $summary['details'][] = [
                        'user_id' => $user->id,
                        'name' => $student['name'] ?? 'Unnamed user',
                        'email' => $email,
                        'matched_by' => $matchedBy,
                        'status' => 'manual_review',
                        'message' => 'A different IDP UUID already exists in the linked health profile.',
                    ];
                    continue;
                }
                if (($this->isOfficialStudentNumber($localUserStudentNumber) && strtoupper($localUserStudentNumber) !== strtoupper($studentNumber))
                    || ($this->isOfficialStudentNumber($localProfileStudentNumber) && strtoupper($localProfileStudentNumber) !== strtoupper($studentNumber))) {
                    $summary['manual_review']++;
                    $summary['details'][] = [
                        'user_id' => $user->id,
                        'name' => $student['name'] ?? 'Unnamed user',
                        'email' => $email,
                        'matched_by' => $matchedBy,
                        'status' => 'manual_review',
                        'message' => 'A different official student number already exists locally.',
                    ];
                    continue;
                }

                $studentNumberAlreadyAssigned = User::query()
                    ->where('id', '!=', $user->id)
                    ->whereNotNull('student_number')
                    ->whereRaw('UPPER(TRIM(student_number)) = ?', [strtoupper($studentNumber)])
                    ->exists();
                if ($studentNumberAlreadyAssigned) {
                    $summary['manual_review']++;
                    $summary['details'][] = [
                        'user_id' => $user->id,
                        'name' => $student['name'] ?? 'Unnamed user',
                        'email' => $email,
                        'matched_by' => $matchedBy,
                        'status' => 'manual_review',
                        'message' => 'The GuiSIS student number is already assigned to another local user. Verify the existing record before syncing; no changes were made.',
                    ];
                    continue;
                }

                $changes = [
                    'student_number' => !$this->isOfficialStudentNumber($localUserStudentNumber) ? $studentNumber : null,
                    'student_id' => $idpUuid !== '' && ($user->student_id === null || trim((string) $user->student_id) === '') ? $idpUuid : null,
                    'year' => $yearLevel !== '' && trim((string) $user->year) !== $yearLevel ? $yearLevel : null,
                    'section' => $section !== '' && trim((string) $user->section) !== $section ? $section : null,
                    'health_profile_student_id' => $profile && $idpUuid !== '' && $localProfileIdpUuid === '' ? $idpUuid : null,
                    'health_profile_student_number' => $profile && !$this->isOfficialStudentNumber($localProfileStudentNumber) ? $studentNumber : null,
                ];
                $hasChanges = collect($changes)->contains(static fn ($value): bool => $value !== null);

                if (!$hasChanges) {
                    $summary['already_complete']++;
                    $summary['details'][] = [
                        'user_id' => $user->id,
                        'name' => $student['name'] ?? 'Unnamed user',
                        'email' => $email,
                        'matched_by' => $matchedBy,
                        'status' => 'already_complete',
                        'message' => 'Local identity and academic fields already match the available data.',
                    ];
                    continue;
                }

                if ($mode === 'preview') {
                    $summary['synced']++;
                    $summary['details'][] = [
                        'user_id' => $user->id,
                        'name' => $student['name'] ?? 'Unnamed user',
                        'email' => $email,
                        'matched_by' => $matchedBy,
                        'status' => 'ready',
                        'message' => 'Ready to sync: ' . implode(', ', array_keys(array_filter($changes, static fn ($value): bool => $value !== null))),
                    ];
                    continue;
                }

                $appointmentsUpdated = 0;
                try {
                    DB::transaction(function () use ($user, $profile, $changes, $studentNumber, $idpUuid, &$appointmentsUpdated): void {
                        if ($changes['student_number'] !== null) {
                            $user->student_number = $changes['student_number'];
                        }
                        if ($changes['student_id'] !== null) {
                            $user->student_id = $changes['student_id'];
                        }
                        if ($changes['year'] !== null) {
                            $user->year = $changes['year'];
                        }
                        if ($changes['section'] !== null) {
                            $user->section = $changes['section'];
                        }
                        $user->save();

                        if ($profile && $changes['health_profile_student_number'] !== null) {
                            $profile->student_number = $studentNumber;
                        }
                        if ($profile && $changes['health_profile_student_id'] !== null) {
                            $profile->student_id = $changes['health_profile_student_id'];
                        }
                        if ($profile && ($changes['health_profile_student_number'] !== null || $changes['health_profile_student_id'] !== null)) {
                            $profile->save();
                        }

                        if ($changes['student_number'] !== null) {
                            $appointmentsUpdated += Appointment::query()
                                ->where('user_id', $user->id)
                                ->where(function ($query): void {
                                    $query->whereNull('student_number')
                                        ->orWhere('student_number', '')
                                        ->orWhereRaw('UPPER(student_number) LIKE ?', ['CLN-%'])
                                        ->orWhereRaw('UPPER(student_number) LIKE ?', ['LOC-%'])
                                        ->orWhereRaw('UPPER(student_number) LIKE ?', ['TEST-LOCAL%'])
                                        ->orWhereRaw('UPPER(student_number) IN (?, ?, ?, ?)', ['N/A', 'NA', 'NULL', 'UNKNOWN']);
                                })
                                ->update(['student_number' => $studentNumber]);
                        }

                        if ($idpUuid !== '') {
                            $appointmentsUpdated += Appointment::query()
                                ->where('user_id', $user->id)
                                ->where(function ($query) use ($idpUuid): void {
                                    $query->whereNull('student_id')->orWhere('student_id', '')->orWhere('student_id', '!=', $idpUuid);
                                })
                                ->update(['student_id' => $idpUuid]);
                        }
                    });
                } catch (\Illuminate\Database\UniqueConstraintViolationException $exception) {
                    $studentNumberConflict = User::query()
                        ->where('id', '!=', $user->id)
                        ->whereNotNull('student_number')
                        ->whereRaw('UPPER(TRIM(student_number)) = ?', [strtoupper($studentNumber)])
                        ->exists();
                    if (!$studentNumberConflict) {
                        throw $exception;
                    }

                    $summary['manual_review']++;
                    $summary['details'][] = [
                        'user_id' => $user->id,
                        'name' => $student['name'] ?? 'Unnamed user',
                        'email' => $email,
                        'matched_by' => $matchedBy,
                        'status' => 'manual_review',
                        'message' => 'The GuiSIS student number is already assigned to another local user. Verify the existing record before syncing; no changes were made.',
                    ];
                    continue;
                }

                $summary['synced']++;
                $summary['appointment_records_updated'] += $appointmentsUpdated;
                $summary['details'][] = [
                    'user_id' => $user->id,
                    'name' => $student['name'] ?? 'Unnamed user',
                    'email' => $email,
                    'matched_by' => $matchedBy,
                    'status' => 'synced',
                    'message' => 'Student number and available academic fields were synchronized.',
                ];
            } catch (\Throwable $exception) {
                \Log::warning('GuiSIS student number batch sync failed', [
                    'user_id' => $user->id,
                    'email' => SensitiveLogRedactor::email($email),
                    ...SensitiveLogRedactor::exceptionContext($exception),
                ]);
                $summary['failed']++;
                $summary['details'][] = [
                    'user_id' => $user->id,
                    'name' => trim((string) ($user->name ?: implode(' ', array_filter([$user->first_name, $user->last_name])))) ?: 'Unnamed user',
                    'email' => $email,
                    'status' => 'failed',
                    'message' => 'Unexpected error while processing this record.',
                ];
            }
        }

        if ($singleUserId === 0 && $mode === 'apply' && $candidates->isNotEmpty()) {
            SystemSetting::putValue($syncCursorKey, (string) $candidates->max('id'));
        }

        $summary['remaining'] = $this->studentNumberSyncCandidateQuery()->count();

        return redirect()
            ->route('admin.api-testing')
            ->with('student_number_sync_summary', $summary);
    }

    private function studentNumberSyncCandidateQuery()
    {
        $officialStudentNumberPattern = '^[0-9]{4}-[0-9]{5}-[A-Z]{2}-[0-9]+$';
        $wherePendingReferenceNumber = static function ($query, string $referenceColumn) use ($officialStudentNumberPattern): void {
            $query->whereNotNull($referenceColumn)
                ->whereRaw("TRIM({$referenceColumn}) != ''")
                ->whereRaw("UPPER(TRIM({$referenceColumn})) NOT REGEXP ?", ['^(CLN-|LOC-|TEST-LOCAL)'])
                ->whereRaw("UPPER(TRIM({$referenceColumn})) NOT IN (?, ?, ?, ?, ?)", ['N/A', 'NA', 'NULL', 'NONE', 'UNKNOWN'])
                ->whereRaw("UPPER(TRIM({$referenceColumn})) NOT REGEXP ?", [$officialStudentNumberPattern])
                ->whereRaw("UPPER(TRIM({$referenceColumn})) != UPPER(TRIM(COALESCE(users.student_id, '')))");
        };
        $whereMissingOfficialStudentNumber = static function ($query, string $studentNumberColumn) use ($officialStudentNumberPattern): void {
            $query->where(function ($studentNumberQuery) use ($studentNumberColumn, $officialStudentNumberPattern): void {
                $studentNumberQuery->whereNull($studentNumberColumn)
                    ->orWhereRaw("TRIM({$studentNumberColumn}) = ''")
                    ->orWhereRaw("UPPER(TRIM({$studentNumberColumn})) NOT REGEXP ?", [$officialStudentNumberPattern]);
            });
        };

        return User::query()
            ->where(function ($query): void {
                $query->whereRaw("LOWER(COALESCE(idp_role, '')) = ?", ['student'])
                    ->orWhereRaw("LOWER(COALESCE(user_type, '')) = ?", ['student'])
                    ->orWhere(function ($fallbackQuery): void {
                        $fallbackQuery->where(function ($typeQuery): void {
                            $typeQuery->whereNull('user_type')->orWhere('user_type', '');
                        })->whereRaw("LOWER(COALESCE(user_role, '')) = ?", ['student']);
                    });
            })
            ->whereHas('healthProfile')
            ->where(function ($query) use ($wherePendingReferenceNumber): void {
                $query->where(function ($userReferenceQuery) use ($wherePendingReferenceNumber): void {
                    $wherePendingReferenceNumber($userReferenceQuery, 'users.reference_number');
                })->orWhereHas('healthProfile', function ($profileReferenceQuery) use ($wherePendingReferenceNumber): void {
                    $wherePendingReferenceNumber($profileReferenceQuery, 'health_profiles.reference_number');
                });
            })
            ->where(function ($userStudentNumberQuery) use ($whereMissingOfficialStudentNumber): void {
                $whereMissingOfficialStudentNumber($userStudentNumberQuery, 'users.student_number');
            })
            ->whereHas('healthProfile', function ($profileStudentNumberQuery) use ($whereMissingOfficialStudentNumber): void {
                $whereMissingOfficialStudentNumber($profileStudentNumberQuery, 'health_profiles.student_number');
            });
    }

    private function isOfficialStudentNumber(?string $studentNumber): bool
    {
        $studentNumber = strtoupper(trim((string) $studentNumber));

        return $studentNumber !== ''
            && !str_starts_with($studentNumber, 'CLN-')
            && !str_starts_with($studentNumber, 'LOC-')
            && !str_starts_with($studentNumber, 'TEST-LOCAL')
            && !in_array($studentNumber, ['N/A', 'NA', 'NULL', 'NONE', 'UNKNOWN'], true)
            && !preg_match('/^[0-9A-F]{8}-[0-9A-F]{4}-[1-5][0-9A-F]{3}-[89AB][0-9A-F]{3}-[0-9A-F]{12}$/i', $studentNumber);
    }

    private function normalizeSyncIdentifier($value): string
    {
        $value = trim((string) $value);
        $normalized = strtoupper($value);

        return in_array($normalized, ['', 'N/A', 'NA', 'NULL', 'NONE', 'UNKNOWN'], true) ? '' : $value;
    }

    public function apiTestingUserHealthProfiles(Request $request, int $id)
    {
        $actor = Auth::user();
        abort_unless($actor instanceof User && $this->canAccessApiTesting($actor) && $this->isSuperadminAccount($actor), 403);

        User::findOrFail($id);

        $isFormField = static fn (string $key): bool => !preg_match(
            '/(^id$|^user_id$|_user_id$|password|token|(^|_)pin($|_)|signature|photo|_encrypted$|_path$|_upload$|_document$|_proof$|^pdf_|^file_|^created_at$|^updated_at$|^deleted_at$|^final_review_|^notification_|^puptas_sync_|^resubmission_|^pullout_|^privacy_consent_|^medical_certificate$)/i',
            $key
        );
        $fields = static function (array $values) use ($isFormField): array {
            $result = [];
            foreach ($values as $key => $value) {
                if (!is_string($key) || !$isFormField($key)) {
                    continue;
                }
                $result[] = [
                    'label' => ucwords(str_replace('_', ' ', $key)),
                    'value' => is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $value,
                ];
            }
            return $result;
        };

        $profiles = [];
        foreach ([
            ['table' => 'health_profiles', 'model' => HealthProfile::class, 'label' => 'Student / Applicant Health Profile'],
            ['table' => 'health_profile_emp', 'model' => EmployeeHealthProfile::class, 'label' => 'Employee Health Profile'],
            ['table' => 'dependents_profiles', 'model' => \App\Models\DependentsProfile::class, 'label' => 'Dependent Profile'],
            ['table' => 'guest_profiles', 'model' => \App\Models\GuestProfile::class, 'label' => 'Guest Profile'],
        ] as $source) {
            if (!Schema::hasTable($source['table'])) {
                continue;
            }
            $profile = $source['model']::query()->where('user_id', $id)->first();
            if ($profile) {
                $profiles[] = ['label' => $source['label'], 'fields' => $fields($profile->toArray())];
            }
        }

        $submissions = Schema::hasTable('health_form_submissions')
            ? HealthFormSubmission::query()->where('user_id', $id)->orderByDesc('created_at')->orderByDesc('id')->get()
            : collect();
        $versionCount = $submissions->count();
        $versions = $submissions->values()
                ->map(function (HealthFormSubmission $submission, int $index) use ($fields, $versionCount): array {
                    return [
                        'label' => 'Version '.($versionCount - $index),
                        'category' => $submission->category,
                        'status' => $submission->status,
                        'submitted_at' => optional($submission->submitted_at)->format('M d, Y g:i A'),
                        'fields' => $fields($submission->snapshotProfile()),
                    ];
                })->all();

        return response()->json(['profiles' => $profiles, 'versions' => $versions]);
    }

    public function updateApiTestingDatabaseRecord(Request $request, string $table, int $id)
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user), 403);

        if ($table === 'users') {
            $request->validate([
                'first_name' => 'nullable|string|max:255',
                'last_name' => 'nullable|string|max:255',
                'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($id)],
                'student_id' => 'nullable|string|max:255',
                'student_number' => 'nullable|string|max:255',
                'reference_number' => 'nullable|string|max:255',
                'employee_number' => 'nullable|string|max:255',
                'gender' => 'nullable|string|max:255',
                'clinic_account_type' => ['required', Rule::in(array_keys(User::CLINIC_ACCOUNT_TYPES))],
                'student_type' => [
                    'nullable',
                    Rule::requiredIf(fn () => $request->input('clinic_account_type') === 'student'),
                    Rule::in(User::STUDENT_TYPES),
                ],
                'applicant_type' => [
                    'nullable',
                    Rule::requiredIf(fn () => $request->input('clinic_account_type') === 'applicant'),
                    Rule::in(User::APPLICANT_TYPES),
                ],
                'user_role' => ['required', Rule::in(['student', 'student_assistant', 'admin', 'superadmin', 'super_admin'])],
                'status' => ['nullable', Rule::in(['active', 'inactive'])],
            ]);

            $user = User::findOrFail($id);
            $previousClinicAccountType = $user->clinicAccountTypeKey();
            $previousStudentType = trim((string) $user->student_type) ?: null;
            $previousApplicantType = trim((string) $user->applicant_type) ?: null;
            $targetClinicAccountType = $request->input('clinic_account_type');
            $targetStudentType = $targetClinicAccountType === 'student' ? $request->input('student_type') : null;
            $targetApplicantType = $targetClinicAccountType === 'applicant' ? $request->input('applicant_type') : null;
            $accountTypeCorrectionChanged = $previousClinicAccountType !== $targetClinicAccountType
                || ($targetClinicAccountType === 'student' && $previousStudentType !== $targetStudentType)
                || ($targetClinicAccountType === 'applicant' && $previousApplicantType !== $targetApplicantType);
            $user->first_name = $request->input('first_name');
            $user->last_name = $request->input('last_name');
            $user->name = trim(implode(' ', array_filter([$request->input('first_name'), $request->input('last_name')]))) ?: $user->name;
            $user->email = $request->input('email');
            $user->student_id = $request->input('student_id');
            if (Schema::hasColumn('users', 'student_number')) {
                $user->student_number = $request->input('student_number');
            }
            if (Schema::hasColumn('users', 'reference_number')) {
                $user->reference_number = $request->input('reference_number');
            }
            if (Schema::hasColumn('users', 'employee_number')) {
                $user->employee_number = $request->input('employee_number');
            }
            if (Schema::hasColumn('users', 'gender')) {
                $user->gender = $request->input('gender');
            }
            $user->user_role = User::normalizeRole($request->input('user_role'));
            if (Schema::hasColumn('users', 'user_type')) {
                $user->user_type = User::userTypeForClinicAccountType($request->input('clinic_account_type'));
            }
            if (Schema::hasColumn('users', 'student_type')) {
                $user->student_type = $request->input('clinic_account_type') === 'student'
                    ? $request->input('student_type')
                    : null;
            }
            if (Schema::hasColumn('users', 'applicant_type')) {
                $user->applicant_type = $request->input('clinic_account_type') === 'applicant'
                    ? $request->input('applicant_type')
                    : null;
            }
            if (Schema::hasColumn('users', 'status')) {
                $user->status = $request->input('status', 'active');
            }
            DB::transaction(function () use (
                $user,
                $accountTypeCorrectionChanged,
                $previousClinicAccountType,
                $targetClinicAccountType,
                $previousStudentType,
                $targetStudentType,
                $previousApplicantType,
                $targetApplicantType
            ) {
                $user->save();

                if ($accountTypeCorrectionChanged
                    && (Schema::hasTable('health_profiles') || Schema::hasTable('health_profile_emp'))
                    && Schema::hasTable('health_form_submissions')) {
                    app(HealthFormPdfSnapshotService::class)
                        ->refreshLatestDeclarationAfterAccountTypeCorrection(
                            $user,
                            $previousClinicAccountType ?: 'unknown',
                            $targetClinicAccountType,
                            $previousStudentType,
                            $targetStudentType,
                            $previousApplicantType,
                            $targetApplicantType
                        );
                }
            });

            return redirect()->route('admin.api-testing', ['source' => 'database_info', 'db_table' => 'users'])->with('success', 'User record updated.');
        }

        abort_unless($table === 'admins', 404);

        $request->validate([
            'first_name' => 'nullable|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'office' => 'nullable|string|max:255',
            'access_level' => 'nullable|string|max:255',
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        $admin = Admin::findOrFail($id);
        if (Admin::hasColumn('first_name')) {
            $admin->first_name = $request->input('first_name');
        }
        if (Admin::hasColumn('last_name')) {
            $admin->last_name = $request->input('last_name');
        }
        if (Admin::hasColumn('name')) {
            $admin->name = trim(implode(' ', array_filter([$request->input('first_name'), $request->input('last_name')]))) ?: $admin->name;
        }
        if (Admin::hasColumn('email')) {
            $admin->email = $request->input('email');
        }
        if (Admin::hasColumn('email_address')) {
            $admin->email_address = $request->input('email');
        }
        if (Admin::hasColumn('office')) {
            $admin->office = $request->input('office');
        }
        if (Admin::hasColumn('access_level')) {
            $admin->access_level = $request->input('access_level');
        }
        if (Admin::hasColumn('status')) {
            $admin->status = $request->input('status', 'active');
        }
        $admin->save();

        return redirect()->route('admin.api-testing', ['source' => 'database_info', 'db_table' => 'admins'])->with('success', 'Admin record updated.');
    }

    private function externalApiTestingSystems(): array
    {
        $databaseSystems = collect();

        if (Schema::hasTable('integration_clients')) {
            $databaseSystems = IntegrationClient::query()
                ->where('is_active', true)
                ->orderBy('system_name')
                ->pluck('system_key');
        }

        return $databaseSystems
            ->map(fn ($system) => strtolower(trim((string) $system)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function resolveExternalApiTestingSystemMeta(string $selectedSystem): array
    {
        $system = strtolower(trim($selectedSystem));
        $client = null;

        if (Schema::hasTable('integration_clients')) {
            $client = IntegrationClient::query()
                ->whereRaw('LOWER(system_key) = ?', [$system])
                ->where('is_active', true)
                ->first();
        }

        if ($system === '') {
            return [false, null, 'Choose an external system first to test the Admin Hub integration token configuration.'];
        }

        if ($client) {
            return [true, [
                'system' => $system,
                'header_name' => 'Authorization',
                'system_header_name' => trim((string) config('services.external_admin_profile.system_header', 'X-External-System')),
                'auth_mode' => 'sanctum-bearer-token',
                'api_key_preview' => 'Bearer token stored hashed in database',
                'auth_note' => 'Use the issued TOKEN_ID|RANDOM_SECRET as the Bearer token. The plaintext token cannot be viewed again after issuing.',
            ], null];
        }

        return [false, null, 'No active integration client is configured for the selected external system. Admin Hub requires a generated integration token; static keys are not accepted.'];
    }

    private function searchDatabaseInfoRecords(string $table, string $search): array
    {
        if ($table === 'admins') {
            $query = Admin::query();

            if ($search !== '') {
                $query->where(function ($builder) use ($search) {
                    foreach (['admin_id', 'name', 'first_name', 'last_name', 'email', 'email_address', 'office', 'access_level', 'status'] as $column) {
                        if (Admin::hasColumn($column)) {
                            $builder->orWhere($column, 'like', '%' . $search . '%');
                        }
                    }
                });
            }

            return $query->orderByDesc('admin_id')
                ->limit(100)
                ->get()
                ->map(function (Admin $admin) {
                    return [
                        'id' => $admin->admin_id,
                        'name' => $admin->name ?: trim(implode(' ', array_filter([$admin->first_name, $admin->last_name]))),
                        'email' => $admin->email_address ?: $admin->email,
                        'status' => $admin->status ?? 'N/A',
                        'primary' => [
                            'Admin ID' => $admin->admin_id,
                            'First Name' => $admin->first_name ?? 'N/A',
                            'Last Name' => $admin->last_name ?? 'N/A',
                            'Email' => $admin->email_address ?: ($admin->email ?? 'N/A'),
                            'Office' => $admin->office ?? 'N/A',
                            'Access Level' => $admin->access_level ?? 'N/A',
                            'Status' => $admin->status ?? 'N/A',
                            'Updated At' => optional($admin->updated_at)->toIso8601String() ?? 'N/A',
                        ],
                        'raw' => $admin->toArray(),
                    ];
                })
                ->values()
                ->all();
        }

        $query = User::query();
        foreach ([
            'health_profiles' => 'healthProfile',
            'health_profile_emp' => 'employeeHealthProfile',
            'admin_hub' => 'adminHubProfile',
        ] as $tableName => $relationName) {
            if (Schema::hasTable($tableName)) {
                $query->with($relationName);
            }
        }

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                foreach (['id', 'student_id', 'student_number', 'reference_number', 'employee_number', 'name', 'first_name', 'last_name', 'email', 'user_role', 'status'] as $column) {
                    if (Schema::hasColumn('users', $column)) {
                        $builder->orWhere($column, 'like', '%' . $search . '%');
                    }
                }
            });
        }

        return $query->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(function (User $user) {
                $raw = $user->toArray();
                $raw['clinic_account_type'] = $user->clinicAccountTypeKey();

                return [
                    'id' => $user->id,
                    'name' => $user->name ?: trim(implode(' ', array_filter([$user->first_name, $user->last_name]))),
                    'email' => $user->email,
                    'status' => $user->status ?? 'N/A',
                    'primary' => [
                        'User ID' => $user->id,
                        'Student ID' => $user->student_id ?? 'N/A',
                        'Student Number' => $user->student_number ?? 'N/A',
                        'Reference Number' => $user->reference_number ?? 'N/A',
                        'Employee Number' => $user->employee_number ?? 'N/A',
                        'First Name' => $user->first_name ?? 'N/A',
                        'Last Name' => $user->last_name ?? 'N/A',
                        'Email' => $user->email ?? 'N/A',
                        'Role' => $user->user_role ?? 'N/A',
                        'Status' => $user->status ?? 'N/A',
                        'Updated At' => optional($user->updated_at)->toIso8601String() ?? 'N/A',
                    ],
                    'raw' => $raw,
                ];
            })
            ->values()
            ->all();
    }

    private function searchLocalAdminsForApiTesting(string $search): array
    {
        if (!Schema::hasTable('admins')) {
            return [];
        }

        $query = Admin::query();

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                foreach (['admin_id', 'name', 'first_name', 'middle_name', 'last_name', 'email', 'email_address', 'office', 'access_level', 'role'] as $column) {
                    if (!Admin::hasColumn($column)) {
                        continue;
                    }

                    $builder->orWhere($column, 'like', '%' . $search . '%');
                }
            });
        }

        $orderColumn = 'admin_id';
        foreach (['name', 'first_name', 'admin_id'] as $candidateColumn) {
            if (Admin::hasColumn($candidateColumn)) {
                $orderColumn = $candidateColumn;
                break;
            }
        }

        $records = $query->orderBy($orderColumn)->limit(20)->get()->map(function (Admin $admin) {
            $fields = $admin->toArray();
            $name = trim((string) ($fields['name'] ?? trim(($fields['first_name'] ?? '') . ' ' . ($fields['middle_name'] ?? '') . ' ' . ($fields['last_name'] ?? '') . ' ' . ($fields['suffix_name'] ?? ''))));
            $resolvedStatus = $this->resolveLocalAdminApiTestingStatus($fields);

            return [
                'identifier' => (string) ($fields['admin_id'] ?? 'N/A'),
                'admin_id' => (string) ($fields['admin_id'] ?? 'N/A'),
                'name' => $name !== '' ? $name : 'N/A',
                'first_name' => (string) ($fields['first_name'] ?? 'N/A'),
                'middle_name' => (string) ($fields['middle_name'] ?? 'N/A'),
                'last_name' => (string) ($fields['last_name'] ?? 'N/A'),
                'suffix_name' => (string) ($fields['suffix_name'] ?? 'N/A'),
                'email' => (string) ($fields['email'] ?? $fields['email_address'] ?? 'N/A'),
                'birthday' => (string) ($fields['birthday'] ?? 'N/A'),
                'age' => (string) ($fields['age'] ?? 'N/A'),
                'gender' => (string) ($fields['gender'] ?? 'N/A'),
                'civil_status' => (string) ($fields['civil_status'] ?? 'N/A'),
                'role' => (string) ($fields['access_level'] ?? $fields['role'] ?? 'N/A'),
                'access_level' => (string) ($fields['access_level'] ?? $fields['role'] ?? 'N/A'),
                'office' => (string) ($fields['office'] ?? 'N/A'),
                'contact_number' => (string) ($fields['contact_no'] ?? $fields['emergency_contact_no'] ?? 'N/A'),
                'address' => (string) ($fields['address'] ?? 'N/A'),
                'status' => $resolvedStatus,
                'emergency_contact_person' => (string) ($fields['emergency_contact_person'] ?? 'N/A'),
                'emergency_contact_no' => (string) ($fields['emergency_contact_no'] ?? 'N/A'),
                'last_updated' => (string) ($fields['updated_at'] ?? 'N/A'),
                'fields' => $fields,
            ];
        })->values()->all();

        return $records;
    }

    private function searchLocalAdminOptionsForApiTesting(string $search): array
    {
        if (!Schema::hasTable('admins')) {
            return [];
        }

        $query = Admin::query();

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                foreach (['admin_id', 'first_name', 'last_name', 'suffix_name', 'email', 'email_address'] as $column) {
                    if (!Admin::hasColumn($column)) {
                        continue;
                    }

                    $builder->orWhere($column, 'like', '%' . $search . '%');
                }
            });
        }

        return $query->orderBy($this->resolveAdminApiTestingOrderColumn())
            ->limit(50)
            ->get()
            ->map(function (Admin $admin) {
                $fields = $admin->toArray();
                $firstName = (string) ($fields['first_name'] ?? 'N/A');
                $lastName = (string) ($fields['last_name'] ?? 'N/A');
                $suffixName = $fields['suffix_name'] ?? null;

                return [
                    'identifier' => (string) ($fields['admin_id'] ?? 'N/A'),
                    'admin_id' => (string) ($fields['admin_id'] ?? 'N/A'),
                    'name' => trim(implode(' ', array_filter([$firstName, $lastName, $suffixName]))) ?: 'N/A',
                    'first_name' => $firstName,
                    'middle_name' => 'N/A',
                    'last_name' => $lastName,
                    'suffix_name' => $suffixName ?: 'N/A',
                    'email' => (string) ($fields['email'] ?? $fields['email_address'] ?? 'N/A'),
                    'birthday' => 'N/A',
                    'age' => 'N/A',
                    'gender' => 'N/A',
                    'civil_status' => 'N/A',
                    'role' => 'N/A',
                    'access_level' => 'N/A',
                    'office' => 'N/A',
                    'contact_number' => 'N/A',
                    'address' => 'N/A',
                    'status' => $this->resolveLocalAdminApiTestingStatus($fields),
                    'emergency_contact_person' => 'N/A',
                    'emergency_contact_no' => 'N/A',
                    'last_updated' => (string) ($fields['updated_at'] ?? 'N/A'),
                    'fields' => [
                        'id' => (string) ($fields['admin_id'] ?? 'N/A'),
                        'first_name' => $firstName,
                        'last_name' => $lastName,
                        'suffix_name' => $suffixName,
                        'email' => (string) ($fields['email'] ?? $fields['email_address'] ?? 'N/A'),
                        'status' => $this->resolveLocalAdminApiTestingStatus($fields),
                    ],
                ];
            })
            ->values()
            ->all();
    }

    private function resolveAdminApiTestingOrderColumn(): string
    {
        foreach (['first_name', 'name', 'admin_id'] as $candidateColumn) {
            if (Admin::hasColumn($candidateColumn)) {
                return $candidateColumn;
            }
        }

        return 'admin_id';
    }

    private function resolveLocalAdminApiTestingStatus(array $fields): string
    {
        $rawStatus = trim((string) ($fields['status'] ?? ''));
        if ($rawStatus !== '') {
            return $rawStatus;
        }

        if (!Schema::hasTable('users')) {
            return 'N/A';
        }

        $emails = array_values(array_filter(array_unique(array_map(static function ($value) {
            return trim((string) $value);
        }, [
            $fields['email'] ?? null,
            $fields['email_address'] ?? null,
        ]))));

        if ($emails === []) {
            return 'N/A';
        }

        $linkedUser = User::query()->whereIn('email', $emails)->first();
        if (!$linkedUser) {
            return 'inactive';
        }

        foreach (['status', 'account_status'] as $column) {
            if (Schema::hasColumn('users', $column)) {
                $value = trim((string) $linkedUser->getAttribute($column));
                if ($value !== '') {
                    return strtolower($value);
                }
            }
        }

        if (Schema::hasColumn('users', 'is_active')) {
            return (bool) $linkedUser->getAttribute('is_active') ? 'active' : 'inactive';
        }

        return 'active';
    }

    private function normalizeApiTestingResults($payload, string $search): array
    {
        if (!is_array($payload)) {
            return [];
        }

        $records = $payload['data'] ?? $payload['results'] ?? $payload['records'] ?? $payload;
        if (!is_array($records)) {
            return [];
        }

        if (is_array($records) && isset($records['faculties']) && is_array($records['faculties'])) {
            $items = $records['faculties'];
        } elseif (array_is_list($records)) {
            $items = $records;
        } else {
            $items = [$records];
        }
        $needle = strtolower($search);
        $normalized = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $profile = isset($item['profile']) && is_array($item['profile'])
                ? $item['profile']
                : [];
            $itemFields = isset($item['fields']) && is_array($item['fields'])
                ? $item['fields']
                : [];
            $profileAddress = isset($profile['address']) && is_array($profile['address'])
                ? $profile['address']
                : [];
            $program = isset($item['program']) && is_array($item['program']) ? $item['program'] : [];
            $firstName = trim((string) ($item['first_name'] ?? $item['firstName'] ?? $itemFields['first_name'] ?? $itemFields['firstName'] ?? $profile['first_name'] ?? $profile['firstName'] ?? ''));
            $middleName = trim((string) ($item['middle_name'] ?? $item['middleName'] ?? $itemFields['middle_name'] ?? $itemFields['middleName'] ?? $profile['middle_name'] ?? $profile['middleName'] ?? ''));
            $lastName = trim((string) ($item['last_name'] ?? $item['lastName'] ?? $itemFields['last_name'] ?? $itemFields['lastName'] ?? $profile['last_name'] ?? $profile['lastName'] ?? ''));
            $suffixName = trim((string) ($item['suffix_name'] ?? $item['suffixName'] ?? $itemFields['suffix_name'] ?? $itemFields['suffixName'] ?? $profile['suffix_name'] ?? $profile['suffixName'] ?? ''));
            $structuredName = trim(implode(' ', array_filter([
                $firstName,
                $middleName,
                $lastName,
                $suffixName,
            ])));
            $name = $structuredName !== ''
                ? $structuredName
                : trim((string) ($item['name'] ?? $item['fullName'] ?? ''));
            $email = trim((string) ($item['email'] ?? $item['email_address'] ?? $item['emailAddress'] ?? ''));
            $studentNumber = trim((string) ($item['student_number'] ?? $item['studentNumber'] ?? $itemFields['student_number'] ?? $itemFields['studentNumber'] ?? ''));
            $idpUuid = trim((string) ($item['idp_uuid'] ?? $item['idpUuid'] ?? $itemFields['idp_uuid'] ?? $itemFields['idpUuid'] ?? ''));
            $identifier = trim((string) ($item['faculty_code'] ?? $item['faculty_id'] ?? $item['admin_id'] ?? ''));
            if ($identifier === '') {
                $identifier = $studentNumber !== ''
                    ? $studentNumber
                    : trim((string) ($item['student_id'] ?? $item['employee_id'] ?? $item['id'] ?? ''));
            }
            $birthday = trim((string) ($item['birthday'] ?? $profile['birthday'] ?? $item['dob'] ?? $item['date_of_birth'] ?? ''));
            $role = trim((string) ($item['faculty_type'] ?? $item['role'] ?? $item['access_level'] ?? $item['designation'] ?? ''));
            $office = trim((string) ($item['office'] ?? $item['offices'] ?? $item['department'] ?? ''));
            $contactNumber = trim((string) ($item['contact_no'] ?? $item['contact_number'] ?? $item['phone'] ?? $item['mobile'] ?? ''));
            $address = trim((string) ($item['address'] ?? $item['home_address'] ?? $this->formatApiTestingAddress($profileAddress)));
            $status = trim((string) ($item['status'] ?? ($item['is_active'] ?? '')));
            $courseCode = trim((string) ($item['course_code'] ?? $item['courseCode'] ?? $program['code'] ?? ''));
            $courseName = trim((string) ($item['course_name'] ?? $item['courseName'] ?? $program['name'] ?? ''));
            $yearLevel = trim((string) ($item['year_level'] ?? $item['yearLevel'] ?? ''));
            $section = trim((string) ($item['section'] ?? $item['section_name'] ?? $item['sectionName'] ?? ''));
            $gender = trim((string) ($item['gender'] ?? $item['sex'] ?? $item['genderName'] ?? $profile['gender'] ?? ''));

            $haystack = strtolower(implode(' ', array_filter([
                $name,
                $email,
                $identifier,
                json_encode($item),
            ])));

            if ($needle !== '' && !str_contains($haystack, $needle)) {
                continue;
            }

            $normalized[] = [
                'identifier' => $identifier !== '' ? $identifier : 'N/A',
                'student_number' => $studentNumber !== '' ? $studentNumber : 'N/A',
                'idp_uuid' => $idpUuid !== '' ? $idpUuid : 'N/A',
                'admin_id' => trim((string) ($item['admin_id'] ?? $item['id'] ?? '')) ?: 'N/A',
                'name' => $name !== '' ? $name : 'N/A',
                'first_name' => $firstName !== '' ? $firstName : 'N/A',
                'middle_name' => $middleName !== '' ? $middleName : 'N/A',
                'last_name' => $lastName !== '' ? $lastName : 'N/A',
                'suffix_name' => $suffixName !== '' ? $suffixName : 'N/A',
                'email' => $email !== '' ? $email : 'N/A',
                'birthday' => $birthday !== '' ? $birthday : 'N/A',
                'age' => trim((string) ($item['age'] ?? '')) ?: 'N/A',
                'gender' => $gender !== '' ? $gender : 'N/A',
                'course' => $courseName !== '' ? $courseName : ($courseCode !== '' ? $courseCode : 'N/A'),
                'course_code' => $courseCode !== '' ? $courseCode : 'N/A',
                'year_level' => $yearLevel !== '' ? $yearLevel : 'N/A',
                'section' => $section !== '' ? $section : 'N/A',
                'civil_status' => trim((string) ($item['civil_status'] ?? '')) ?: 'N/A',
                'role' => $role !== '' ? $role : 'N/A',
                'access_level' => trim((string) ($item['access_level'] ?? $item['role'] ?? '')) ?: ($role !== '' ? $role : 'N/A'),
                'office' => $office !== '' ? $office : 'N/A',
                'contact_number' => $contactNumber !== '' ? $contactNumber : 'N/A',
                'address' => $address !== '' ? $address : 'N/A',
                'status' => $this->normalizeApiTestingStatusValue($status),
                'emergency_contact_person' => trim((string) ($item['emergency_contact_person'] ?? '')) ?: 'N/A',
                'emergency_contact_no' => trim((string) ($item['emergency_contact_no'] ?? '')) ?: 'N/A',
                'last_updated' => trim((string) ($item['last_updated'] ?? $item['updated_at'] ?? '')) ?: 'N/A',
                'fields' => $item,
            ];
        }

        return array_slice($normalized, 0, 20);
    }

    private function normalizeGuisisStudentResults($payload, string $search): array
    {
        if (!is_array($payload)) {
            return [];
        }

        $students = $payload['students']
            ?? $payload['data']['students']
            ?? $payload['data']['items']
            ?? $payload['data']['results']
            ?? $payload['data']['records']
            ?? $payload['data']['matches']
            ?? $payload['items']
            ?? $payload['results']
            ?? $payload['records']
            ?? $payload['matches']
            ?? $payload['data']
            ?? [];
        if ($students === [] && (isset($payload['studentNumber']) || isset($payload['email']) || isset($payload['idpUuid']))) {
            $students = $payload;
        }
        if (!is_array($students)) {
            return [];
        }

        if (!array_is_list($students)) {
            $students = [$students];
        }

        return $this->normalizeApiTestingResults($students, $search);
    }

    private function formatApiTestingAddress(array $address): string
    {
        $parts = array_values(array_filter(array_map(static function ($value) {
            return trim((string) $value);
        }, [
            $address['house_num'] ?? null,
            $address['street'] ?? null,
            $address['barangay'] ?? null,
            $address['city'] ?? null,
            $address['province'] ?? null,
            $address['country'] ?? null,
            $address['zipcode'] ?? null,
        ])));

        return implode(', ', $parts);
    }

    private function normalizeApiTestingStatusValue($status): string
    {
        if (is_bool($status)) {
            return $status ? 'active' : 'inactive';
        }

        $normalized = strtolower(trim((string) $status));
        if ($normalized === '') {
            return 'N/A';
        }

        return match ($normalized) {
            '1', 'true', 'active', 'enabled' => 'active',
            '0', 'false', 'inactive', 'disabled' => 'inactive',
            default => $normalized,
        };
    }

    private function issuedHealthProfilesQuery($query)
    {
        $approvedSubmissionStatuses = [
            HealthFormSubmission::STATUS_APPROVED,
            'Approved',
        ];

        return (clone $query)
            ->whereNull('clearance_revoked_at')
            ->where(function ($pulloutQuery) {
                $pulloutQuery->whereNull('pullout_status')
                    ->orWhereNotIn('pullout_status', [
                        HealthProfile::PULLOUT_PENDING,
                        HealthProfile::PULLOUT_COMPLETED,
                    ]);
            })
            ->where(function ($statusQuery) {
                $statusQuery->whereNull('clearance_status')
                    ->orWhere('clearance_status', '!=', 'Withdrawn');
            })
            ->where(function ($builder) use ($approvedSubmissionStatuses) {
                $builder->whereIn('clearance_status', ['Issued', 'Fully Cleared'])
                    ->orWhereHas('healthFormSubmissions', function ($submissionQuery) use ($approvedSubmissionStatuses) {
                        $submissionQuery->whereIn('status', $approvedSubmissionStatuses)
                            ->whereNotNull('approved_at');
                    });
            });
    }

    private function applyHistoricalApprovedHealthFormSnapshot(HealthProfile $record): HealthProfile
    {
        if ($record->clearance_revoked_at
            || in_array($record->pullout_status, [HealthProfile::PULLOUT_PENDING, HealthProfile::PULLOUT_COMPLETED], true)
            || strcasecmp(trim((string) $record->clearance_status), 'Withdrawn') === 0) {
            return $record;
        }

        if (in_array((string) $record->clearance_status, ['Issued', 'Fully Cleared'], true)) {
            return $record;
        }

        $submission = $record->latestApprovedHealthFormSubmission;
        if (!$submission) {
            return $record;
        }

        $snapshot = $submission->snapshotProfile();
        $snapshotFields = [
            'student_id',
            'student_number',
            'reference_number',
            'health_form_category',
            'suffix_name',
            'school_year',
            'home_address',
            'street',
            'barangay',
            'municipality',
            'province',
            'zipcode',
            'birthday',
            'student_photo',
            'health_declaration',
            'digital_signature',
            'guardian_signature',
            'height',
            'weight',
            'age',
            'sex',
            'civil_status',
            'course_college',
            'course_code',
            'blood_type',
            'guardian_name',
            'landline',
            'cellphone',
            'chest_xray_result',
            'xray_date',
            'xray_findings',
            'xray_findings_details',
            'has_disability',
            'disability_type',
            'has_illness',
            'medical_history',
            'other_illness',
            'food_allergies',
            'no_allergies',
            'medicine_allergies',
            'other_med_allergies',
            'is_smoker',
            'is_drinker',
            'covid_vaccinated',
            'vaccine_history',
            'pwd_id_proof',
            'medical_certificate',
            'doctor_name',
            'med_cert_date',
            'med_cert_findings',
            'med_cert_findings_details',
            'medical_assessment_upload',
            'medical_condition_remarks',
        ];

        foreach ($snapshotFields as $field) {
            if (array_key_exists($field, $snapshot)) {
                $record->setAttribute($field, $snapshot[$field]);
            }
        }

        if ($record->user) {
            app(HealthProfileSnapshotService::class)->applySubmissionUserSnapshot($record->user, $submission);
        }

        $record->setAttribute('clearance_status', 'Fully Cleared');
        if ($submission->approved_at) {
            $record->setAttribute('verified_at', $submission->approved_at);
            $record->setAttribute('updated_at', $submission->approved_at);
        }

        return $record;
    }

    private function resolveAdminHealthProfileAudience(HealthProfile $profile): string
    {
        $user = $profile->user;
        $userType = strtolower(trim((string) ($user?->user_type ?: $user?->idp_role ?: $user?->user_role ?: '')));
        $accountType = $user?->clinicAccountTypeKey();

        if ($accountType === 'dependent'
            || str_contains($userType, 'dependent')
            || str_contains($userType, 'guest')) {
            return 'dependent';
        }

        foreach ([$profile->student_number, $user?->student_number] as $value) {
            $studentNumber = strtoupper(trim((string) $value));
            if (preg_match('/^\d{4}-\d{5}-[A-Z]{2}-\d+$/', $studentNumber) === 1) {
                return 'student';
            }
        }

        return 'applicant';
    }

    private function medicalAssessmentSnapshotValue(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('M j, Y');
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value)) {
            $items = [];
            foreach ($value as $key => $item) {
                if (is_array($item)) {
                    $item = $this->medicalAssessmentSnapshotValue($item);
                } elseif (is_bool($item)) {
                    $item = $item ? 'Yes' : 'No';
                }

                if (!is_scalar($item) || trim((string) $item) === '') {
                    continue;
                }

                $items[] = is_string($key)
                    ? \Illuminate\Support\Str::headline($key) . ': ' . trim((string) $item)
                    : trim((string) $item);
            }

            return $items !== [] ? implode('; ', $items) : 'Not recorded';
        }

        $value = trim((string) ($value ?? ''));

        return $value !== '' ? $value : 'Not recorded';
    }

    private function healthProfileMedicalAssessmentSnapshot(HealthProfile $profile): array
    {
        $splitAddress = collect([
            $profile->street,
            $profile->barangay,
            $profile->municipality,
            $profile->province,
        ])->map(fn ($part) => trim((string) $part))
            ->filter()
            ->implode(', ');
        $address = $splitAddress !== '' ? $splitAddress : $profile->home_address;
        $storedCourse = $profile->course_college ?: $profile->user?->course;
        $courseCode = $profile->course_code ?: $this->medicalAssessmentCourseCode($storedCourse);

        $fields = [
            'Personal Information' => [
                'Full name' => $profile->user?->name,
                'Student number' => $profile->student_number ?: $profile->user?->student_number,
                'Email address' => $profile->user?->email,
                'Date of birth' => $profile->birthday ?: $profile->user?->DOB,
                'Sex' => $profile->sex ?: $profile->user?->gender,
                'Contact number' => $profile->user?->contact_no,
            ],
            'Address' => [
                'Address' => $address,
                'ZIP code' => $profile->zipcode,
            ],
            'Emergency Contact' => [
                'Emergency contact person' => $profile->guardian_name,
                'Emergency contact number' => $profile->cellphone,
                'Landline' => $profile->landline,
            ],
            'Academic Information' => [
                'Course Code' => $courseCode ?: $storedCourse,
                'Year' => $profile->user?->year,
                'Section' => $profile->user?->section,
            ],
            'Medical History' => [
                'Known illness' => $profile->has_illness,
                'Medical conditions' => $profile->medical_history,
                'Other illness' => $profile->other_illness,
                'Blood type' => $profile->blood_type,
                'Disability' => $profile->has_disability,
                'Disability type' => $profile->disability_type,
            ],
            'Allergies' => [
                'Known allergies' => $profile->no_allergies === null ? null : ($profile->no_allergies ? 'No' : 'Yes'),
                'Food allergies' => $profile->food_allergies,
                'Medicine allergies' => $profile->medicine_allergies,
                'Other medicine allergies' => $profile->other_med_allergies,
            ],
            'Lifestyle & Immunization' => [
                'Smoking' => $profile->is_smoker,
                'Alcohol use' => $profile->is_drinker,
                'COVID-19 vaccination' => $profile->covid_vaccinated,
                'Vaccine history' => $profile->vaccine_history,
                'COVID-19 positive' => $profile->covid_positive,
                'COVID-19 positive date' => $profile->covid_positive_date,
            ],
            'Vitals & Assessment' => [
                'Height' => $profile->height,
                'Weight' => $profile->weight,
                'Blood pressure' => $profile->blood_pressure,
                'Pulse rate' => $profile->pulse_rate,
                'Respiratory rate' => $profile->respiratory_rate,
                'Temperature' => $profile->temperature,
                'Assessment date' => $profile->assessment_date,
                'Physical assessment status' => $profile->physical_assessment_status,
                'Assessment remarks' => $profile->med_assessment_remarks ?: $profile->assessment_remarks,
                'Medical condition remarks' => $profile->medical_condition_remarks,
                'Final review remarks' => $profile->pending_reason,
            ],
            'Medical Certificate & Imaging' => [
                '2x2 student photo' => filled($profile->student_photo) ? 'Uploaded' : 'Not uploaded',
                'Health declaration' => filled($profile->health_declaration) ? 'Uploaded' : 'Not uploaded',
                'Medical certificate' => filled($profile->medical_certificate) ? 'Uploaded' : 'Not uploaded',
                'Certificate doctor' => $profile->doctor_name ?: $profile->medical_certificate_issued_by,
                'Certificate date' => $profile->med_cert_date ?: $profile->medical_certificate_issued_at,
                'Certificate findings' => $profile->med_cert_findings,
                'Certificate findings details' => $profile->med_cert_findings_details,
                'Chest X-ray report' => filled($profile->chest_xray_result) ? 'Uploaded' : 'Not uploaded',
                'Chest X-ray result' => $profile->chest_xray_result_text,
                'Chest X-ray date' => $profile->chest_xray_date ?: $profile->xray_date,
                'Chest X-ray findings' => $profile->xray_findings,
                'Chest X-ray findings details' => $profile->xray_findings_details,
                'Other medical assessment file' => filled($profile->medical_assessment_upload) ? 'Uploaded' : 'Not uploaded',
            ],
            'Referral' => [
                'Referral details' => $profile->referral_details,
                'Encoded findings' => $profile->encode_remarks,
            ],
        ];

        if (strtolower(trim((string) $profile->has_disability)) === 'yes') {
            $fields['Medical Certificate & Imaging']['PWD ID proof'] = filled($profile->pwd_id_proof) ? 'Uploaded' : 'Not uploaded';
        }

        return collect($fields)
            ->map(fn (array $items) => collect($items)
                ->map(fn ($value) => $this->medicalAssessmentSnapshotValue($value))
                ->all())
            ->all();
    }

    private function medicalAssessmentCourseCatalog(): array
    {
        return [
            'BSBA-HRM' => 'Bachelor of Science in Business Administration major in Human Resource Management',
            'BSBA-MM' => 'Bachelor of Science in Business Administration major in Marketing Management',
            'BSECE' => 'Bachelor of Science in Electronics Engineering',
            'BSIT' => 'Bachelor of Science in Information Technology',
            'BSME' => 'Bachelor of Science in Mechanical Engineering',
            'BSOA' => 'Bachelor of Science in Office Administration',
            'BSPSY' => 'Bachelor of Science in Psychology',
            'BSED-ENGLISH' => 'Bachelor of Secondary Education major in English',
            'BSED-MATH' => 'Bachelor of Secondary Education major in Mathematics',
            'DIT' => 'Diploma in Information Technology',
            'DOMT' => 'Diploma in Office Management Technology',
        ];
    }

    private function medicalAssessmentCourseCode(?string $course): ?string
    {
        $course = strtolower(trim((string) $course));
        if ($course === '') {
            return null;
        }

        foreach ($this->medicalAssessmentCourseCatalog() as $code => $name) {
            if ($course === strtolower($code)
                || $course === strtolower($name)
                || $course === strtolower($code . ' - ' . $name)) {
                return $code;
            }
        }

        return null;
    }

    private function employeeMedicalAssessmentSnapshot(EmployeeHealthProfile $profile): array
    {
        $splitAddress = collect([
            $profile->street,
            $profile->barangay,
            $profile->municipality,
            $profile->province,
        ])->map(fn ($part) => trim((string) $part))
            ->filter()
            ->implode(', ');

        $fields = [
            'Personal Information' => [
                'Full name' => $profile->name ?: $profile->user?->name,
                'Email address' => $profile->user?->email,
                'Date of birth' => $profile->birthday ?: $profile->user?->DOB,
                'Sex' => $profile->sex ?: $profile->user?->gender,
                'Contact number' => $profile->contact_no ?: $profile->user?->contact_no,
            ],
            'Address' => [
                'Address' => $splitAddress !== '' ? $splitAddress : $profile->home_address,
            ],
            'Emergency Contact' => [
                'Emergency contact person' => $profile->emergency_contact_person,
                'Emergency contact number' => $profile->emergency_contact_no,
            ],
            'Employment Information' => [
                'Employee number' => $profile->employee_number ?: $profile->user?->employee_number,
                'Office' => $profile->office ?: $profile->course_college,
            ],
            'Medical & Family History' => [
                'Past medical history' => $profile->past_medical_history,
                'Other past medical history' => $profile->past_medical_history_others,
                'Family history' => $profile->family_history,
                'Other family history' => $profile->family_history_others,
                'Disability' => $profile->has_disability,
                'Disability type' => $profile->disability_type,
            ],
            'Hospitalization & Surgery' => [
                'Previous hospitalization' => $profile->previous_hospitalization,
                'Hospitalization details' => $profile->previous_hospitalization_details,
                'Operation / surgery' => $profile->operation_surgery,
                'Operation / surgery details' => $profile->operation_surgery_details,
            ],
            'Medications, Allergies & Lifestyle' => [
                'Current medications' => $profile->current_medications,
                'Allergies' => $profile->allergies,
                'Cigarette smoking' => $profile->cigarette_smoking,
                'Alcohol drinking' => $profile->alcohol_drinking,
                'Traveled abroad' => $profile->traveled_abroad,
                ...($profile->traveled_abroad ? [
                    'Latest travel date' => $profile->latest_travel_date,
                    'Latest travel destination' => $profile->latest_travel_destination,
                ] : []),
            ],
            'Vital Signs' => [
                'Distress status' => $profile->vital_signs_distress_status,
                'Height' => $profile->height,
                'Weight' => $profile->weight,
                'BMI' => $profile->bmi,
                'Blood pressure' => $profile->bp,
                'Heart rate' => $profile->hr,
                'Respiratory rate' => $profile->rr,
                'Temperature' => $profile->temperature,
            ],
            'Physical Examination Findings' => [
                'Head' => $profile->head_findings,
                'Eyes' => $profile->eyes_findings,
                'Ears' => $profile->ears_findings,
                'Throat' => $profile->throat_findings,
                'Chest & lungs' => $profile->chest_lungs_findings,
                'Chest X-ray' => $profile->chest_xray_result,
                'Breast' => $profile->breast_findings,
                'Heart murmur' => $profile->heart_murmur,
                'Heart rhythm' => $profile->heart_rhythm,
                'Abdomen' => $profile->abdomen_findings,
                'Last menstruation' => $profile->genito_urinary_date_lmp,
                'Extremities' => $profile->extremities_findings,
                'Vertebral column' => $profile->vertebral_column_findings,
                'Skin' => $profile->skin_findings,
                'Scars' => $profile->scars_findings,
            ],
            'Assessment & Follow-up' => [
                'Working impression' => $profile->working_impression,
                'Fit status' => $profile->fit_status,
                'For work-up' => $profile->for_work_up,
                'Referred to' => $profile->referred_to,
                'Other referral' => $profile->referred_to_others,
                'Follow-up date' => $profile->follow_up_on,
                'Certified at' => $profile->certified_at,
                'Verified at' => $profile->verified_at,
            ],
            'Medical Documents' => [
                'Medical certificate' => filled($profile->medical_certificate) ? 'Uploaded' : 'Not uploaded',
                'Chest X-ray document' => filled($profile->chest_xray_document) ? 'Uploaded' : 'Not uploaded',
                'Health declaration' => filled($profile->health_declaration) ? 'Uploaded' : 'Not uploaded',
            ],
        ];

        if ($profile->has_disability) {
            $fields['Medical Documents']['PWD ID proof'] = filled($profile->pwd_id_proof) ? 'Uploaded' : 'Not uploaded';
        }

        return collect($fields)
            ->map(fn (array $items) => collect($items)
                ->map(fn ($value) => $this->medicalAssessmentSnapshotValue($value))
                ->all())
            ->all();
    }

    private function medicalInformationFieldLabels(array $fields): array
    {
        $labels = [
            'birthday' => 'Date of birth',
            'age' => 'Age',
            'sex' => 'Sex',
            'course_college' => 'Program',
            'course_code' => 'Course Code',
            'student_number' => 'Student number',
            'office' => 'Office',
            'civil_status' => 'Civil status',
            'home_address' => 'Home address',
            'street' => 'House No. / Street',
            'barangay' => 'Barangay',
            'municipality' => 'City / Municipality',
            'province' => 'Province',
            'zipcode' => 'ZIP code',
            'guardian_name' => 'Emergency contact person',
            'emergency_contact_person' => 'Emergency contact person',
            'emergency_contact_no' => 'Emergency contact number',
            'landline' => 'Landline',
            'cellphone' => 'Emergency contact number',
            'contact_no' => 'Contact number',
            'user_contact_no' => 'Contact number',
            'user_year' => 'Year',
            'user_section' => 'Section',
            'has_illness' => 'Known illness',
            'medical_history' => 'Medical conditions',
            'other_illness' => 'Other illness',
            'blood_type' => 'Blood type',
            'has_disability' => 'Disability',
            'disability_type' => 'Disability type',
            'no_allergies' => 'Known allergies',
            'known_allergies' => 'Known allergies',
            'food_allergies' => 'Food allergies',
            'medicine_allergies' => 'Medicine allergies',
            'other_med_allergies' => 'Other medicine allergies',
            'is_smoker' => 'Smoking',
            'is_drinker' => 'Alcohol use',
            'covid_vaccinated' => 'COVID-19 vaccination',
            'vaccine_history' => 'Vaccine history',
            'covid_positive' => 'COVID-19 positive',
            'covid_positive_date' => 'COVID-19 positive date',
            'xray_date' => 'Chest X-ray date',
            'xray_findings' => 'Chest X-ray findings',
            'xray_findings_details' => 'Chest X-ray findings details',
            'past_medical_history' => 'Past medical history',
            'past_medical_history_others' => 'Other past medical history',
            'family_history' => 'Family history',
            'family_history_others' => 'Other family history',
            'previous_hospitalization' => 'Previous hospitalization',
            'previous_hospitalization_details' => 'Hospitalization details',
            'operation_surgery' => 'Operation / surgery',
            'operation_surgery_details' => 'Operation / surgery details',
            'current_medications' => 'Current medications',
            'allergies' => 'Allergies',
            'height' => 'Height',
            'weight' => 'Weight',
            'blood_pressure' => 'Blood pressure',
            'bp' => 'Blood pressure',
            'pulse_rate' => 'Pulse rate',
            'hr' => 'Heart rate',
            'respiratory_rate' => 'Respiratory rate',
            'rr' => 'Respiratory rate',
            'temperature' => 'Temperature',
            'assessment_date' => 'Assessment date',
            'med_assessment_remarks' => 'Assessment remarks',
            'medical_condition_remarks' => 'Medical condition remarks',
            'doctor_name' => 'Certificate doctor',
            'medical_certificate_issued_by' => 'Certificate doctor',
            'med_cert_date' => 'Certificate date',
            'medical_certificate_issued_at' => 'Certificate date',
            'med_cert_findings' => 'Certificate findings',
            'med_cert_findings_details' => 'Certificate findings details',
            'chest_xray_result_text' => 'Chest X-ray result',
            'chest_xray_result' => 'Chest X-ray result',
            'chest_xray_date' => 'Chest X-ray date',
            'xray_findings' => 'Chest X-ray findings',
            'xray_findings_details' => 'Chest X-ray findings details',
            'referral_details' => 'Referral details',
            'encode_remarks' => 'Encoded findings',
        ];

        return collect($fields)
            ->map(fn ($field) => $labels[$field] ?? Str::headline((string) $field))
            ->unique()
            ->values()
            ->all();
    }

    private function medicalInformationHistoryValue(string $field, mixed $value): string
    {
        if (in_array($field, [
            'birthday', 'covid_positive_date', 'assessment_date', 'med_cert_date',
            'medical_certificate_issued_at', 'chest_xray_date', 'genito_urinary_date_lmp', 'follow_up_on',
        ], true) && filled($value)) {
            try {
                return Carbon::parse($value)->format('M j, Y');
            } catch (\Throwable) {
                // Fall through to the standard history formatter for unexpected date values.
            }
        }

        $displayValue = $this->medicalAssessmentSnapshotValue($value);
        $unit = match ($field) {
            'height' => 'ft',
            'weight' => 'lbs',
            'temperature' => '°C',
            default => null,
        };
        if ($unit && $displayValue !== 'Not recorded' && !str_ends_with(strtolower($displayValue), strtolower($unit))) {
            return $displayValue . ' ' . $unit;
        }

        return $displayValue;
    }

    private function medicalInformationChangeHistory(string $profileClass, int $profileId)
    {
        $historyEntries = ActivityLog::query()
            ->with('user')
            ->where('subject_type', $profileClass)
            ->where('subject_id', (string) $profileId)
            ->whereIn('event_type', [
                'student_medical_information_updated',
                'applicant_medical_information_updated',
                'faculty_medical_information_updated',
                'admin_medical_information_updated',
            ])
            ->latest('created_at')
            ->latest('id')
            ->get()
            ->map(function (ActivityLog $log): array {
                $metadata = is_array($log->metadata) ? $log->metadata : [];
                $fieldKeys = is_array($metadata['updated_fields'] ?? null) ? $metadata['updated_fields'] : [];
                $labels = $metadata['updated_field_labels'] ?? $this->medicalInformationFieldLabels($fieldKeys);
                $values = [];
                if (is_string($metadata['updated_values_encrypted'] ?? null)) {
                    try {
                        $decoded = json_decode(Crypt::decryptString($metadata['updated_values_encrypted']), true);
                        $values = is_array($decoded) ? $decoded : [];
                    } catch (\Throwable) {
                        $values = [];
                    }
                }
                $previousValues = [];
                if (is_string($metadata['previous_values_encrypted'] ?? null)) {
                    try {
                        $decoded = json_decode(Crypt::decryptString($metadata['previous_values_encrypted']), true);
                        $previousValues = is_array($decoded) ? $decoded : [];
                    } catch (\Throwable) {
                        $previousValues = [];
                    }
                }
                $account = $log->user_name ?: $log->user?->name ?: $log->user?->email ?: 'Clinic staff';
                $role = trim((string) $log->user_role);
                if ($role !== '') {
                    $account .= ' (' . Str::headline($role) . ')';
                }
                $labels = is_array($labels) ? array_values($labels) : [];
                $fields = collect($fieldKeys)->values()->map(function ($field, int $index) use ($labels, $values, $previousValues, $log, $account): array {
                    $field = (string) $field;

                    return [
                        'key' => $field,
                        'label' => (string) ($labels[$index] ?? Str::headline($field)),
                        'value' => $values[$field] ?? null,
                        'has_value' => array_key_exists($field, $values),
                        'previous_value' => $previousValues[$field] ?? null,
                        'has_previous_value' => array_key_exists($field, $previousValues),
                        'created_at' => $log->created_at,
                        'account' => $account,
                    ];
                })
                    ->filter(fn (array $field): bool => $field['has_value'])
                    ->map(fn (array $field): array => [
                        'label' => $field['label'],
                        'value' => $this->medicalInformationHistoryValue($field['key'], $field['value']),
                        'previous_value' => $field['has_previous_value']
                            ? $this->medicalInformationHistoryValue($field['key'], $field['previous_value'])
                            : 'Value not captured for this earlier update',
                        'has_previous_value' => $field['has_previous_value'],
                        'created_at' => $field['created_at'],
                        'account' => $field['account'],
                    ])
                    ->values()
                    ->all();

                return [
                    'type' => 'information',
                    'title' => 'Health information updated',
                    'created_at' => $log->created_at,
                    'account' => $account,
                    'fields' => $fields,
                ];
            })
            ->filter(fn (array $entry): bool => $entry['fields'] !== [])
            ->values();

        return $historyEntries
            ->groupBy(fn (array $entry) => $entry['created_at']?->format('Y-m-d') ?? 'unknown')
            ->map(function ($dayEntries): array {
                $latestEntry = $dayEntries->sortByDesc(
                    fn (array $entry) => $entry['created_at']?->getTimestamp() ?? 0
                )->first();

                return [
                    'type' => 'information',
                    'title' => 'Health information updated',
                    'date_label' => $latestEntry['created_at']?->format('M d, Y') ?? 'Date unavailable',
                    'created_at' => $latestEntry['created_at'],
                    'fields' => $dayEntries->flatMap(fn (array $entry) => $entry['fields'])->values()->all(),
                    'events' => $dayEntries->map(fn (array $entry) => [
                        'created_at' => $entry['created_at'],
                        'account' => $entry['account'],
                    ])->values()->all(),
                ];
            })
            ->sortByDesc(fn (array $entry) => $entry['created_at']?->getTimestamp() ?? 0)
            ->values();
    }

    private function isStudentHealthProfile(HealthProfile $profile): bool
    {
        $user = $profile->user;
        if (!$user || $this->resolveAdminHealthProfileAudience($profile) !== 'student') {
            return false;
        }

        $studentRoles = ['student', 'ojt', 'student_ojt', 'student / ojt'];
        $userType = strtolower(trim((string) $user->user_type));
        $idpRole = str_replace(['-', ' '], '_', strtolower(trim((string) $user->idp_role)));

        return ($user->hasOfficialStudentHealthIdentity())
            && (in_array($userType, $studentRoles, true) || in_array($idpRole, $studentRoles, true));
    }

    public function viewHealth(Request $request)
    {
        $request->attributes->set(\App\Services\HealthRecordSchemaCache::REQUEST_ATTRIBUTE, new \App\Services\HealthRecordSchemaCache());
        $statsCache = app(\App\Services\HealthRecordStatsCache::class);
        $statsCacheKey = $statsCache->key($request);
        $formCategoryFilter = trim((string) $request->query('form_category', ''));
        $categoryFilterService = app(\App\Services\HealthRecordCategoryFilter::class);
        $formCategoryOptions = $categoryFilterService->options();
        $search = trim((string) $request->query('q', ''));
        $courseFilterService = app(\App\Services\HealthRecordCourseFilter::class);
        $courseFilter = trim((string) $request->query('course', ''));
        $dateFilter = trim((string) $request->query('date', ''));
        $yearFilter = trim((string) $request->query('year', ''));
        $userTypeFilter = strtolower(trim((string) $request->query('user_type', '')));
        $officeCourseFilter = $courseFilterService::isOfficeAudience($userTypeFilter);
        if (!$officeCourseFilter) {
            $courseFilter = $courseFilterService->canonicalValue($courseFilter);
        }
        $studentTypeFilter = strtolower(trim((string) $request->query('student_type', '')));
        $studentTypeOptions = HealthFormCategory::STUDENT_TYPE_LABELS;
        if ($userTypeFilter !== 'student' || !array_key_exists($studentTypeFilter, $studentTypeOptions)) {
            $studentTypeFilter = '';
        }
        $sortFilter = strtolower(trim((string) $request->query('sort', 'approved_date')));
        $sortFilter = in_array($sortFilter, ['approved_date', 'alphabetical', 'course'], true)
            ? $sortFilter
            : 'approved_date';
        $perPageInput = trim((string) $request->query('per_page', '20'));
        $allowedPerPage = ['20', '40', '80', '100', 'all'];
        $issuedPerPage = in_array($perPageInput, $allowedPerPage, true) ? $perPageInput : '20';

        $query = HealthProfile::with([
            'user.adminHubProfile',
            'user.adminProfile',
            'user.employeeHealthProfile:id,user_id,employee_number',
            'user.dependentProfile',
            'user.healthProfile:id,user_id,student_number',
            'latestApprovedHealthFormSubmission' => fn ($query) => $query->select('health_form_submissions.id', 'health_form_submissions.health_profile_id', 'health_form_submissions.approved_at'),
        ])->notPulledOut();

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $like = '%' . $search . '%';

                $builder->where('reference_number', 'like', $like)
                    ->orWhere('student_number', 'like', $like)
                    ->orWhere('student_id', 'like', $like)
                    ->orWhere('course_college', 'like', $like)
                    ->orWhere('course_code', 'like', $like)
                    ->orWhere('clearance_status', 'like', $like)
                    ->orWhereHas('user', function ($userQuery) use ($like) {
                        $userQuery->where('name', 'like', $like)
                            ->orWhere('first_name', 'like', $like)
                            ->orWhere('middle_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('student_number', 'like', $like)
                            ->orWhere('student_id', 'like', $like)
                            ->orWhere('course', 'like', $like);
                    });
            });
        }

        if ($courseFilter !== '') {
            $courseFilterService->apply($query, $courseFilter, false, $officeCourseFilter);
        }

        $this->applyHealthProfileUserTypeFilter($query, $userTypeFilter);

        if ($studentTypeFilter !== '') {
            $query->whereHas('user', function ($userQuery) use ($studentTypeFilter) {
                $userQuery->whereRaw('LOWER(student_type) = ?', [$studentTypeFilter]);
            });
        }

        if ($dateFilter !== '') {
            try {
                $approvedDate = Carbon::createFromFormat('Y-m-d', $dateFilter);
                if ($approvedDate->format('Y-m-d') === $dateFilter) {
                    $query->whereDate('verified_at', $dateFilter);
                }
            } catch (\Throwable $e) {
                $dateFilter = '';
            }
        }

        if ($yearFilter !== '') {
            $yearAliases = [
                '1st Year' => ['1st year', '1st', '1', 'first year'],
                '2nd Year' => ['2nd year', '2nd', '2', 'second year'],
                '3rd Year' => ['3rd year', '3rd', '3', 'third year'],
                '4th Year' => ['4th year', '4th', '4', 'fourth year'],
            ];

            $acceptedYearValues = $yearAliases[$yearFilter] ?? [Str::lower($yearFilter)];

            $query->whereHas('user', function ($userQuery) use ($acceptedYearValues) {
                $userQuery->where(function ($builder) use ($acceptedYearValues) {
                    foreach ($acceptedYearValues as $index => $acceptedYearValue) {
                        $method = $index === 0 ? 'whereRaw' : 'orWhereRaw';
                        $builder->{$method}('LOWER(year) = ?', [$acceptedYearValue]);
                    }
                });
            });
        }

        $employeeQuery = EmployeeHealthProfile::with([
            'user.adminHubProfile',
            'user.adminProfile',
            'user.employeeHealthProfile:id,user_id,employee_number',
            'user.dependentProfile',
            'user.healthProfile:id,user_id,student_number',
        ]);

        if ($search !== '') {
            $employeeQuery->where(function ($builder) use ($search) {
                $like = '%' . $search . '%';

                $builder->where('employee_number', 'like', $like)
                    ->orWhere('name', 'like', $like)
                    ->orWhere('office', 'like', $like)
                    ->orWhere('course_college', 'like', $like)
                    ->orWhere('clearance_status', 'like', $like)
                    ->orWhereHas('user', function ($userQuery) use ($like) {
                        $userQuery->where('name', 'like', $like)
                            ->orWhere('first_name', 'like', $like)
                            ->orWhere('middle_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('employee_number', 'like', $like);
                    });
            });
        }

        if ($courseFilter !== '') {
            $courseFilterService->apply($employeeQuery, $courseFilter, true, $officeCourseFilter);
        }

        $this->applyStaffHealthProfileUserTypeFilter($employeeQuery, $userTypeFilter);

        if ($dateFilter !== '') {
            try {
                $approvedDate = Carbon::createFromFormat('Y-m-d', $dateFilter);
                if ($approvedDate->format('Y-m-d') === $dateFilter) {
                    $employeeQuery->where(function ($builder) use ($dateFilter) {
                        $builder->whereDate('verified_at', $dateFilter)
                            ->orWhereHas('healthFormSubmissions', function ($submissionQuery) use ($dateFilter) {
                                $submissionQuery->where('status', HealthFormSubmission::STATUS_APPROVED)
                                    ->whereDate('approved_at', $dateFilter);
                            });
                    });
                }
            } catch (\Throwable $e) {
                $dateFilter = '';
            }
        }

        if ($yearFilter !== '') {
            $employeeQuery->where(function ($builder) use ($yearFilter) {
                $builder->where('school_year', $yearFilter)
                    ->orWhereHas('user', function ($userQuery) use ($yearFilter) {
                        $userQuery->where('year', $yearFilter);
                    });
            });
        }

        $decorateHealthRecord = function ($record, string $source) {
            $record->setAttribute('record_source', $source);
            $record->setAttribute('record_key', $source . ':' . $record->id);

            if ($source === 'employee') {
                $record->setAttribute('reference_number', $record->employee_number);
                $record->setAttribute('student_number', $record->employee_number);
                $record->setAttribute('student_id', $record->employee_number);
                $record->setAttribute('medical_history', $record->past_medical_history ?: []);
                $record->setAttribute('medicine_allergies', filled($record->allergies) ? [$record->allergies] : []);
                $record->setAttribute('medical_condition_remarks', $record->pending_reason);
                $record->setAttribute('physical_assessment_status', $record->fit_status ?: 'Not Yet Conducted');
                $record->setAttribute('chest_xray_result', $record->chest_xray_document);
                $record->setAttribute('health_declaration', $record->health_declaration);
                $record->setAttribute('course_code', '');
            }

            return $record;
        };

        $issuedQuery = $this->issuedHealthProfilesQuery($query)
            ->reorder()
            ->orderByDesc('verified_at')
            ->orderByDesc('updated_at')
            ->orderByDesc('id');
        $issuedEmployeeQuery = (clone $employeeQuery)
            ->whereIn('clearance_status', ['Issued', 'Fully Cleared'])
            ->reorder()
            ->orderByDesc('verified_at')
            ->orderByDesc('updated_at')
            ->orderByDesc('id');

        // Hydrate each filtered record graph once; independent copies keep history and queues isolated.
        $healthRecordRows = $this->healthRecordListingRows($query, true);
        $employeeRecordRows = $this->healthRecordListingRows($employeeQuery, true);
        if ($userTypeFilter === 'admin') {
            // Keep the Admin tab aligned with the same identity resolver used for
            // the row badge. An Admin Hub email match alone must not pull a true
            // Student health record into this category.
            $this->attachAdminHubProfilesByEmail($healthRecordRows->concat($employeeRecordRows));
            $isAdminIdentity = static fn ($record): bool =>
                \App\Support\HealthRecordIdentityResolver::userType($record) === 'Admin';
            $healthRecordRows = $healthRecordRows->filter($isAdminIdentity);
            $employeeRecordRows = $employeeRecordRows->filter($isAdminIdentity);
        }
        $this->preloadHistoricalHealthRecordSnapshots($healthRecordRows, $employeeRecordRows);
        $issuedRecords = $issuedQuery->whereIn('id', $healthRecordRows->keys())->withoutEagerLoads()->pluck('id')
            ->map(fn ($id) => $this->copyHealthRecordForListing($healthRecordRows->get($id)))
            ->map(function ($record) use ($decorateHealthRecord) {
                return $decorateHealthRecord(
                    $this->applyHistoricalApprovedHealthFormSnapshot($record),
                    'health'
                );
            });
        $issuedEmployeeRecords = $issuedEmployeeQuery->whereIn('id', $employeeRecordRows->keys())->withoutEagerLoads()->pluck('id')
            ->map(fn ($id) => $this->copyHealthRecordForListing($employeeRecordRows->get($id)))
            ->map(fn ($record) => $decorateHealthRecord($record, 'employee'));
        $issuedEmployeeIds = $issuedEmployeeRecords->pluck('id')->all();
        $historicalEmployeeRecords = $employeeRecordRows->whereNotIn('id', $issuedEmployeeIds)
            ->map(fn ($record) => $this->copyHealthRecordForListing($record))
            ->map(function (EmployeeHealthProfile $record) use ($decorateHealthRecord) {
                $submission = app(EmployeeHealthFormHistoryService::class)->latestApproved($record);
                if (!$submission || $submission->snapshotProfile() === []) {
                    return null;
                }

                return $decorateHealthRecord(
                    $this->employeeProfileFromSubmission($record, $submission),
                    'employee'
                );
            })
            ->filter()
            ->values();
        $issuedEmployeeRecords = $issuedEmployeeRecords->merge($historicalEmployeeRecords);
        $bulkHealthFormRequestRecords = collect();
        $bulkHealthFormRequestCategories = collect();
        if (in_array($userTypeFilter, ['faculty', 'admin'], true)) {
            $bulkEmployeeQuery = EmployeeHealthProfile::with('user')
                ->whereIn('clearance_status', ['Approved', 'Issued', 'Fully Cleared', 'Cleared'])
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->orderBy('id');

            $this->applyStaffHealthProfileUserTypeFilter($bulkEmployeeQuery, $userTypeFilter);
            $bulkHealthFormRequestRecords = $this->healthRecordBulkIdentityRows($bulkEmployeeQuery);
            $bulkHealthFormRequestCategories = HealthFormCategory::query()
                ->where('is_active', true)
                ->availableFor($userTypeFilter)
                ->orderBy('name')
                ->pluck('name')
                ->values();
        } elseif ($userTypeFilter === 'student') {
            $bulkStudentQuery = HealthProfile::with('user')
                ->notPulledOut()
                ->orderBy('student_number')
                ->orderBy('id');

            $this->applyHealthProfileUserTypeFilter($bulkStudentQuery, 'student');
            if ($studentTypeFilter !== '') {
                $bulkStudentQuery->whereHas('user', function ($userQuery) use ($studentTypeFilter) {
                    $userQuery->whereRaw('LOWER(student_type) = ?', [$studentTypeFilter]);
                });
            }
            $bulkHealthFormRequestRecords = $this->healthRecordBulkIdentityRows($this->issuedHealthProfilesQuery($bulkStudentQuery));
            $bulkHealthFormRequestCategories = HealthFormCategory::query()
                ->where('is_active', true)
                ->availableFor('student')
                ->orderBy('name')
                ->pluck('name')
                ->values();
        }
        $healthRecordName = static function ($record): string {
            $user = optional($record->user);
            $lastName = trim((string) $user->last_name);
            $firstName = trim((string) $user->first_name);
            $middleName = trim((string) $user->middle_name);
            $fallbackName = trim((string) ($user->name ?: $record->name ?: ''));

            return $lastName !== ''
                ? trim(implode(' ', array_filter([$lastName, $firstName, $middleName])))
                : $fallbackName;
        };
        $healthRecordCourse = static function ($record): string {
            return trim((string) (
                $record->course_college
                ?: $record->office
                ?: optional($record->user)->course
                ?: ''
            ));
        };
        $healthRecordApprovedTimestamp = static function ($record): int {
            return optional($record->verified_at)->timestamp
                ?: optional($record->updated_at)->timestamp
                ?: 0;
        };
        $issuedCombinedRecords = $issuedRecords->merge($issuedEmployeeRecords);
        $issuedCombinedRecords = $categoryFilterService->filter($issuedCombinedRecords, $formCategoryFilter, true);
        $this->attachAdminHubProfilesByEmail($issuedCombinedRecords);
        $issuedCombinedRecords = match ($sortFilter) {
            'alphabetical' => $issuedCombinedRecords->sort(function ($left, $right) use ($healthRecordName, $healthRecordApprovedTimestamp) {
                $comparison = strnatcasecmp($healthRecordName($left), $healthRecordName($right));

                return $comparison !== 0
                    ? $comparison
                    : $healthRecordApprovedTimestamp($right) <=> $healthRecordApprovedTimestamp($left);
            }),
            'course' => $issuedCombinedRecords->sort(function ($left, $right) use ($healthRecordCourse, $healthRecordName) {
                $comparison = strnatcasecmp($healthRecordCourse($left), $healthRecordCourse($right));

                return $comparison !== 0
                    ? $comparison
                    : strnatcasecmp($healthRecordName($left), $healthRecordName($right));
            }),
            default => $issuedCombinedRecords->sort(function ($left, $right) use ($healthRecordApprovedTimestamp, $healthRecordName) {
                $comparison = $healthRecordApprovedTimestamp($right) <=> $healthRecordApprovedTimestamp($left);

                return $comparison !== 0
                    ? $comparison
                    : strnatcasecmp($healthRecordName($left), $healthRecordName($right));
            }),
        };
        $issuedCombinedRecords = $issuedCombinedRecords->values();
        $issuedUserCount = $this->uniqueHealthRecordUserCount($issuedCombinedRecords);
        $issuedWithConditions = $issuedCombinedRecords
            ->filter(fn ($record) => $record->hasMedicalCondition())
            ->count();
        $issuedLatestApprovedAt = $issuedCombinedRecords
            ->filter(fn ($record) => filled($record->verified_at))
            ->max('verified_at');
        $issuedPage = max(1, (int) $request->query('issued_page', 1));
        $issuedPageSize = $issuedPerPage === 'all' ? max(1, $issuedCombinedRecords->count()) : (int) $issuedPerPage;
        $healthProfileSummaryRecords = new LengthAwarePaginator(
            $issuedCombinedRecords->forPage($issuedPage, $issuedPageSize)->values(),
            $issuedCombinedRecords->count(),
            $issuedPageSize,
            $issuedPage,
            [
                'path' => $request->url(),
                'pageName' => 'issued_page',
                'query' => $request->query(),
            ]
        );
        $pageRecords = $healthProfileSummaryRecords->getCollection();
        $pageHealthRows = (clone $query)->whereIn('id', $pageRecords->where('record_source', 'health')->pluck('id'))->get()->keyBy('id');
        $pageEmployeeRows = (clone $employeeQuery)->whereIn('id', $pageRecords->where('record_source', 'employee')->pluck('id'))->get()->keyBy('id');
        $this->preloadHistoricalHealthRecordSnapshots($pageHealthRows, $pageEmployeeRows);
        $healthProfileSummaryRecords->setCollection($pageRecords->map(function ($record) use ($pageHealthRows, $pageEmployeeRows, $decorateHealthRecord) {
            if ($record->record_source === 'health') {
                return $decorateHealthRecord($this->applyHistoricalApprovedHealthFormSnapshot($pageHealthRows->get($record->id)), 'health');
            }
            $full = $pageEmployeeRows->get($record->id);
            if (!in_array($full->clearance_status, ['Issued', 'Fully Cleared'], true)) {
                $submission = app(EmployeeHealthFormHistoryService::class)->latestApproved($full);
                if ($submission && $submission->snapshotProfile() !== []) $full = $this->employeeProfileFromSubmission($full, $submission);
            }
            return $decorateHealthRecord($full, 'employee');
        }));
        $this->attachAdminHubProfilesByEmail($healthProfileSummaryRecords->getCollection());

        $records = $healthRecordRows->toBase()->map(fn ($record) => $this->copyHealthRecordForListing($record))
            ->map(fn ($record) => $decorateHealthRecord($record, 'health'))
            ->merge(
                $employeeRecordRows->map(fn ($record) => $decorateHealthRecord($this->copyHealthRecordForListing($record), 'employee'))
            )
            ->sortByDesc(fn ($record) => optional($record->updated_at)->timestamp ?: 0)
            ->values();
        $this->attachAdminHubProfilesByEmail($records);

        $this->applySubmittedRenewalQueueState($records);

        app(\App\Services\HealthRecordApprovalQueue::class)->markEligibility($records);

        $records = $categoryFilterService->filter($records, $formCategoryFilter);

        // Only active submissions describe the purpose of the form currently in either queue.
        $pendingHealthFormCategories = HealthFormSubmission::query()
            ->whereIn('health_profile_id', $records->filter(fn ($record) => ($record->record_source ?? 'health') === 'health')->pluck('id'))
            ->whereIn('status', [HealthFormSubmission::STATUS_SUBMITTED, HealthFormSubmission::STATUS_NEEDS_CORRECTION, 'under_review'])
            ->latest('submitted_at')->latest('id')->get(['health_profile_id', 'category'])
            ->unique('health_profile_id')->pluck('category', 'health_profile_id');

        $courseFilterChoices = $this->healthRecordCourseChoices($courseFilterService);
        $courseOptions = collect($courseFilterChoices[$userTypeFilter]['options'] ?? $courseFilterChoices['']['options'])->pluck('value');

        $yearOptions = collect(['1', '2', '3', '4']);
        $categoryFilterService->preloadReviewCategories($records->merge($healthProfileSummaryRecords->getCollection()));
        $userTypeOptions = collect([
            'applicant' => 'Applicants',
            'student' => 'Students',
            'faculty' => 'Faculty',
            'admin' => 'Admin',
            'dependent' => 'Dependents',
        ]);

        $statsCache->put($statsCacheKey, $this->healthRecordSummaryStats(
            $records, $issuedUserCount, $issuedWithConditions
        ));

        return view('admin.health_records', compact(
            'courseFilterChoices',
            'formCategoryFilter',
            'formCategoryOptions',
            'records',
            'healthProfileSummaryRecords',
            'search',
            'courseFilter',
            'dateFilter',
            'yearFilter',
            'userTypeFilter',
            'studentTypeFilter',
            'studentTypeOptions',
            'sortFilter',
            'courseOptions',
            'yearOptions',
            'userTypeOptions',
            'issuedPerPage',
            'issuedUserCount',
            'issuedWithConditions',
            'issuedLatestApprovedAt',
            'bulkHealthFormRequestRecords',
            'bulkHealthFormRequestCategories',
            'pendingHealthFormCategories'
        ));
    }

    private function copyHealthRecordForListing($record)
    {
        $copy = clone $record;
        if ($record->relationLoaded('user') && $record->user) {
            $copy->setRelation('user', clone $record->user);
        }
        return $copy;
    }

    private function preloadHistoricalHealthRecordSnapshots($healthRecords, $employeeRecords): void
    {
        // Already-issued rows display current data. Only previous-cycle rows need
        // full encrypted snapshots; queues need only the approval metadata.
        $historical = $healthRecords->reject(fn ($record) => in_array($record->clearance_status, ['Issued', 'Fully Cleared'], true));
        $ids = $historical->map(fn ($record) => $record->latestApprovedHealthFormSubmission?->id)->filter();
        $submissions = $ids->isEmpty() ? collect() : HealthFormSubmission::whereIn('id', $ids)->get()->keyBy('id');
        foreach ($historical as $record) {
            $id = $record->latestApprovedHealthFormSubmission?->id;
            $record->setRelation('latestApprovedHealthFormSubmission', $submissions->get($id));
        }
        app(EmployeeHealthFormHistoryService::class)->preloadLatestApproved(
            $employeeRecords->reject(fn ($record) => in_array($record->clearance_status, ['Issued', 'Fully Cleared'], true))
        );
    }

    private function healthRecordBulkIdentityRows($query)
    {
        $model = $query->getModel();
        $columns = app('request')->attributes->get(\App\Services\HealthRecordSchemaCache::REQUEST_ATTRIBUTE)
            ->columns($model->getConnectionName(), $model->getTable());
        return $query->get(array_values(array_intersect([
            'id', 'user_id', 'name', 'first_name', 'middle_name', 'last_name', 'employee_number', 'student_number',
        ], $columns)));
    }

    private function healthRecordListingRows($query, bool $hydratePending = false)
    {
        $model = $query->getModel();
        $columns = app('request')->attributes->get(\App\Services\HealthRecordSchemaCache::REQUEST_ATTRIBUTE)
            ->columns($model->getConnectionName(), $model->getTable());
        // Keep identity, filtering, historical ordering and condition-count semantics.
        // Assessment fields, draft JSON and document metadata are not needed for every
        // approved row. Full detail is hydrated only for the displayed page/queues.
        $fields = [
            'id', 'user_id', 'name', 'reference_number', 'student_number', 'student_id', 'employee_number',
            'health_form_category', 'course_college', 'course_code', 'office', 'school_year',
            'clearance_status', 'pullout_status', 'clearance_revoked_at', 'verified_at', 'updated_at',
            'pending_reason', 'medical_condition_remarks', 'has_disability', 'has_illness', 'medical_history',
            'other_illness', 'food_allergies', 'medicine_allergies', 'other_med_allergies',
            'past_medical_history', 'family_history', 'previous_hospitalization', 'operation_surgery',
            'cigarette_smoking', 'alcohol_drinking', 'traveled_abroad', 'past_medical_history_others',
            'family_history_others', 'current_medications', 'allergies', 'disability_type', 'latest_travel_date', 'latest_travel_destination',
            'student_photo', 'employee_photo', 'health_declaration', 'medical_certificate', 'chest_xray_result',
            'chest_xray_document', 'medical_assessment_upload', 'pwd_id_proof', 'staff_health_form_pdf_path',
        ];
        $mirrors = (array) config('health_data_encryption.fields.' . $model->getTable(), []);
        $fields = array_merge($fields, array_values(array_intersect_key($mirrors, array_flip($fields))));
        $rows = (clone $query)->get(array_values(array_intersect($fields, $columns)))->keyBy('id');
        if (!$hydratePending) return $rows;
        $detailIds = $rows->reject(fn ($record) => in_array($record->clearance_status, ['Issued', 'Fully Cleared'], true))->pluck('id');
        if ($model instanceof HealthProfile) {
            $renewalIds = HealthProfileCorrectionRequest::query()->whereIn('health_profile_id', $rows->keys())
                ->where('type', HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM)
                ->whereIn('status', [HealthProfileCorrectionRequest::STATUS_SUBMITTED, HealthProfileCorrectionRequest::STATUS_UNDER_REVIEW])
                ->whereHas('healthFormSubmission', fn ($query) => $query->where('status', HealthFormSubmission::STATUS_SUBMITTED))
                ->pluck('health_profile_id');
            $detailIds = $detailIds->merge($renewalIds)->unique();
        }
        if ($detailIds->isNotEmpty()) {
            foreach ((clone $query)->whereIn('id', $detailIds)->get() as $record) $rows->put($record->id, $record);
        }
        return $rows;
    }

    private function applySubmittedRenewalQueueState($records): void
    {
        $profileIds = $records->filter(fn ($record) => ($record->record_source ?? 'health') === 'health')->pluck('id');
        $pendingRequests = HealthProfileCorrectionRequest::query()
            ->whereIn('health_profile_id', $profileIds)
            ->where('type', HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM)
            ->whereIn('status', [HealthProfileCorrectionRequest::STATUS_SUBMITTED, HealthProfileCorrectionRequest::STATUS_UNDER_REVIEW])
            ->whereHas('healthFormSubmission', fn ($query) => $query->where('status', HealthFormSubmission::STATUS_SUBMITTED))
            ->with('healthFormSubmission')->latest('submitted_at')->latest('id')->get()->unique('health_profile_id')->keyBy('health_profile_id');

        foreach ($records as $record) {
            if (($record->record_source ?? 'health') !== 'health' || !$pendingRequests->has($record->id)) continue;
            $pendingSubmission = $pendingRequests->get($record->id)->healthFormSubmission;
            // Present the new cycle in the approval queue without changing its historical issued profile.
            $record->setRelation('latestApprovedHealthFormSubmission', null);
            $record->setRelation('pendingHealthFormSubmission', $pendingSubmission);
            $record->forceFill([
                'clearance_status' => 'For Verification',
                'pending_reason' => null,
                'medical_condition_remarks' => null,
                'verified_at' => null,
                'health_form_category' => $pendingSubmission->category ?: $record->health_form_category,
                'health_declaration' => data_get($pendingSubmission->profile_snapshot, 'profile.health_declaration') ?: $record->health_declaration,
            ]);
        }
    }

    public function healthRecordStats(Request $request)
    {
        $request->attributes->set(\App\Services\HealthRecordSchemaCache::REQUEST_ATTRIBUTE, new \App\Services\HealthRecordSchemaCache());
        $statsCache = app(\App\Services\HealthRecordStatsCache::class);
        $statsCacheKey = $statsCache->key($request);
        if (($cachedStats = $statsCache->get($statsCacheKey)) !== null) {
            return response()->json(['stats' => $cachedStats])->header('Cache-Control', 'private, no-store');
        }
        $formCategoryFilter = trim((string) $request->query('form_category', ''));
        $categoryFilterService = app(\App\Services\HealthRecordCategoryFilter::class);
        $search = trim((string) $request->query('q', ''));
        $courseFilterService = app(\App\Services\HealthRecordCourseFilter::class);
        $courseFilter = trim((string) $request->query('course', ''));
        $dateFilter = trim((string) $request->query('date', ''));
        $yearFilter = trim((string) $request->query('year', ''));
        $userTypeFilter = strtolower(trim((string) $request->query('user_type', '')));
        $officeCourseFilter = $courseFilterService::isOfficeAudience($userTypeFilter);
        if (!$officeCourseFilter) {
            $courseFilter = $courseFilterService->canonicalValue($courseFilter);
        }
        $studentTypeFilter = strtolower(trim((string) $request->query('student_type', '')));
        $studentTypeOptions = HealthFormCategory::STUDENT_TYPE_LABELS;
        if ($userTypeFilter !== 'student' || !array_key_exists($studentTypeFilter, $studentTypeOptions)) {
            $studentTypeFilter = '';
        }

        $query = HealthProfile::with([
            'user.dependentProfile',
            'user.healthProfile:id,user_id,student_number',
            'latestApprovedHealthFormSubmission' => fn ($query) => $query->select('health_form_submissions.id', 'health_form_submissions.health_profile_id', 'health_form_submissions.approved_at'),
        ])->notPulledOut();

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $like = '%' . $search . '%';

                $builder->where('reference_number', 'like', $like)
                    ->orWhere('student_number', 'like', $like)
                    ->orWhere('student_id', 'like', $like)
                    ->orWhere('course_college', 'like', $like)
                    ->orWhere('course_code', 'like', $like)
                    ->orWhere('clearance_status', 'like', $like)
                    ->orWhereHas('user', function ($userQuery) use ($like) {
                        $userQuery->where('name', 'like', $like)
                            ->orWhere('first_name', 'like', $like)
                            ->orWhere('middle_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('student_number', 'like', $like)
                            ->orWhere('student_id', 'like', $like)
                            ->orWhere('course', 'like', $like);
                    });
            });
        }

        if ($courseFilter !== '') {
            $courseFilterService->apply($query, $courseFilter, false, $officeCourseFilter);
        }

        $this->applyHealthProfileUserTypeFilter($query, $userTypeFilter);

        if ($studentTypeFilter !== '') {
            $query->whereHas('user', function ($userQuery) use ($studentTypeFilter) {
                $userQuery->whereRaw('LOWER(student_type) = ?', [$studentTypeFilter]);
            });
        }

        if ($dateFilter !== '') {
            try {
                $approvedDate = Carbon::createFromFormat('Y-m-d', $dateFilter);
                if ($approvedDate->format('Y-m-d') === $dateFilter) {
                    $query->whereDate('verified_at', $dateFilter);
                }
            } catch (\Throwable $e) {
                $dateFilter = '';
            }
        }

        if ($yearFilter !== '') {
            $yearAliases = [
                '1st Year' => ['1st year', '1st', '1', 'first year'],
                '2nd Year' => ['2nd year', '2nd', '2', 'second year'],
                '3rd Year' => ['3rd year', '3rd', '3', 'third year'],
                '4th Year' => ['4th year', '4th', '4', 'fourth year'],
            ];

            $acceptedYearValues = $yearAliases[$yearFilter] ?? [Str::lower($yearFilter)];

            $query->whereHas('user', function ($userQuery) use ($acceptedYearValues) {
                $userQuery->where(function ($builder) use ($acceptedYearValues) {
                    foreach ($acceptedYearValues as $index => $acceptedYearValue) {
                        $method = $index === 0 ? 'whereRaw' : 'orWhereRaw';
                        $builder->{$method}('LOWER(year) = ?', [$acceptedYearValue]);
                    }
                });
            });
        }

        $employeeQuery = EmployeeHealthProfile::with(['user.dependentProfile', 'user.healthProfile:id,user_id,student_number']);

        if ($search !== '') {
            $employeeQuery->where(function ($builder) use ($search) {
                $like = '%' . $search . '%';

                $builder->where('employee_number', 'like', $like)
                    ->orWhere('name', 'like', $like)
                    ->orWhere('office', 'like', $like)
                    ->orWhere('course_college', 'like', $like)
                    ->orWhere('clearance_status', 'like', $like)
                    ->orWhereHas('user', function ($userQuery) use ($like) {
                        $userQuery->where('name', 'like', $like)
                            ->orWhere('first_name', 'like', $like)
                            ->orWhere('middle_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('employee_number', 'like', $like);
                    });
            });
        }

        if ($courseFilter !== '') {
            $courseFilterService->apply($employeeQuery, $courseFilter, true, $officeCourseFilter);
        }

        $this->applyStaffHealthProfileUserTypeFilter($employeeQuery, $userTypeFilter);

        if ($dateFilter !== '') {
            try {
                $approvedDate = Carbon::createFromFormat('Y-m-d', $dateFilter);
                if ($approvedDate->format('Y-m-d') === $dateFilter) {
                    $employeeQuery->where(function ($builder) use ($dateFilter) {
                        $builder->whereDate('verified_at', $dateFilter)
                            ->orWhereHas('healthFormSubmissions', function ($submissionQuery) use ($dateFilter) {
                                $submissionQuery->where('status', HealthFormSubmission::STATUS_APPROVED)
                                    ->whereDate('approved_at', $dateFilter);
                            });
                    });
                }
            } catch (\Throwable $e) {
                $dateFilter = '';
            }
        }

        if ($yearFilter !== '') {
            $employeeQuery->where(function ($builder) use ($yearFilter) {
                $builder->where('school_year', $yearFilter)
                    ->orWhereHas('user', function ($userQuery) use ($yearFilter) {
                        $userQuery->where('year', $yearFilter);
                    });
            });
        }

        $issuedQuery = $this->issuedHealthProfilesQuery($query);
        $issuedEmployeeQuery = (clone $employeeQuery)
            ->whereIn('clearance_status', ['Issued', 'Fully Cleared']);

        $healthRecordRows = $this->healthRecordListingRows($query);
        $employeeRecordRows = $this->healthRecordListingRows($employeeQuery);
        $this->preloadHistoricalHealthRecordSnapshots($healthRecordRows, $employeeRecordRows);
        $issuedHealthRecords = $issuedQuery->whereIn('id', $healthRecordRows->keys())->withoutEagerLoads()->pluck('id')
            ->map(fn ($id) => $this->copyHealthRecordForListing($healthRecordRows->get($id)))
            ->map(fn ($record) => $this->applyHistoricalApprovedHealthFormSnapshot($record));
        $issuedEmployeeRecords = $issuedEmployeeQuery->whereIn('id', $employeeRecordRows->keys())->withoutEagerLoads()->pluck('id')
            ->map(fn ($id) => $this->copyHealthRecordForListing($employeeRecordRows->get($id)));
        $issuedEmployeeIds = $issuedEmployeeRecords->pluck('id')->all();
        $historicalEmployeeRecords = $employeeRecordRows->whereNotIn('id', $issuedEmployeeIds)
            ->map(fn ($record) => $this->copyHealthRecordForListing($record))
            ->map(function (EmployeeHealthProfile $record) {
                $submission = app(EmployeeHealthFormHistoryService::class)->latestApproved($record);
                if (!$submission || $submission->snapshotProfile() === []) {
                    return null;
                }

                return $this->employeeProfileFromSubmission($record, $submission);
            })
            ->filter()
            ->values();
        $issuedEmployeeRecords = $issuedEmployeeRecords->merge($historicalEmployeeRecords);

        $records = $healthRecordRows->toBase()->map(fn ($record) => $this->copyHealthRecordForListing($record))
            ->map(function ($record) {
                $record->setAttribute('record_source', 'health');
                return $record;
            })
            ->merge($employeeRecordRows->map(fn ($record) => $this->copyHealthRecordForListing($record))->map(function ($record) {
                $record->setAttribute('record_source', 'employee');
                $record->setAttribute('chest_xray_result', $record->chest_xray_document);
                $record->setAttribute('medical_history', $record->past_medical_history ?: []);
                $record->setAttribute('medicine_allergies', filled($record->allergies) ? [$record->allergies] : []);
                return $record;
            }));
        $this->applySubmittedRenewalQueueState($records);
        app(\App\Services\HealthRecordApprovalQueue::class)->markEligibility($records);
        $records = $categoryFilterService->filter($records, $formCategoryFilter);
        $issuedHealthRecords = $categoryFilterService->filter($issuedHealthRecords, $formCategoryFilter, true);
        $issuedEmployeeRecords = $categoryFilterService->filter($issuedEmployeeRecords, $formCategoryFilter, true);
        $stats = $this->healthRecordSummaryStats(
            $records, $this->uniqueHealthRecordUserCount($issuedHealthRecords->concat($issuedEmployeeRecords)),
            $issuedHealthRecords->filter(fn ($record) => $record->hasMedicalCondition())->count()
                + $issuedEmployeeRecords->filter(fn ($record) => $record->hasMedicalCondition())->count()
        );
        $statsCache->put($statsCacheKey, $stats);
        return response()->json(['stats' => $stats])->header('Cache-Control', 'private, no-store');
    }

    private function healthRecordSummaryStats($records, int $approvedCount, int $conditionCount): array
    {
        $stats = [
            'total_approved' => $approvedCount,
            'with_conditions' => $conditionCount,
            'pending_approval' => 0,
            'pending_conditional' => 0,
        ];

        foreach ($records as $summaryRecord) {
            $summaryStatus = trim((string) ($summaryRecord->clearance_status ?? ''));
            if (strcasecmp($summaryStatus, 'Withdrawn') === 0) {
                continue;
            }
            $summaryHasApprovedHealthForm = (string) ($summaryRecord->record_source ?? 'health') === 'health'
                && filled(optional($summaryRecord->latestApprovedHealthFormSubmission)->approved_at)
                && !filled($summaryRecord->clearance_revoked_at ?? null)
                && !in_array($summaryRecord->pullout_status ?? null, [HealthProfile::PULLOUT_PENDING, HealthProfile::PULLOUT_COMPLETED], true);
            $summaryIsApproved = in_array($summaryStatus, ['Issued', 'Fully Cleared'], true)
                || $summaryHasApprovedHealthForm;
            $summaryIsRevokedPending = (string) ($summaryRecord->record_source ?? 'health') === 'health'
                && filled($summaryRecord->clearance_revoked_at ?? null)
                && in_array($summaryStatus, ['Pending', 'For Verification'], true);
            $summaryIsConditional = !$summaryIsApproved && !$summaryIsRevokedPending && (
                in_array($summaryStatus, ['Pending/Conditional', 'Pending Resubmission', 'Rejected'], true)
                || trim((string) ($summaryRecord->pending_reason ?? '')) !== ''
                || trim((string) ($summaryRecord->medical_condition_remarks ?? '')) !== ''
            );

            if (!$summaryIsApproved && !$summaryIsConditional && in_array($summaryStatus, ['Pending', 'For Verification', ''], true)
                && $summaryRecord->pending_approval_eligible === true) {
                $stats['pending_approval']++;
            }

            if ($summaryIsConditional) {
                $stats['pending_conditional']++;
            }
        }

        return $stats;
    }

    private function uniqueHealthRecordUserCount($records): int
    {
        return collect($records)->unique(function ($record): string {
            $userId = trim((string) ($record->user_id ?? ''));
            if ($userId !== '') {
                return 'user:' . $userId;
            }

            return 'record:' . ($record->record_source ?? 'health') . ':' . ($record->id ?? spl_object_id($record));
        })->count();
    }

    public function showHealth($id)
    {

        $profile = HealthProfile::with([
            'user',
            'pulloutRequestedBy',
            'pulloutCompletedBy',
            'pulloutRestoredBy',
            'latestApprovedHealthFormSubmission',
        ])->findOrFail($id);

        $profile = $this->applyHistoricalApprovedHealthFormSnapshot($profile);

        if ($profile->pullout_status === HealthProfile::PULLOUT_COMPLETED) {
            abort_unless(optional(Auth::user())->hasRole(User::ROLE_SUPERADMIN), 404);

            return redirect()->route('reports.pulled-out-records.show', $profile);
        }


        $profileBirthday = trim((string) ($profile->birthday ?: $profile->user?->DOB));
        $calculatedAge = null;
        if ($profileBirthday !== '') {
            try {
                $calculatedAge = Carbon::parse($profileBirthday)->age;
            } catch (\Throwable $exception) { /* Fall back to the saved age if the birthday is invalid. */ }
        }
        $pendingHealthFormRequest = HealthFormSubmission::query()
            ->where('user_id', $profile->user_id)
            ->where('status', HealthFormSubmission::STATUS_REQUESTED)
            ->latest('requested_at')
            ->first();
        $healthFormAudience = $this->resolveAdminHealthProfileAudience($profile);
        $isStudentHealthProfile = $this->isStudentHealthProfile($profile);
        $canHaveMedicalAssessment = in_array($healthFormAudience, ['student', 'applicant'], true)
            && in_array($profile->user?->clinicAccountTypeKey(), ['student', 'applicant'], true);
        $medicalAssessmentHistory = $canHaveMedicalAssessment
            ? StudentMedicalAssessment::with('recordedBy')
                ->where('health_profile_id', $profile->id)
                ->latest('created_at')
                ->latest('id')
                ->get()
            : collect();
        $medicalInformationChangeHistory = $canHaveMedicalAssessment
            ? $this->medicalInformationChangeHistory(HealthProfile::class, (int) $profile->id)
            : collect();
        $medicalAssessmentSnapshot = $canHaveMedicalAssessment
            ? $this->healthProfileMedicalAssessmentSnapshot($profile)
            : [];
        $medicalAssessmentEditableValues = $canHaveMedicalAssessment
            ? $profile->only([
                'has_illness', 'medical_history', 'other_illness', 'blood_type', 'has_disability', 'disability_type',
                'no_allergies', 'food_allergies', 'medicine_allergies', 'other_med_allergies',
                'is_smoker', 'is_drinker', 'covid_vaccinated', 'vaccine_history', 'covid_positive', 'covid_positive_date',
                'student_number', 'sex', 'course_college', 'course_code', 'cellphone', 'guardian_name', 'landline',
                'home_address', 'street', 'barangay', 'municipality', 'province', 'zipcode',
                'height', 'weight', 'blood_pressure', 'pulse_rate', 'respiratory_rate', 'temperature', 'assessment_date',
                'med_assessment_remarks', 'medical_condition_remarks', 'doctor_name', 'medical_certificate_issued_by',
                'med_cert_date', 'medical_certificate_issued_at', 'med_cert_findings', 'med_cert_findings_details',
                'chest_xray_result_text', 'chest_xray_date', 'xray_findings', 'xray_findings_details',
                'referral_details', 'encode_remarks',
            ])
            : [];
        if ($canHaveMedicalAssessment) {
            $medicalAssessmentEditableValues['known_allergies'] = $profile->no_allergies === null
                ? null
                : ($profile->no_allergies ? 'No' : 'Yes');
            $medicalAssessmentEditableValues['student_number'] = $profile->student_number ?: $profile->user?->student_number;
            $medicalAssessmentEditableValues['sex'] = $profile->sex ?: $profile->user?->gender;
            $medicalAssessmentEditableValues['course_college'] = $profile->course_college ?: $profile->user?->course;
            $medicalAssessmentEditableValues['course_code'] = $profile->course_code ?: $this->medicalAssessmentCourseCode($profile->course_college ?: $profile->user?->course);
            $medicalAssessmentEditableValues['cellphone'] = $profile->cellphone;
            $medicalAssessmentEditableValues['user_contact_no'] = $profile->user?->contact_no;
            $medicalAssessmentEditableValues['user_year'] = $profile->user?->year;
            $medicalAssessmentEditableValues['user_section'] = $profile->user?->section;

            $addressParts = collect([
                'street' => trim((string) $profile->street),
                'barangay' => trim((string) $profile->barangay),
                'municipality' => trim((string) $profile->municipality),
                'province' => trim((string) $profile->province),
            ]);
            if ($addressParts->filter()->isEmpty() && filled($profile->home_address)) {
                $legacyParts = array_values(array_filter(array_map('trim', explode(',', (string) $profile->home_address)), fn ($part) => $part !== ''));
                if (count($legacyParts) >= 4) {
                    $addressParts = collect([
                        'street' => $legacyParts[0],
                        'barangay' => $legacyParts[1],
                        'municipality' => $legacyParts[2],
                        'province' => implode(', ', array_slice($legacyParts, 3)),
                    ]);
                } else {
                    $addressParts['street'] = (string) $profile->home_address;
                }
            }
            foreach ($addressParts as $field => $value) {
                $medicalAssessmentEditableValues[$field] = $value;
            }
            $medicalAssessmentEditableValues['doctor_name'] = $profile->doctor_name ?: $profile->medical_certificate_issued_by;
            $medicalAssessmentEditableValues['med_cert_date'] = $profile->med_cert_date ?: $profile->medical_certificate_issued_at;
        }
        $healthFormCategories = HealthFormCategory::query()
            ->where('is_active', true)
            ->availableFor($healthFormAudience)
            ->orderBy('name')
            ->pluck('name')
            ->values();
        $healthFormSubmissions = HealthFormSubmission::query()
            ->where('user_id', $profile->user_id)
            ->orderByRaw('submitted_at IS NULL ASC')
            ->latest('submitted_at')
            ->latest('requested_at')
            ->latest('id')
            ->get();
        $activeNewHealthFormRequest = $this->activeStudentNewHealthFormRequest($profile);
        $activeFileCorrectionRequest = HealthProfileCorrectionRequest::query()
            ->where('user_id', $profile->user_id)
            ->where('health_profile_id', $profile->id)
            ->whereIn('type', [
                HealthProfileCorrectionRequest::TYPE_FILE_CORRECTION,
                HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION,
            ])
            ->whereIn('status', [
                HealthProfileCorrectionRequest::STATUS_PENDING,
                HealthProfileCorrectionRequest::STATUS_SUBMITTED,
                HealthProfileCorrectionRequest::STATUS_UNDER_REVIEW,
            ])
            ->latest('requested_at')
            ->latest('id')
            ->first();

        $versionNumbers = $healthFormSubmissions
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

        $currentHealthFormSubmission = $healthFormSubmissions
            ->first(fn (HealthFormSubmission $submission) => in_array($submission->status, [HealthFormSubmission::STATUS_APPROVED, 'Approved'], true))
            ?: $healthFormSubmissions->first(fn (HealthFormSubmission $submission) => in_array($submission->status, [
                HealthFormSubmission::STATUS_SUBMITTED,
                HealthFormSubmission::STATUS_NEEDS_CORRECTION,
            ], true));

        $healthProfileHistory = $healthFormSubmissions
            ->map(function (HealthFormSubmission $submission) use ($profile, $versionNumbers, $currentHealthFormSubmission) {
                $isCurrent = $currentHealthFormSubmission
                    && (int) $submission->id === (int) $currentHealthFormSubmission->id;
                $profileData = $submission->snapshotProfile();
                $usesCurrentFallback = false;

                if ($profileData === [] && $isCurrent) {
                    $profileData = $profile->attributesToArray();
                    $usesCurrentFallback = true;
                }

                return [
                    'submission' => $submission,
                    'version' => (int) ($versionNumbers->get($submission->id) ?? 1),
                    'is_current' => $isCurrent,
                    'profile' => $profileData,
                    'user' => $submission->snapshotUser(),
                    'has_snapshot' => $profileData !== [],
                    'uses_current_fallback' => $usesCurrentFallback,
                ];
            })
            ->values();

        $healthRecordHistory = app(HealthRecordHistoryService::class)->forStudentProfile($profile);
        $issuedMedicalClearancesBySubmission = \App\Models\IssuedMedicalClearance::documentVersions('student', $profile->id);

        return view('admin.show_health', compact(
            'profile',
            'calculatedAge',
            'pendingHealthFormRequest',
            'healthFormCategories',
            'healthFormSubmissions',
            'healthProfileHistory',
            'issuedMedicalClearancesBySubmission',
            'healthRecordHistory',
            'currentHealthFormSubmission',
            'activeNewHealthFormRequest',
            'activeFileCorrectionRequest',
            'medicalAssessmentHistory',
            'medicalInformationChangeHistory',
            'medicalAssessmentSnapshot',
            'medicalAssessmentEditableValues',
            'canHaveMedicalAssessment',
            'isStudentHealthProfile',
            'healthFormAudience'
        ));
    }

    private function employeeProfileFromSubmission(
        EmployeeHealthProfile $currentProfile,
        HealthFormSubmission $submission
    ): EmployeeHealthProfile {
        $profile = new EmployeeHealthProfile();
        $profile->forceFill($submission->snapshotProfile());
        $profile->exists = true;
        $profile->setAttribute('id', $currentProfile->id);
        $snapshotUser = $submission->snapshotUser();
        if ($snapshotUser !== []) {
            $user = new User();
            $user->forceFill(array_merge(
                $currentProfile->user?->attributesToArray() ?? [],
                $snapshotUser
            ));
            $user->exists = true;
            $user->setAttribute('id', $currentProfile->user?->id);
            $profile->setRelation('user', $user);
        } else {
            $profile->setRelation('user', $currentProfile->user);
        }
        $profile->setAttribute('verified_at', $submission->approved_at ?: $profile->verified_at);

        return $profile;
    }

    public function showEmployeeHealthProfile(EmployeeHealthProfile $employeeProfile)
    {
        $employeeProfile->loadMissing(['user', 'approvedBy', 'linkedEmployee.employeeHealthProfile']);
        abort_unless($employeeProfile->user, 404);

        $medicalAssessmentProfileType = $this->employeeMedicalInformationProfileType($employeeProfile->user);
        $canUpdateMedicalAssessment = $medicalAssessmentProfileType !== null
            && (optional(auth()->user())->canAccessPermission('health_records.update_assessment') ?? false);
        $medicalAssessmentHistory = $canUpdateMedicalAssessment
            ? StudentMedicalAssessment::with('recordedBy')
                ->where('employee_health_profile_id', $employeeProfile->id)
                ->latest('created_at')
                ->latest('id')
                ->get()
            : collect();
        $medicalInformationChangeHistory = $canUpdateMedicalAssessment
            ? $this->medicalInformationChangeHistory(EmployeeHealthProfile::class, (int) $employeeProfile->id)
            : collect();
        $medicalAssessmentSnapshot = $canUpdateMedicalAssessment
            ? $this->employeeMedicalAssessmentSnapshot($employeeProfile)
            : [];
        $medicalAssessmentEditableValues = $canUpdateMedicalAssessment
            ? $employeeProfile->only([
                'birthday', 'sex', 'office', 'contact_no',
                'home_address', 'street', 'barangay', 'municipality', 'province',
                'emergency_contact_person', 'emergency_contact_no',
                'past_medical_history', 'past_medical_history_others', 'family_history', 'family_history_others',
                'has_disability', 'disability_type', 'previous_hospitalization', 'previous_hospitalization_details',
                'operation_surgery', 'operation_surgery_details', 'current_medications', 'allergies',
                'cigarette_smoking', 'alcohol_drinking', 'traveled_abroad', 'latest_travel_date', 'latest_travel_destination', 'vital_signs_distress_status',
                'height', 'weight', 'bmi', 'bp', 'hr', 'rr', 'temperature', 'head_findings', 'eyes_findings',
                'ears_findings', 'throat_findings', 'chest_lungs_findings', 'chest_xray_result', 'breast_findings',
                'heart_murmur', 'heart_rhythm', 'abdomen_findings', 'genito_urinary_date_lmp',
                'extremities_findings', 'vertebral_column_findings', 'skin_findings', 'scars_findings',
                'working_impression', 'fit_status', 'for_work_up', 'referred_to', 'referred_to_others', 'follow_up_on',
            ])
            : [];
        if ($canUpdateMedicalAssessment) {
            $medicalAssessmentEditableValues['birthday'] = $employeeProfile->birthday ?: $employeeProfile->user?->DOB;
            $medicalAssessmentEditableValues['sex'] = $employeeProfile->sex ?: $employeeProfile->user?->gender;
            $medicalAssessmentEditableValues['office'] = $employeeProfile->office ?: $employeeProfile->course_college;
            $medicalAssessmentEditableValues['contact_no'] = $employeeProfile->contact_no ?: $employeeProfile->user?->contact_no;
        }

        $activeNewHealthFormRequest = $this->activeEmployeeNewHealthFormRequest($employeeProfile);

        $employeeHealthFormAudience = $this->employeeHealthFormCategoryAudience($employeeProfile->user);
        $employeeHealthFormCategories = HealthFormCategory::query()
            ->where('is_active', true)
            ->availableFor($employeeHealthFormAudience)
            ->orderBy('name')
            ->pluck('name')
            ->values();
        $canRequestNewEmployeeHealthForm = optional(auth()->user())->canAccessPermission('health_records.request_health_form') ?? false;
        $canRequestEmployeeFileCorrection = optional(auth()->user())->canAccessPermission('health_records.request_resubmission') ?? false;
        $canRequestEmployeeHealthActions = $canRequestNewEmployeeHealthForm
            || $canRequestEmployeeFileCorrection
            || $canUpdateMedicalAssessment;

        $employeeSubmissions = HealthFormSubmission::query()
            ->where('employee_health_profile_id', $employeeProfile->id)
            ->orderByRaw('COALESCE(submitted_at, approved_at, created_at) asc')
            ->orderBy('id')
            ->get();
        $latestApprovedEmployeeSubmission = $employeeSubmissions
            ->where('status', HealthFormSubmission::STATUS_APPROVED)
            ->sortByDesc(fn (HealthFormSubmission $submission) => [
                optional($submission->approved_at)->timestamp ?: 0,
                optional($submission->submitted_at)->timestamp ?: 0,
                $submission->id,
            ])
            ->first();
        $activeRenewalSubmissionId = (int) ($activeNewHealthFormRequest?->health_form_submission_id ?? 0);
        $activeRenewalSubmission = $activeRenewalSubmissionId > 0
            ? $employeeSubmissions->first(fn (HealthFormSubmission $submission) => (int) $submission->id === $activeRenewalSubmissionId)
            : null;
        $displaySubmission = $activeRenewalSubmission
            ?: ($latestApprovedEmployeeSubmission && $latestApprovedEmployeeSubmission->snapshotProfile() !== []
                ? $latestApprovedEmployeeSubmission
                : null);
        $employeeProfileForDisplay = $activeRenewalSubmission
            ? $employeeProfile
            : ($displaySubmission
                ? $this->employeeProfileFromSubmission($employeeProfile, $displaySubmission)
                : $employeeProfile);
        if ($canUpdateMedicalAssessment) {
            foreach ($this->employeeMedicalAddressEditValues($employeeProfile, $employeeProfileForDisplay) as $field => $value) {
                $medicalAssessmentEditableValues[$field] = $value;
            }
        }

        $healthFiles = $this->healthFiles();
        $buildEmployeeDocuments = function (
            EmployeeHealthProfile $profile,
            ?HealthFormSubmission $submission = null
        ) use ($healthFiles): \Illuminate\Support\Collection {
            return collect($this->myHealthProfileDocumentDefinitions($profile, true))
                ->map(function (array $definition, string $key) use ($profile, $submission, $healthFiles): array {
                $path = $healthFiles->normalizePath($profile->{$definition['field']} ?? null);
                $fileName = basename($path);
                $isHealthForm = $key === 'health_form';
                $isUploaded = $path !== '' && (
                    $path !== ''
                    && $fileName !== ''
                    && $fileName !== '.'
                    && $fileName !== DIRECTORY_SEPARATOR
                    && $healthFiles->exists($path)
                );
                $viewUrl = null;
                if ($isUploaded) {
                    $viewUrl = $submission
                        ? ($isHealthForm
                            ? route('admin.health_form_submissions.pdf', $submission)
                            : route('admin.health_form_submissions.document', [$submission, $key]))
                        : ($isHealthForm
                            ? route('walkin.employeeHealthForm', ['employeeProfile' => $profile->id])
                            : route('walkin.employeeDocument', [
                                'employeeProfile' => $profile->id,
                                'document' => $key,
                            ]));
                }

                return [
                    'key' => $key,
                    'type' => $definition['type'],
                    'name' => $isHealthForm
                        ? ($fileName !== '' && $fileName !== '.' ? $fileName : 'Health Form')
                        : ($isUploaded ? $fileName : 'Missing'),
                    'uploaded' => $isUploaded,
                    'view_url' => $viewUrl,
                    'uploaded_at' => $isUploaded
                        ? (optional($profile->updated_at)->format('M j, Y') ?: 'Date unavailable')
                        : '-',
                ];
                })
                ->values();
        };

        $employeeDocuments = $buildEmployeeDocuments($employeeProfileForDisplay, $displaySubmission);
        $employeeVersionHistory = $employeeSubmissions
            ->filter(fn (HealthFormSubmission $submission) => $submission->snapshotProfile() !== [])
            ->map(function (HealthFormSubmission $submission) use (
                $employeeProfile,
                $displaySubmission,
                $buildEmployeeDocuments
            ): array {
                $versionProfile = $this->employeeProfileFromSubmission($employeeProfile, $submission);
                $isCurrent = $displaySubmission
                    && (int) $displaySubmission->id === (int) $submission->id;

                return [
                    'submission' => $submission,
                    'version' => 0,
                    'is_current' => $isCurrent,
                    'documents' => $buildEmployeeDocuments($versionProfile, $submission),
                ];
            })
            ->values()
            ->map(function (array $version, int $index): array {
                $version['version'] = $index + 1;

                return $version;
            });

        if ($employeeVersionHistory->isEmpty()) {
            $employeeVersionHistory = collect([[
                'submission' => null,
                'version' => 1,
                'is_current' => true,
                'documents' => $employeeDocuments,
            ]]);
        }

        $employeeHealthProfileHistory = $employeeVersionHistory
            ->map(function (array $version) use ($employeeProfile, $employeeProfileForDisplay): array {
                $submission = $version['submission'] ?? null;
                $version['profile'] = $submission
                    ? $this->employeeProfileFromSubmission($employeeProfile, $submission)
                    : $employeeProfileForDisplay;

                return $version;
            });

        if (!$employeeHealthProfileHistory->contains(fn (array $version): bool => (bool) ($version['is_current'] ?? false))) {
            $employeeHealthProfileHistory->prepend([
                'submission' => null,
                'version' => null,
                'is_current' => true,
                'profile' => $employeeProfileForDisplay,
            ]);
        }

        $healthRecordHistory = app(HealthRecordHistoryService::class)->forEmployeeProfile($employeeProfile);
        $issuedMedicalClearancesBySubmission = \App\Models\IssuedMedicalClearance::documentVersions('employee', $employeeProfile->id);
        $employeeProfile = $employeeProfileForDisplay;

        return view('admin.show_employee_health', compact(
            'employeeProfile',
            'employeeDocuments',
            'employeeVersionHistory',
            'issuedMedicalClearancesBySubmission',
            'employeeHealthProfileHistory',
            'healthRecordHistory',
            'displaySubmission',
            'employeeHealthFormCategories',
            'employeeHealthFormAudience',
            'canRequestEmployeeHealthActions',
            'canRequestNewEmployeeHealthForm',
            'canRequestEmployeeFileCorrection',
            'activeNewHealthFormRequest',
            'canUpdateMedicalAssessment',
            'medicalAssessmentProfileType',
            'medicalAssessmentHistory',
            'medicalAssessmentSnapshot',
            'medicalAssessmentEditableValues',
            'medicalInformationChangeHistory'
        ));
    }

    private function employeeMedicalAddressParts(EmployeeHealthProfile $profile): array
    {
        $parts = [
            'street' => trim((string) $profile->street),
            'barangay' => trim((string) $profile->barangay),
            'municipality' => trim((string) $profile->municipality),
            'province' => trim((string) $profile->province),
        ];
        $legacyAddress = trim((string) $profile->home_address);
        if ($legacyAddress === '') {
            return $parts;
        }

        $legacyParts = array_values(array_filter(
            array_map('trim', preg_split('/\s*,\s*/', $legacyAddress) ?: []),
            static fn ($part) => $part !== ''
        ));
        $locationParts = [];

        if ($parts['street'] !== '') {
            $streetKey = strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $parts['street']));
            $matchedStreetParts = 0;
            for ($length = 1; $length <= max(0, count($legacyParts) - 3); $length++) {
                $legacyStreetKey = strtolower((string) preg_replace(
                    '/[^a-z0-9]+/i',
                    '',
                    implode(', ', array_slice($legacyParts, 0, $length))
                ));
                if ($legacyStreetKey === $streetKey) {
                    $matchedStreetParts = $length;
                    break;
                }
            }

            if ($matchedStreetParts > 0) {
                $locationParts = array_slice($legacyParts, $matchedStreetParts);
            } elseif (count($legacyParts) >= 4) {
                $locationParts = array_slice($legacyParts, 1);
            } elseif (count($legacyParts) === 3) {
                $locationParts = $legacyParts;
            }
        } elseif (count($legacyParts) >= 4) {
            $parts['street'] = array_shift($legacyParts);
            $locationParts = $legacyParts;
        } else {
            $parts['street'] = $legacyAddress;
        }

        if (count($locationParts) >= 3) {
            $parts['barangay'] = $parts['barangay'] !== '' ? $parts['barangay'] : $locationParts[0];
            $parts['municipality'] = $parts['municipality'] !== '' ? $parts['municipality'] : $locationParts[1];
            $parts['province'] = $parts['province'] !== '' ? $parts['province'] : implode(', ', array_slice($locationParts, 2));
        }

        return $parts;
    }

    private function employeeMedicalAddressEditValues(
        EmployeeHealthProfile $profile,
        ?EmployeeHealthProfile $displayProfile = null
    ): array {
        $addressParts = $this->employeeMedicalAddressParts($profile);
        if (!$displayProfile || $displayProfile === $profile) {
            return $addressParts;
        }

        foreach ($this->employeeMedicalAddressParts($displayProfile) as $field => $value) {
            if (filled($value)) {
                $addressParts[$field] = $value;
            }
        }

        return $addressParts;
    }

    private function employeeMedicalInformationProfileType(?User $employee): ?string
    {
        if (!$employee) {
            return null;
        }

        $accountType = $employee->clinicAccountTypeKey();

        if ($accountType === 'faculty') {
            return 'Faculty';
        }

        if ($accountType === 'non_teaching_staff'
            || ($accountType === null && User::normalizeRole((string) $employee->user_role) === User::ROLE_ADMIN)) {
            return 'Admin';
        }

        return null;
    }

    private function activeStudentNewHealthFormRequest(HealthProfile $profile): ?HealthFormSubmission
    {
        $latestSubmission = HealthFormSubmission::query()
            ->where('user_id', $profile->user_id)
            ->orderByRaw('COALESCE(approved_at, submitted_at, requested_at, created_at) DESC')
            ->latest('id')
            ->first();

        if (!$latestSubmission || !in_array($latestSubmission->status, [
            HealthFormSubmission::STATUS_REQUESTED,
            HealthFormSubmission::STATUS_SUBMITTED,
            'under_review',
            HealthFormSubmission::STATUS_NEEDS_CORRECTION,
        ], true)) {
            return null;
        }

        return $latestSubmission;
    }

    private function activeEmployeeNewHealthFormRequest(EmployeeHealthProfile $profile): ?HealthProfileCorrectionRequest
    {
        return HealthProfileCorrectionRequest::query()
            ->where('user_id', $profile->user_id)
            ->where('employee_health_profile_id', $profile->id)
            ->whereIn('status', [
                HealthProfileCorrectionRequest::STATUS_PENDING,
                HealthProfileCorrectionRequest::STATUS_SUBMITTED,
                HealthProfileCorrectionRequest::STATUS_UNDER_REVIEW,
            ])
            ->where(function ($query) {
                $query->where('type', HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM)
                    ->orWhere(function ($nestedQuery) {
                        $nestedQuery->where('type', HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION)
                            ->where(function ($requestKindQuery) {
                                $requestKindQuery
                                    ->whereJsonContains('metadata->request_kind', 'new_health_form')
                                    ->orWhereJsonContains('metadata->request_kind', 'bulk_new_health_form');
                            });
                    });
            })
            ->latest('requested_at')
            ->latest('id')
            ->first();
    }

    private function queueEmployeeHealthFormRenewal(
        Request $request,
        EmployeeHealthProfile $employeeProfile,
        User $adminUser,
        string $category,
        string $remarks,
        string $informationHandling,
        string $audience,
        bool $bulk,
        string $certificatePurpose = ''
    ): ?HealthProfileCorrectionRequest {
        return DB::transaction(function () use (
            $request,
            $employeeProfile,
            $adminUser,
            $category,
            $remarks,
            $informationHandling,
            $audience,
            $bulk,
            $certificatePurpose
        ): ?HealthProfileCorrectionRequest {
            User::query()->whereKey($employeeProfile->user_id)->lockForUpdate()->firstOrFail();
            $profile = EmployeeHealthProfile::query()->lockForUpdate()->findOrFail($employeeProfile->id);

            if ($this->activeEmployeeNewHealthFormRequest($profile)) {
                return null;
            }

            $wasAlreadyIssued = in_array($profile->clearance_status, ['Approved', 'Issued', 'Fully Cleared', 'Cleared'], true)
                || !empty($profile->verified_at);
            if (!$wasAlreadyIssued) {
                return null;
            }

            $previousApprovedSubmission = app(EmployeeHealthFormHistoryService::class)->ensureApprovedSnapshot($profile);

            $requestedAt = now();
            $profile->health_form_category = $category;
            $profile->form_date = $requestedAt->toDateString();
            $profile->clearance_status = 'For Verification';
            $profile->submission_status = 'submitted';
            $profile->pending_reason = null;
            $profile->resubmission_required_fields = [];
            $profile->resubmission_requested_at = null;
            $profile->pending_compliance_reminder_sent_at = null;
            $profile->pending_compliance_reminder_count = 0;
            $profile->resubmitted_at = null;
            $profile->verified_at = null;
            $profile->approved_by_user_id = null;

            // A renewal always requires a fresh physical assessment. Keep the submitted
            // health information and documents, but clear results from the prior exam.
            $profileColumns = array_flip(Schema::getColumnListing($profile->getTable()));
            foreach (EmployeeHealthFormHistoryService::ASSESSMENT_FIELDS as $assessmentField) {
                if (isset($profileColumns[$assessmentField])) {
                    $profile->{$assessmentField} = null;
                }
            }
            $profile->save();

            $requestKind = $bulk ? 'bulk_new_health_form' : 'new_health_form';
            $correctionRequest = HealthProfileCorrectionRequest::create([
                'user_id' => $profile->user_id,
                'employee_health_profile_id' => $profile->id,
                'type' => HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION,
                'status' => HealthProfileCorrectionRequest::STATUS_SUBMITTED,
                'profile_kind' => 'employee',
                'required_documents' => [],
                'admin_note' => $remarks !== '' ? $remarks : null,
                'requested_by_user_id' => $adminUser->id,
                'requested_at' => $requestedAt,
                'submitted_at' => $requestedAt,
                'metadata' => [
                    'request_kind' => $requestKind,
                    'category' => $category,
                    'audience' => $audience,
                    'information_handling' => $informationHandling,
                    'remarks' => $remarks !== '' ? $remarks : null,
                    'was_already_issued' => true,
                    'employee_login_required' => false,
                    'previous_approved_submission_id' => $previousApprovedSubmission?->id,
                ],
            ]);

            $submission = app(EmployeeHealthFormHistoryService::class)->createSubmittedSnapshot(
                $profile->fresh(['user', 'approvedBy']),
                $correctionRequest
            );
            app(\App\Services\MedicalClearanceService::class)->rememberCertificateRequest($profile, $submission, $certificatePurpose);
            $metadata = is_array($correctionRequest->metadata) ? $correctionRequest->metadata : [];
            $metadata['health_form_submission_id'] = $submission->id;
            $correctionRequest->forceFill([
                'health_form_submission_id' => $submission->id,
                'metadata' => $metadata,
            ])->save();

            ActivityLog::create([
                'user_id' => $adminUser->id,
                'user_name' => $adminUser->name ?? $adminUser->email ?? 'Unknown User',
                'user_role' => strtolower((string) ($adminUser->user_role ?? '')),
                'action' => $bulk ? 'Bulk Employee Health Assessments Started' : 'Employee Health Assessment Started',
                'module' => 'Health Records',
                'event_type' => $bulk ? 'employee_bulk_new_health_form_requested' : 'employee_new_health_form_requested',
                'description' => 'Started a new health assessment using saved information for employee health profile #' . $profile->id . ' under ' . $category . ', awaiting assessment in Pending Approval.',
                'route_name' => optional($request->route())->getName(),
                'http_method' => $request->method(),
                'request_path' => '/' . ltrim((string) $request->path(), '/'),
                'status_code' => 200,
                'subject_type' => EmployeeHealthProfile::class,
                'subject_id' => (string) $profile->id,
                'metadata' => [
                    'employee_profile_id' => $profile->id,
                    'employee_number' => $profile->employee_number,
                    'category' => $category,
                    'request_kind' => $requestKind,
                    'information_handling' => $informationHandling,
                    'health_form_submission_id' => $submission->id,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);

            return $correctionRequest->fresh();
        });
    }

    public function requestNewHealthForm(Request $request, $id)
    {
        $profile = HealthProfile::with('user')->findOrFail($id);
        $healthFormAudience = $this->resolveAdminHealthProfileAudience($profile);

        $hasApprovedHealthForm = $profile->latestApprovedHealthFormSubmission()->exists();
        $hasApprovedHealthRecord = in_array((string) $profile->clearance_status, ['Issued', 'Fully Cleared'], true)
            || $hasApprovedHealthForm;
        $healthRecordIsUnavailable = $profile->clearance_revoked_at
            || in_array($profile->pullout_status, [HealthProfile::PULLOUT_PENDING, HealthProfile::PULLOUT_COMPLETED], true)
            || strcasecmp(trim((string) $profile->clearance_status), 'Withdrawn') === 0;
        if (!$hasApprovedHealthRecord || $healthRecordIsUnavailable) {
            return redirect()->route('admin.show_health', $profile->id)
                ->with('error', 'A new Health Form can only be requested for an active approved health record.');
        }

        if ($this->activeStudentNewHealthFormRequest($profile)) {
            return redirect()->route('admin.show_health', $profile->id)
                ->with('info', 'An existing Health Form request is already active for this record.');
        }

        $validated = $request->validate([
            'clinic_action' => ['nullable', Rule::in(['start', 'send'])],
            'review_after_start' => ['nullable', 'boolean'],
            'clearance_purpose' => ['nullable', 'string', 'max:180'],
            'category' => [
                'required',
                'string',
                'max:120',
                Rule::exists('health_form_categories', 'name')
                    ->where(function ($query) use ($healthFormAudience) {
                        $query->where('is_active', true)
                            ->whereJsonContains('available_for', $healthFormAudience);
                    }),
            ],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $adminUser = Auth::guard('admin')->user();
        abort_unless($adminUser, 403);
        $startInClinic = ($validated['clinic_action'] ?? 'send') === 'start';
        abort_if($startInClinic && !$this->isStudentHealthProfile($profile), 422, 'Clinic-started forms are available only for student records.');

        $submission = DB::transaction(function () use ($profile, $validated, $adminUser, $startInClinic) {
            User::query()->whereKey($profile->user_id)->lockForUpdate()->firstOrFail();

            if ($this->activeStudentNewHealthFormRequest($profile)) {
                return null;
            }

            if ($startInClinic) $this->preserveClinicStudentApprovedForm($profile);
            $requestedAt = now();
            $submission = HealthFormSubmission::create([
                'user_id' => $profile->user_id,
                'health_profile_id' => $profile->id,
                'status' => HealthFormSubmission::STATUS_REQUESTED,
                'category' => trim((string) $validated['category']),
                'school_year' => trim((string) ($profile->school_year ?? '')) ?: null,
                'requested_by_user_id' => $adminUser?->id,
                'requested_at' => $requestedAt,
                'remarks' => trim((string) ($validated['remarks'] ?? '')) ?: null,
            ]);

            HealthProfileCorrectionRequest::create([
                'user_id' => $profile->user_id,
                'health_profile_id' => $profile->id,
                'health_form_submission_id' => $submission->id,
                'type' => HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM,
                'status' => HealthProfileCorrectionRequest::STATUS_PENDING,
                'profile_kind' => 'student',
                'required_documents' => [],
                'admin_note' => trim((string) ($validated['remarks'] ?? '')) ?: null,
                'requested_by_user_id' => $adminUser?->id,
                'requested_at' => $requestedAt,
                'metadata' => [
                    'category' => trim((string) $validated['category']),
                    'school_year' => trim((string) ($profile->school_year ?? '')) ?: null,
                ],
            ]);

            if ($startInClinic) {
                $submission = $this->submitClinicStartedStudentForm($profile, $submission, $adminUser);
                app(\App\Services\MedicalClearanceService::class)->rememberCertificateRequest($profile, $submission, (string) ($validated['clearance_purpose'] ?? ''));
            }
            return $submission;
        });

        if (!$submission) {
            return redirect()->route('admin.show_health', $profile->id)
                ->with('info', 'An existing Health Form request is already active for this record.');
        }

        if ($startInClinic) {
            if ($request->boolean('review_after_start') && ($reviewRedirect = $this->clinicStartedFinalReviewRedirect($profile, $adminUser))) {
                return $reviewRedirect->with('preferred_clearance', ['type' => 'student', 'profile_id' => $profile->id, 'purpose' => $validated['clearance_purpose'] ?? '']);
            }
            return redirect()->route('admin.health_records', ['tab' => 'pending_approval', 'user_type' => 'student'])
                ->with('open_student_health_form', $profile->id)
                ->with('success', 'New Health Form started using saved student information and moved to Pending Approval. No student login or submission is needed.');
        }

        $this->logActivity(
            'New Health Form Requested',
            'Requested a new Health Form for ' . ($profile->user->name ?? 'student') . ' under ' . trim((string) $validated['category']) . '.',
            'Health Records',
            'ACTION'
        );

        if ($profile->user) {
            app(StudentNotificationMailer::class)->sendHealthRecordNotice($profile->user, 'new_form');
        }

        return redirect()->route('admin.show_health', $profile->id)
            ->with('success', 'New Health Form request sent to the student.');
    }

    private function clinicStartedFinalReviewRedirect(HealthProfile|EmployeeHealthProfile $profile, User $actor)
    {
        $reference = $profile instanceof HealthProfile
            ? trim((string) ($profile->student_number ?: $profile->user?->student_number))
            : ($profile->user?->clinicAccountTypeKey() === 'dependent'
                ? trim((string) ($profile->id_number ?: $profile->user?->dependentProfile?->id_number ?: $profile->user?->reference_number))
                : trim((string) ($profile->employee_number ?: $profile->user?->employee_number ?: $profile->user?->student_number ?: $profile->user?->reference_number)));
        if ($reference === '' || !$actor->canAccessPermission('walkin.view') || !$actor->canAccessPermission('walkin.employee_lookup')) {
            return null;
        }

        return redirect()->route($actor->user_role === User::ROLE_ADMIN ? 'assistant.walkin.index' : 'walkin.index', [
            'review_reference' => $reference,
            'review_type' => 'employee',
            'review_workflow' => 'final_review',
        ])->with('success', 'New Health Form saved in Pending Approval and ready for Final Review.');
    }

    private function preserveClinicStudentApprovedForm(HealthProfile $profile): void
    {
        if (!$profile->latestApprovedHealthFormSubmission()->exists()) {
            $approved = app(HealthFormPdfSnapshotService::class)->ensureApprovedSnapshot($profile, $profile->user);
            $approved->forceFill(['approved_at' => $profile->verified_at ?: $profile->updated_at ?: $profile->created_at])->save();
        }
    }

    private function submitClinicStartedStudentForm(HealthProfile $profile, HealthFormSubmission $pending, User $actor): HealthFormSubmission
    {
        $snapshots = app(HealthFormPdfSnapshotService::class);
        $staged = clone $profile;
        $staged->forceFill(['health_form_category' => $pending->category, 'clearance_status' => 'For Verification', 'verified_at' => null]);
        $submission = $snapshots->recordSubmittedWithoutPdf($profile, $profile->user, $pending->category, $pending->remarks, false, $staged, true);
        $correction = HealthProfileCorrectionRequest::query()->where('health_form_submission_id', $pending->id)
            ->where('health_profile_id', $profile->id)->where('type', HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM)->firstOrFail();
        $correction->forceFill([
            'status' => HealthProfileCorrectionRequest::STATUS_SUBMITTED, 'submitted_at' => $submission->submitted_at,
            'metadata' => array_merge($correction->metadata ?? [], ['request_source' => 'clinic', 'information_handling' => 'existing', 'student_login_required' => false]),
        ])->save();
        ActivityLog::create([
            'user_id' => $actor->id, 'user_name' => $actor->name, 'user_role' => strtolower((string) $actor->user_role),
            'action' => 'Student Health Form Started', 'module' => 'Health Records', 'event_type' => 'student_health_form_started',
            'description' => 'Clinic started a new Health Form using saved information for student health profile #' . $profile->id . '.',
            'subject_type' => HealthProfile::class, 'subject_id' => (string) $profile->id,
            'metadata' => ['health_form_submission_id' => $submission->id, 'request_source' => 'clinic'],
        ]);
        return $submission;
    }

    public function cancelNewHealthFormRequest(Request $request, $id, $submissionId)
    {
        $profile = HealthProfile::with('user')->findOrFail($id);
        abort_unless($this->isStudentHealthProfile($profile), 404);
        $actor = Auth::guard('admin')->user();
        abort_unless($actor, 403);

        $cancelled = DB::transaction(function () use ($profile, $submissionId, $actor, $request): bool {
            User::query()->whereKey($profile->user_id)->lockForUpdate()->firstOrFail();

            $submission = HealthFormSubmission::query()
                ->where('user_id', $profile->user_id)
                ->where('health_profile_id', $profile->id)
                ->lockForUpdate()
                ->find($submissionId);

            if (!$submission || $submission->approved_at || !in_array($submission->status, [
                HealthFormSubmission::STATUS_REQUESTED,
                HealthFormSubmission::STATUS_SUBMITTED,
                'under_review',
                HealthFormSubmission::STATUS_NEEDS_CORRECTION,
            ], true)) {
                return false;
            }

            $activeRequest = $this->activeStudentNewHealthFormRequest($profile);
            if (!$activeRequest || (int) $activeRequest->id !== (int) $submission->id) {
                return false;
            }

            $correctionRequest = HealthProfileCorrectionRequest::query()
                ->where('user_id', $profile->user_id)
                ->where('health_profile_id', $profile->id)
                ->where('health_form_submission_id', $submission->id)
                ->where('type', HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM)
                ->lockForUpdate()
                ->first();

            if (!$correctionRequest && $submission->status !== HealthFormSubmission::STATUS_REQUESTED) {
                return false;
            }
            if ($correctionRequest && !in_array($correctionRequest->status, [
                HealthProfileCorrectionRequest::STATUS_PENDING,
                HealthProfileCorrectionRequest::STATUS_SUBMITTED,
                HealthProfileCorrectionRequest::STATUS_UNDER_REVIEW,
            ], true)) {
                return false;
            }

            $submission->forceFill([
                'status' => HealthFormSubmission::STATUS_CANCELLED,
                'status_changed_by_user_id' => $actor->id,
            ])->save();
            if ($correctionRequest) {
                $correctionRequest->forceFill([
                    'status' => HealthProfileCorrectionRequest::STATUS_CANCELLED,
                    'reviewed_at' => now(),
                    'reviewed_by_user_id' => $actor->id,
                ])->save();
            }

            ActivityLog::create([
                'user_id' => $actor->id,
                'user_name' => $actor->name ?? $actor->email ?? 'Unknown User',
                'user_role' => strtolower((string) ($actor->user_role ?? '')),
                'action' => 'Health Form Request Cancelled',
                'module' => 'Health Records',
                'event_type' => 'admin_health_form_request_cancelled',
                'description' => 'Clinic cancelled an unapproved Health Form request for health profile #' . $profile->id . '. Saved forms and documents were retained.',
                'route_name' => optional($request->route())->getName(),
                'http_method' => $request->method(),
                'request_path' => '/' . ltrim($request->path(), '/'),
                'status_code' => 200,
                'subject_type' => HealthFormSubmission::class,
                'subject_id' => (string) $submissionId,
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);

            return true;
        });

        if (!$cancelled) {
            return redirect()->route('admin.show_health', $profile->id)
                ->with('error', 'This Health Form request can no longer be cancelled because it was already approved, closed, or replaced by a newer request.');
        }

        return redirect()->route('admin.show_health', $profile->id)
            ->with('success', 'Health Form request cancelled. The approved health record was not changed.');
    }

    public function requestNewEmployeeHealthForm(Request $request, EmployeeHealthProfile $employeeProfile)
    {
        $employeeProfile->loadMissing('user');
        abort_unless($employeeProfile->user, 404);

        if ($this->activeEmployeeNewHealthFormRequest($employeeProfile)) {
            return redirect()->route('admin.employee_health_profile.show', $employeeProfile->id)
                ->with('info', 'A health assessment is already active for this employee record.');
        }

        $wasAlreadyIssued = in_array($employeeProfile->clearance_status, ['Approved', 'Issued', 'Fully Cleared', 'Cleared'], true)
            || !empty($employeeProfile->verified_at);
        if (!$wasAlreadyIssued) {
            return redirect()->route('admin.employee_health_profile.show', $employeeProfile->id)
                ->with('error', 'A new health assessment can only be started for an approved employee health record.');
        }

        $employeeHealthFormAudience = $this->employeeHealthFormCategoryAudience($employeeProfile->user);
        $validated = $request->validate([
            'review_after_start' => ['nullable', 'boolean'],
            'clearance_purpose' => ['nullable', 'string', 'max:180'],
            'category' => [
                'required',
                'string',
                'max:120',
                Rule::exists('health_form_categories', 'name')
                    ->where(function ($query) use ($employeeHealthFormAudience) {
                        $query->where('is_active', true)
                            ->whereJsonContains('available_for', $employeeHealthFormAudience);
                    }),
            ],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $adminUser = Auth::guard('admin')->user() ?: auth()->user();
        abort_unless($adminUser, 403);
        $category = trim((string) $validated['category']);
        $remarks = trim((string) ($validated['remarks'] ?? ''));
        $correctionRequest = $this->queueEmployeeHealthFormRenewal(
            $request,
            $employeeProfile,
            $adminUser,
            $category,
            $remarks,
            'existing',
            $employeeHealthFormAudience,
            false,
            (string) ($validated['clearance_purpose'] ?? '')
        );

        if (!$correctionRequest) {
            return redirect()->route('admin.employee_health_profile.show', $employeeProfile->id)
                ->with('info', 'The employee record is no longer eligible or already has an active health assessment.');
        }

        if ($request->boolean('review_after_start') && ($reviewRedirect = $this->clinicStartedFinalReviewRedirect($employeeProfile, $adminUser))) {
            return $reviewRedirect->with('preferred_clearance', ['type' => 'employee', 'profile_id' => $employeeProfile->id, 'purpose' => $validated['clearance_purpose'] ?? '']);
        }

        return redirect()->route('admin.health_records', [
            'tab' => 'pending_approval', 'user_type' => $employeeHealthFormAudience,
        ])->with('open_employee_assessment', $employeeProfile->id)
            ->with('success', 'A new health assessment was started using saved information and moved to Pending Approval. Clinic staff can update employee information during assessment before approval. No employee login or form submission is needed.');
    }

    public function cancelEmployeeHealthAssessment(Request $request, EmployeeHealthProfile $employeeProfile, $submissionId)
    {
        $actor = Auth::guard('admin')->user();
        abort_unless($actor, 403);
        $cancelled = DB::transaction(function () use ($request, $employeeProfile, $submissionId, $actor): bool {
            User::query()->whereKey($employeeProfile->user_id)->lockForUpdate()->firstOrFail();
            $profile = EmployeeHealthProfile::query()->lockForUpdate()->findOrFail($employeeProfile->id);
            $submission = HealthFormSubmission::query()->where('employee_health_profile_id', $profile->id)
                ->where('user_id', $profile->user_id)->lockForUpdate()->find($submissionId);
            $active = $this->activeEmployeeNewHealthFormRequest($profile);
            if (!$active || (int) $active->health_form_submission_id !== (int) $submissionId) return false;
            $assessment = HealthProfileCorrectionRequest::query()->lockForUpdate()->findOrFail($active->id);
            $history = app(EmployeeHealthFormHistoryService::class);
            if (!$history->canCancelAssessment($profile, $assessment, $submission)) return false;
            $approved = $history->approvedBeforeAssessment($profile, $assessment);
            if (!$approved || !in_array(data_get($approved->profile_snapshot, 'profile.clearance_status'), ['Approved', 'Issued', 'Fully Cleared', 'Cleared'], true)) return false;

            $history->restoreBeforeAssessment($profile, $approved);
            $submission->forceFill([
                'status' => HealthFormSubmission::STATUS_CANCELLED, 'status_changed_by_user_id' => $actor->id,
            ])->save();
            $assessment->forceFill([
                'status' => HealthProfileCorrectionRequest::STATUS_CANCELLED,
                'reviewed_at' => now(), 'reviewed_by_user_id' => $actor->id,
            ])->save();
            ActivityLog::create([
                'user_id' => $actor->id, 'user_name' => $actor->name ?? $actor->email ?? 'Unknown User',
                'user_role' => strtolower((string) $actor->user_role), 'module' => 'Health Records',
                'action' => 'Employee Health Assessment Cancelled', 'event_type' => 'employee_health_assessment_cancelled',
                'description' => 'Cancelled an unassessed employee health assessment and restored the prior approved state for employee profile #' . $profile->id . '.',
                'subject_type' => HealthFormSubmission::class, 'subject_id' => (string) $submission->id,
                'route_name' => optional($request->route())->getName(), 'http_method' => $request->method(),
                'request_path' => '/' . ltrim($request->path(), '/'), 'status_code' => 200,
                'metadata' => ['employee_profile_id' => $profile->id, 'restored_submission_id' => $approved->id],
                'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);
            return true;
        });
        return redirect()->route('admin.employee_health_profile.show', $employeeProfile->id)
            ->with($cancelled ? 'success' : 'error', $cancelled
                ? 'Health assessment cancelled. The previous approved record was restored; assessment history was retained.'
                : 'This assessment cannot be cancelled because it has been updated, reviewed or closed, or its previous approved snapshot is unavailable.');
    }

    public function requestBulkEmployeeHealthForms(Request $request)
    {
        if (strtolower(trim((string) $request->input('user_type'))) === 'student') {
            return $this->requestBulkStudentHealthForms($request);
        }

        $validated = $request->validate([
            'user_type' => ['required', Rule::in(['faculty', 'admin'])],
            'category' => [
                'required',
                'string',
                'max:120',
                Rule::exists('health_form_categories', 'name')
                    ->where(function ($query) use ($request) {
                        $query->where('is_active', true)
                            ->whereJsonContains('available_for', strtolower((string) $request->input('user_type')));
                    }),
            ],
            'employee_profile_ids' => ['required', 'array', 'min:1', 'max:500'],
            'employee_profile_ids.*' => ['integer', 'distinct', 'exists:health_profile_emp,id'],
        ]);

        $userType = strtolower((string) $validated['user_type']);
        $category = trim((string) $validated['category']);
        $selectedProfileIds = array_values(array_unique(array_map('intval', $validated['employee_profile_ids'])));
        $employeeQuery = EmployeeHealthProfile::query()
            ->with('user')
            ->whereIn('id', $selectedProfileIds)
            ->whereIn('clearance_status', ['Approved', 'Issued', 'Fully Cleared', 'Cleared'])
            ->whereHas('user');
        $this->applyStaffHealthProfileUserTypeFilter($employeeQuery, $userType);

        $employeeProfiles = $employeeQuery->get()->keyBy('id');
        if ($employeeProfiles->isEmpty()) {
            return back()
                ->withInput()
                ->with('error', 'No selected approved employees are available for a new health assessment.');
        }

        $adminUser = Auth::guard('admin')->user() ?: auth()->user();
        abort_unless($adminUser, 403);
        $alreadyRequestedCount = 0;
        $processedCount = 0;
        $startedEmployeeProfileIds = [];

        foreach ($employeeProfiles as $employeeProfile) {
            $correctionRequest = $this->queueEmployeeHealthFormRenewal(
                $request,
                $employeeProfile,
                $adminUser,
                $category,
                '',
                'existing',
                $userType,
                true
            );

            if (!$correctionRequest) {
                $alreadyRequestedCount++;
                continue;
            }
            $processedCount++;
            $startedEmployeeProfileIds[] = $employeeProfile->id;
        }

        $skippedCount = count($selectedProfileIds) - $processedCount;
        $message = $processedCount . ' employee health assessment' . ($processedCount === 1 ? '' : 's') . ' started using saved information and moved to Pending Approval. Clinic staff can update employee information during assessment before approval. No employee login or form submission is needed.';
        if ($alreadyRequestedCount > 0) {
            $message .= ' ' . $alreadyRequestedCount . ' record' . ($alreadyRequestedCount === 1 ? ' already has' : 's already have') . ' an active assessment and was not started again.';
        }
        if ($skippedCount > 0) {
            $nonEligibleCount = max(0, $skippedCount - $alreadyRequestedCount);
            if ($nonEligibleCount > 0) {
                $message .= ' ' . $nonEligibleCount . ' selected record' . ($nonEligibleCount === 1 ? '' : 's') . ' was no longer eligible and was skipped.';
            }
        }
        return redirect()
            ->route('admin.health_records', ['tab' => 'pending_approval', 'user_type' => $userType])
            ->with('open_employee_assessment', count($startedEmployeeProfileIds) === 1 ? $startedEmployeeProfileIds[0] : null)
            ->with('success', $message);
    }

    private function requestBulkStudentHealthForms(Request $request)
    {
        $validated = $request->validate([
            'clinic_action' => ['nullable', Rule::in(['start', 'send'])],
            'user_type' => ['required', Rule::in(['student'])],
            'category' => [
                'required',
                'string',
                'max:120',
                Rule::exists('health_form_categories', 'name')
                    ->where(function ($query) {
                        $query->where('is_active', true)
                            ->whereJsonContains('available_for', 'student');
                    }),
            ],
            'health_profile_ids' => ['required', 'array', 'min:1', 'max:500'],
            'health_profile_ids.*' => ['integer', 'distinct', 'exists:health_profiles,id'],
        ]);

        $category = trim((string) $validated['category']);
        $startInClinic = ($validated['clinic_action'] ?? 'send') === 'start';
        $selectedProfileIds = array_values(array_unique(array_map('intval', $validated['health_profile_ids'])));
        $studentQuery = HealthProfile::query()
            ->with('user')
            ->whereIn('id', $selectedProfileIds)
            ->notPulledOut();
        $this->applyHealthProfileUserTypeFilter($studentQuery, 'student');
        $studentProfiles = $this->issuedHealthProfilesQuery($studentQuery)->get()->keyBy('id');

        if ($studentProfiles->isEmpty()) {
            return back()
                ->withInput()
                ->with('error', 'No selected approved students are available for this request.');
        }

        $adminUser = Auth::guard('admin')->user() ?: auth()->user();
        abort_unless($adminUser, 403);
        $emailCounts = [
            'sent' => 0,
            'failed' => 0,
            'skipped' => 0,
        ];
        $alreadyRequestedCount = 0;
        $processedCount = 0;
        $startedStudentProfileIds = [];

        foreach ($studentProfiles as $profile) {
            $requestCreated = DB::transaction(function () use ($profile, $adminUser, $category, $startInClinic) {
                User::query()->whereKey($profile->user_id)->lockForUpdate()->firstOrFail();

                if ($this->activeStudentNewHealthFormRequest($profile)) {
                    return false;
                }

                if ($startInClinic) $this->preserveClinicStudentApprovedForm($profile);
                $requestedAt = now();
                $submission = HealthFormSubmission::create([
                    'user_id' => $profile->user_id,
                    'health_profile_id' => $profile->id,
                    'status' => HealthFormSubmission::STATUS_REQUESTED,
                    'category' => $category,
                    'school_year' => trim((string) ($profile->school_year ?? '')) ?: null,
                    'requested_by_user_id' => $adminUser?->id,
                    'requested_at' => $requestedAt,
                    'remarks' => null,
                ]);

                HealthProfileCorrectionRequest::create([
                    'user_id' => $profile->user_id,
                    'health_profile_id' => $profile->id,
                    'health_form_submission_id' => $submission->id,
                    'type' => HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM,
                    'status' => HealthProfileCorrectionRequest::STATUS_PENDING,
                    'profile_kind' => 'student',
                    'required_documents' => [],
                    'admin_note' => null,
                    'requested_by_user_id' => $adminUser?->id,
                    'requested_at' => $requestedAt,
                    'metadata' => [
                        'request_kind' => 'bulk_new_health_form',
                        'category' => $category,
                        'school_year' => trim((string) ($profile->school_year ?? '')) ?: null,
                    ],
                ]);

                if ($startInClinic) $this->submitClinicStartedStudentForm($profile, $submission, $adminUser);
                return true;
            });

            if (!$requestCreated) {
                $alreadyRequestedCount++;
                continue;
            }
            $processedCount++;
            if ($startInClinic) {
                $startedStudentProfileIds[] = $profile->id;
                continue;
            }

            ActivityLog::create([
                'user_id' => $adminUser?->id,
                'user_name' => $adminUser?->name ?? $adminUser?->email ?? 'System',
                'user_role' => strtolower((string) ($adminUser?->user_role ?? '')),
                'action' => 'Bulk Student Health Form Requested',
                'module' => 'Health Records',
                'event_type' => 'student_bulk_new_health_form_requested',
                'description' => 'Requested a new Health Form for student health profile #' . $profile->id . ' under ' . $category . '.',
                'route_name' => optional($request->route())->getName(),
                'http_method' => $request->method(),
                'request_path' => '/' . ltrim((string) $request->path(), '/'),
                'status_code' => 200,
                'subject_type' => HealthProfile::class,
                'subject_id' => (string) $profile->id,
                'metadata' => [
                    'health_profile_id' => $profile->id,
                    'student_number' => $profile->student_number ?: optional($profile->user)->student_number,
                    'category' => $category,
                    'request_kind' => 'bulk_new_health_form',
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);

            if (!$profile->user) {
                $emailCounts['skipped']++;
                continue;
            }

            try {
                $emailStatus = app(StudentNotificationMailer::class)
                    ->sendHealthRecordNotice($profile->user, 'new_form')['status'];
                $emailCounts[$emailStatus] = ($emailCounts[$emailStatus] ?? 0) + 1;
            } catch (\Throwable $exception) {
                report($exception);
                $emailCounts['failed']++;
            }
        }

        $skippedCount = count($selectedProfileIds) - $processedCount;
        $message = $processedCount . ' bulk Health Form request' . ($processedCount === 1 ? '' : 's') . ' sent to students.';
        if ($alreadyRequestedCount > 0) {
            $message .= ' ' . $alreadyRequestedCount . ' student' . ($alreadyRequestedCount === 1 ? ' already has' : 's already have') . ' an active request and was not sent again.';
        }
        if ($skippedCount > 0) {
            $nonEligibleCount = max(0, $skippedCount - $alreadyRequestedCount);
            if ($nonEligibleCount > 0) {
                $message .= ' ' . $nonEligibleCount . ' selected record' . ($nonEligibleCount === 1 ? '' : 's') . ' was no longer eligible and was skipped.';
            }
        }
        if ($emailCounts['sent'] > 0) {
            $message .= ' Email notifications sent: ' . $emailCounts['sent'] . '.';
        }
        if ($emailCounts['failed'] > 0) {
            $message .= ' Email notifications failed: ' . $emailCounts['failed'] . '; the requests remain available in the portal.';
        }

        if ($startInClinic) $message = $processedCount . ' Health Form(s) started using saved student information and moved to Pending Approval. ' . $skippedCount . ' record(s) skipped. No student login or submission is needed.';
        return redirect()
            ->route('admin.health_records', ['tab' => $startInClinic ? 'pending_approval' : 'approved', 'user_type' => 'student'])
            ->with('open_student_health_form', count($startedStudentProfileIds) === 1 ? $startedStudentProfileIds[0] : null)
            ->with('success', $message);
    }

    public function revokeHealthProfileClearance(Request $request, $id)
    {
        $validated = $request->validate([
            'revoke_reason' => ['required', 'string', 'max:1000'],
        ]);
        $actor = Auth::guard('admin')->user();

        DB::transaction(function () use ($request, $id, $validated, $actor): void {
            $profile = HealthProfile::with('user')->lockForUpdate()->findOrFail($id);
            abort_unless($this->isStudentHealthProfile($profile), 404);

            $latestForm = HealthFormSubmission::query()->where('health_profile_id', $profile->id)
                ->latest('id')->lockForUpdate()->first();
            if ($latestForm && $latestForm->status !== HealthFormSubmission::STATUS_APPROVED) {
                throw ValidationException::withMessages([
                    'revoke_reason' => 'Only the latest approved Health Form can be returned to pending. Refresh the record and try again.',
                ]);
            }

            if (!in_array(trim((string) $profile->clearance_status), ['Issued', 'Fully Cleared'], true)
                || in_array($profile->pullout_status, [HealthProfile::PULLOUT_PENDING, HealthProfile::PULLOUT_COMPLETED], true)) {
                throw ValidationException::withMessages([
                    'revoke_reason' => 'Only an active, approved student clearance can be revoked.',
                ]);
            }

            $previousStatus = trim((string) $profile->clearance_status);
            $previousVerifiedAt = $profile->verified_at;
            $previousApprovedBy = $profile->approved_by_user_id;
            $previousPuptasStatus = $profile->puptas_sync_status;
            $previousPuptasSyncedAt = $profile->puptas_synced_at;

            $profile->clearance_status = 'For Verification';
            $profile->clearance_revoked_at = now();
            $profile->physical_assessment_status = 'Not Yet Conducted';
            $profile->pending_reason = trim((string) $validated['revoke_reason']);
            $profile->verified_at = null;
            $profile->approved_by_user_id = null;
            $profile->puptas_synced_at = $previousPuptasSyncedAt ?? $profile->puptas_synced_at;
            $profile->save();

            app(MarClearanceIssuanceService::class)->syncApprovedHealthProfileForWorkflow(
                $profile,
                \App\Models\MarClearanceSubcategorySource::STUDENT_NURSE_REVIEW,
                false
            );
            $this->updateCurrentHealthFormSubmissionStatus($profile, HealthFormSubmission::STATUS_SUBMITTED);

            if ($profile->puptas_sync_status === null || $profile->puptas_sync_status === 'not_applicable') {
                $this->updatePuptasSyncState(
                    $profile,
                    $previousPuptasStatus,
                    $profile->puptas_sync_message ?? 'The student clearance was revoked locally and returned for clinic review.'
                );
            }

            if ($profile->user) {
                $profile->user->is_health_profile_completed = 0;
                $profile->user->save();
            }

            ActivityLog::create([
                'user_id' => $actor?->id,
                'user_name' => $actor?->name ?? $actor?->email ?? 'System',
                'user_role' => strtolower((string) ($actor?->user_role ?? '')),
                'action' => 'Student Clearance Revoked',
                'module' => 'Health Records',
                'event_type' => 'student_health_clearance_revoked',
                'description' => 'Student health profile #' . $profile->id . ' clearance was revoked and returned to Pending Approval.',
                'route_name' => optional($request->route())->getName(),
                'http_method' => 'POST',
                'request_path' => '/' . ltrim((string) $request->path(), '/'),
                'status_code' => 200,
                'subject_type' => HealthProfile::class,
                'subject_id' => (string) $profile->id,
                'metadata' => [
                    'health_profile_id' => $profile->id,
                    'reference_number' => SensitiveLogRedactor::identifier((string) $profile->reference_number),
                    'student_id' => SensitiveLogRedactor::identifier((string) $profile->student_id),
                    'previous_status' => $previousStatus,
                    'reason_encrypted' => Crypt::encryptString($profile->pending_reason),
                    'previous_verified_at' => optional($previousVerifiedAt)->toDateTimeString(),
                    'previous_approved_by_user_id' => $previousApprovedBy,
                    'previous_puptas_sync_status' => $previousPuptasStatus,
                    'preserved_puptas_synced_at' => optional($previousPuptasSyncedAt)->toDateTimeString(),
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);
        });

        return redirect()
            ->route('admin.health_records', ['tab' => 'pending_approval'])
            ->with('success', 'Student clearance revoked. The record is back in Pending Approval.');
    }

    public function updateStudentMedicalInformation(Request $request, $id)
    {
        $profile = HealthProfile::with('user')->findOrFail($id);
        $audience = $this->resolveAdminHealthProfileAudience($profile);
        abort_unless(in_array($audience, ['student', 'applicant'], true), 404);
        abort_unless(in_array($profile->user?->clinicAccountTypeKey(), ['student', 'applicant'], true), 404);
        abort_unless(!in_array($profile->pullout_status, [HealthProfile::PULLOUT_PENDING, HealthProfile::PULLOUT_COMPLETED], true), 404);

        $updates = $this->validatedMedicalInformationUpdates($request, false, $profile);
        $addressFields = ['street', 'barangay', 'municipality', 'province'];
        if (array_intersect($addressFields, array_keys($updates)) !== []) {
            $homeAddress = collect($addressFields)
                ->map(fn (string $field) => trim((string) ($updates[$field] ?? '')))
                ->filter()
                ->implode(', ');
            if (mb_strlen($homeAddress) > 255) {
                throw ValidationException::withMessages([
                    'medical_information.street' => 'The complete address must be 255 characters or fewer.',
                ]);
            }
            $updates['home_address'] = $homeAddress !== '' ? $homeAddress : null;
        }

        return $this->saveMedicalInformationUpdates(
            $request,
            HealthProfile::class,
            $profile->id,
            $updates,
            $audience,
            'admin.show_health',
            ['id' => $profile->id]
        );
    }

    public function updateEmployeeMedicalInformation(Request $request, EmployeeHealthProfile $employeeProfile)
    {
        $employeeProfile->loadMissing('user');
        $profileType = $this->employeeMedicalInformationProfileType($employeeProfile->user);
        abort_unless($profileType !== null, 404);

        $updates = $this->validatedMedicalInformationUpdates($request, true);
        $addressFields = ['street', 'barangay', 'municipality', 'province'];
        if (array_intersect($addressFields, array_keys($updates)) !== []) {
            $homeAddress = collect($addressFields)
                ->map(fn (string $field) => trim((string) ($updates[$field] ?? '')))
                ->filter()
                ->implode(', ');
            if (mb_strlen($homeAddress) > 255) {
                throw ValidationException::withMessages([
                    'medical_information.street' => 'The complete address must be 255 characters or fewer.',
                ]);
            }
            $updates['home_address'] = $homeAddress !== '' ? $homeAddress : null;
        }

        return $this->saveMedicalInformationUpdates(
            $request,
            EmployeeHealthProfile::class,
            $employeeProfile->id,
            $updates,
            strtolower($profileType),
            'admin.employee_health_profile.show',
            ['employeeProfile' => $employeeProfile->id]
        );
    }

    private function validatedMedicalInformationUpdates(Request $request, bool $employee, ?HealthProfile $studentProfile = null): array
    {
        $yesNo = ['nullable', 'string', Rule::in(['Yes', 'No'])];
        $booleanChoice = ['nullable', 'string', Rule::in(['Yes', 'No'])];
        $json = ['nullable', 'string', 'max:20000', 'json'];
        $text = ['nullable', 'string', 'max:5000'];
        $date = ['nullable', 'date'];
        $numeric = ['nullable', 'numeric', 'min:0', 'max:100000'];

        $fields = $employee ? [
            'birthday' => $date,
            'sex' => ['nullable', 'string', 'max:30'],
            'civil_status' => ['nullable', 'string', 'max:50'],
            'office' => ['nullable', 'string', 'max:255'],
            'contact_no' => ['nullable', 'string', 'max:50'],
            'street' => ['nullable', 'string', 'max:255'],
            'barangay' => ['nullable', 'string', 'max:120'],
            'municipality' => ['nullable', 'string', 'max:120'],
            'province' => ['nullable', 'string', 'max:120'],
            'emergency_contact_person' => ['nullable', 'string', 'max:255'],
            'emergency_contact_no' => ['nullable', 'string', 'max:50'],
            'past_medical_history' => $json,
            'past_medical_history_others' => $text,
            'family_history' => $json,
            'family_history_others' => $text,
            'has_disability' => $booleanChoice,
            'disability_type' => ['nullable', 'string', 'max:255'],
            'previous_hospitalization' => $booleanChoice,
            'previous_hospitalization_details' => $text,
            'operation_surgery' => $booleanChoice,
            'operation_surgery_details' => $text,
            'current_medications' => $text,
            'allergies' => $text,
            'cigarette_smoking' => $booleanChoice,
            'alcohol_drinking' => $booleanChoice,
            'traveled_abroad' => $booleanChoice,
            'vital_signs_distress_status' => ['nullable', 'string', 'max:255'],
            'height' => \App\Support\HeightMeasurement::rules(),
            'weight' => $numeric,
            'bmi' => $numeric,
            'bp' => ['nullable', 'string', 'max:50'],
            'hr' => $numeric,
            'rr' => $numeric,
            'temperature' => $numeric,
            'head_findings' => $json,
            'eyes_findings' => $json,
            'ears_findings' => $json,
            'throat_findings' => $json,
            'chest_lungs_findings' => $json,
            'chest_xray_result' => $text,
            'breast_findings' => $text,
            'heart_murmur' => ['nullable', 'string', 'max:255'],
            'heart_rhythm' => ['nullable', 'string', 'max:255'],
            'abdomen_findings' => $text,
            'genito_urinary_date_lmp' => $date,
            'extremities_findings' => $text,
            'vertebral_column_findings' => $text,
            'skin_findings' => $json,
            'scars_findings' => $text,
            'working_impression' => $text,
            'fit_status' => ['nullable', 'string', 'max:255'],
            'for_work_up' => $text,
            'referred_to' => $json,
            'referred_to_others' => $text,
            'follow_up_on' => $date,
        ] : [
            'student_number' => ['nullable', 'string', 'max:100'],
            'sex' => ['nullable', 'string', 'max:30'],
            'course_college' => ['nullable', 'string', 'max:255'],
            'course_code' => [
                'nullable',
                'string',
                'max:30',
                Rule::in(array_values(array_unique([
                    ...array_keys($this->medicalAssessmentCourseCatalog()),
                    ...array_filter([$studentProfile?->course_code]),
                ]))),
            ],
            'user_year' => ['nullable', 'string', 'max:30'],
            'user_section' => ['nullable', 'string', 'max:100'],
            'user_contact_no' => ['nullable', 'string', 'max:50'],
            'guardian_name' => ['nullable', 'string', 'max:255'],
            'cellphone' => ['nullable', 'string', 'max:50'],
            'landline' => ['nullable', 'string', 'max:50'],
            'street' => ['nullable', 'string', 'max:255'],
            'barangay' => ['nullable', 'string', 'max:120'],
            'municipality' => ['nullable', 'string', 'max:120'],
            'province' => ['nullable', 'string', 'max:120'],
            'zipcode' => ['nullable', 'regex:/^\d{4}$/'],
            'has_illness' => $yesNo,
            'medical_history' => $json,
            'other_illness' => $text,
            'blood_type' => ['nullable', 'string', Rule::in(['Unknown', 'Not Known', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'has_disability' => $yesNo,
            'disability_type' => ['required_if:medical_information.has_disability,Yes', 'nullable', 'string', Rule::in(['Physical', 'Visual', 'Hearing', 'Speech and Language', 'Intellectual', 'Psychosocial', 'Learning', 'Multiple Disabilities', 'Others'])],
            'other_disability_type' => ['nullable', 'string', 'max:255'],
            'no_allergies' => $booleanChoice,
            'known_allergies' => $yesNo,
            'food_allergies' => $text,
            'medicine_allergies' => $json,
            'other_med_allergies' => $text,
            'is_smoker' => $yesNo,
            'is_drinker' => $yesNo,
            'covid_vaccinated' => $yesNo,
            'vaccine_history' => $json,
            'covid_positive' => $yesNo,
            'covid_positive_date' => $date,
            'height' => \App\Support\HeightMeasurement::rules(8),
            'weight' => ['nullable', 'numeric', 'min:1', 'max:1000'],
            'blood_pressure' => ['nullable', 'string', 'regex:/^\d{2,3}\/\d{2,3}$/'],
            'pulse_rate' => ['nullable', 'integer', 'min:20', 'max:250'],
            'respiratory_rate' => ['nullable', 'integer', 'min:5', 'max:80'],
            'temperature' => ['nullable', 'numeric', 'min:30', 'max:45'],
            'assessment_date' => ['nullable', 'date', 'before_or_equal:today'],
            'med_assessment_remarks' => $text,
            'medical_condition_remarks' => $text,
            'doctor_name' => ['nullable', 'string', 'max:255'],
            'medical_certificate_issued_by' => ['nullable', 'string', 'max:255'],
            'med_cert_date' => $date,
            'medical_certificate_issued_at' => $date,
            'med_cert_findings' => ['nullable', 'string', 'max:1000'],
            'med_cert_findings_details' => $text,
            'chest_xray_result_text' => $text,
            'chest_xray_date' => $date,
            'xray_findings' => ['nullable', 'string', 'max:1000'],
            'xray_findings_details' => $text,
            'referral_details' => $json,
            'encode_remarks' => $text,
        ];

        $rules = ['medical_information' => ['required', 'array']];
        foreach ($fields as $key => $fieldRules) {
            $rules['medical_information.' . $key] = $fieldRules;
        }
        if (!$employee && $studentProfile) {
            $rules['medical_information.student_number'][] = Rule::unique('users', 'student_number')
                ->ignore($studentProfile->user_id);
            $rules['medical_information.student_number'][] = Rule::unique('health_profiles', 'student_number')
                ->ignore($studentProfile->id);
        }

        $validated = $request->validate($rules);
        $submitted = collect($validated['medical_information'] ?? [])->only(array_keys($fields));
        $booleanFields = $employee
            ? ['has_disability', 'previous_hospitalization', 'operation_surgery', 'cigarette_smoking', 'alcohol_drinking', 'traveled_abroad']
            : ['no_allergies'];
        $jsonFields = $employee
            ? ['past_medical_history', 'family_history', 'head_findings', 'eyes_findings', 'ears_findings', 'throat_findings', 'chest_lungs_findings', 'skin_findings', 'referred_to']
            : ['medical_history', 'medicine_allergies', 'vaccine_history', 'referral_details'];
        $updates = [];

        foreach ($submitted as $key => $value) {
            if ($key === 'height' && filled($value)) {
                $updates[$key] = rtrim(rtrim(\App\Support\HeightMeasurement::decimalFeet($value, $employee ? 10 : 8), '0'), '.');
                continue;
            }
            if (in_array($key, $booleanFields, true)) {
                $updates[$key] = $value === null || $value === '' ? null : $value === 'Yes';
                continue;
            }

            if (in_array($key, $jsonFields, true)) {
                if ($value === null || trim($value) === '') {
                    $updates[$key] = [];
                    continue;
                }

                $decoded = json_decode($value, true);
                if (!is_array($decoded)) {
                    throw ValidationException::withMessages([
                        'medical_information.' . $key => 'This value must be a JSON array or object.',
                    ]);
                }
                $updates[$key] = $decoded;
                continue;
            }

            $updates[$key] = is_string($value) && trim($value) === '' ? null : $value;
        }

        if (!$employee && array_key_exists('course_code', $updates)
            && (string) $updates['course_code'] !== (string) $studentProfile?->course_code) {
            $updates['course_college'] = $this->medicalAssessmentCourseCatalog()[$updates['course_code'] ?? ''] ?? null;
        }

        if (!$employee) {
            if (isset($updates['vaccine_history']) && is_array($updates['vaccine_history'])) {
                $this->validateMedicalInformationVaccineHistory($updates['vaccine_history']);
            }

            if (($submitted['has_illness'] ?? null) === 'No') {
                $updates['medical_history'] = [];
                $updates['other_illness'] = null;
            } elseif (array_key_exists('medical_history', $updates)) {
                $medicalHistory = $updates['medical_history'];
                if (!array_is_list($medicalHistory) || collect($medicalHistory)->contains(fn ($condition) => !is_string($condition))) {
                    throw ValidationException::withMessages([
                        'medical_information.medical_history' => 'Select one or more valid medical conditions.',
                    ]);
                }

                $hasOtherIllness = collect($medicalHistory)->contains(fn ($condition) => strcasecmp($condition, 'Others') === 0);
                $otherIllness = $submitted->has('other_illness')
                    ? trim((string) ($updates['other_illness'] ?? ''))
                    : trim((string) ($studentProfile?->other_illness ?? ''));
                if ($hasOtherIllness && $otherIllness === '') {
                    throw ValidationException::withMessages([
                        'medical_information.other_illness' => 'Enter the other illness or medical condition.',
                    ]);
                }

                $updates['medical_history'] = array_values(array_filter(
                    $medicalHistory,
                    fn ($condition) => strcasecmp($condition, 'Others') !== 0
                ));
                $updates['other_illness'] = $hasOtherIllness ? $otherIllness : null;
            } elseif ($submitted->has('other_illness')) {
                $currentMedicalHistory = is_array($studentProfile?->medical_history) ? $studentProfile->medical_history : [];
                $hasOtherIllness = collect($currentMedicalHistory)->contains(
                    fn ($condition) => is_string($condition) && strcasecmp($condition, 'Others') === 0
                );
                if (!$hasOtherIllness) {
                    $updates['other_illness'] = null;
                } elseif (trim((string) ($updates['other_illness'] ?? '')) === '') {
                    throw ValidationException::withMessages([
                        'medical_information.other_illness' => 'Enter the other illness or medical condition.',
                    ]);
                }
            }

            if (($submitted['known_allergies'] ?? null) === 'No') {
                $updates['food_allergies'] = null;
                $updates['medicine_allergies'] = [];
                $updates['other_med_allergies'] = null;
            } elseif (array_key_exists('medicine_allergies', $updates)) {
                $medicineAllergies = $updates['medicine_allergies'];
                if (!array_is_list($medicineAllergies) || collect($medicineAllergies)->contains(fn ($medicine) => !is_string($medicine))) {
                    throw ValidationException::withMessages([
                        'medical_information.medicine_allergies' => 'Select one or more valid medicine allergies.',
                    ]);
                }

                $updates['medicine_allergies'] = array_values(array_filter(
                    $medicineAllergies,
                    fn ($medicine) => strcasecmp($medicine, 'Others') !== 0
                ));
            }

            if (($submitted['disability_type'] ?? null) === 'Others') {
                $otherDisabilityType = trim((string) ($submitted['other_disability_type'] ?? ''));
                if ($otherDisabilityType === '') {
                    throw ValidationException::withMessages([
                        'medical_information.other_disability_type' => 'Enter the disability type.',
                    ]);
                }
                $updates['disability_type'] = $otherDisabilityType;
            } elseif (array_key_exists('disability_type', $updates)) {
                $updates['disability_type'] = $updates['disability_type'] ?: null;
            }
            unset($updates['other_disability_type']);

            if (($submitted['has_disability'] ?? null) === 'No') {
                $updates['disability_type'] = null;
            }

            if (($submitted['covid_vaccinated'] ?? null) === 'No') {
                $updates['vaccine_history'] = [];
            }

            if ($submitted->has('known_allergies')) {
                $knownAllergies = $submitted['known_allergies'];
                $updates['no_allergies'] = $knownAllergies === null || $knownAllergies === ''
                    ? null
                    : $knownAllergies === 'No';
                unset($updates['known_allergies']);
            }
            if (array_key_exists('doctor_name', $updates)) {
                $updates['medical_certificate_issued_by'] = $updates['doctor_name'];
            }
            if (array_key_exists('med_cert_date', $updates)) {
                $updates['medical_certificate_issued_at'] = $updates['med_cert_date'];
            }
        }

        return $updates;
    }

    private function validateMedicalInformationVaccineHistory(array $history): void
    {
        $doseLabels = [
            'first_dose' => '1st Dose',
            'second_dose' => '2nd Dose',
            'booster_1' => 'Booster 1',
            'booster_2' => 'Booster 2',
        ];
        $errors = [];
        $dates = [];

        foreach ($doseLabels as $key => $label) {
            $dose = $history[$key] ?? [];
            if (!is_array($dose)) {
                $errors["medical_information.vaccine_history.{$key}"] = "Enter valid {$label} details.";
                continue;
            }

            $brand = trim((string) ($dose['brand'] ?? ''));
            $date = trim((string) ($dose['date'] ?? ''));
            if (($brand === '') !== ($date === '')) {
                $errors["medical_information.vaccine_history.{$key}.date"] = "Enter both the vaccine brand and date for {$label}, or leave both blank.";
                continue;
            }
            if ($brand === '') {
                continue;
            }
            if (mb_strlen($brand) > 100) {
                $errors["medical_information.vaccine_history.{$key}.brand"] = "The {$label} vaccine brand must be 100 characters or fewer.";
            }

            try {
                $parsedDate = Carbon::parse($date)->startOfDay();
                if ($parsedDate->lt(Carbon::parse('2021-03-01')) || $parsedDate->gt(today())) {
                    $errors["medical_information.vaccine_history.{$key}.date"] = "Enter a valid {$label} date from March 1, 2021 through today.";
                    continue;
                }
            } catch (\Throwable) {
                $errors["medical_information.vaccine_history.{$key}.date"] = "Enter a valid {$label} date.";
                continue;
            }

            if (isset($dates[$date])) {
                $errors["medical_information.vaccine_history.{$key}.date"] = "{$label} cannot use the same date as {$dates[$date]}.";
            }
            $dates[$date] = $label;
        }

        $orderedDoseKeys = array_keys($doseLabels);
        for ($index = 1; $index < count($orderedDoseKeys); $index++) {
            $previousKey = $orderedDoseKeys[$index - 1];
            $currentKey = $orderedDoseKeys[$index];
            $previousDate = trim((string) ($history[$previousKey]['date'] ?? ''));
            $currentDate = trim((string) ($history[$currentKey]['date'] ?? ''));
            if ($previousDate === '' || $currentDate === '' || isset($errors["medical_information.vaccine_history.{$currentKey}.date"])) {
                continue;
            }

            try {
                if (Carbon::parse($currentDate)->startOfDay()->lt(Carbon::parse($previousDate)->addWeeks(2)->startOfDay())) {
                    $errors["medical_information.vaccine_history.{$currentKey}.date"] = $doseLabels[$currentKey] . ' must be at least 2 weeks after ' . $doseLabels[$previousKey] . '.';
                }
            } catch (\Throwable) {
                // The date-specific validation above reports malformed dates.
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function saveMedicalInformationUpdates(
        Request $request,
        string $profileClass,
        int $profileId,
        array $updates,
        string $profileType,
        string $redirectRoute,
        array $routeParameters
    ) {
        $actor = Auth::guard('admin')->user();
        $updatedFields = DB::transaction(function () use ($request, $profileClass, $profileId, $updates, $profileType, $actor): array {
            $profile = $profileClass::query()->lockForUpdate()->findOrFail($profileId);
            $isStudentProfile = $profileClass === HealthProfile::class;
            $courseCodeSelected = $isStudentProfile && array_key_exists('course_code', $updates);
            $user = $isStudentProfile
                ? User::query()->lockForUpdate()->find($profile->user_id)
                : null;
            if ($isStudentProfile) {
                abort_unless($user, 404);
            }

            $profileUpdates = collect($updates)
                ->except(['user_contact_no', 'user_year', 'user_section'])
                ->all();
            $changedProfileUpdates = collect($profileUpdates)
                ->reject(fn ($value, string $field): bool => $this->medicalInformationValuesAreEquivalent(
                    $field,
                    $profile->getAttribute($field),
                    $value
                ))
                ->all();

            $userFieldMap = $isStudentProfile ? [
                'student_number' => ['column' => 'student_number', 'audit' => 'student_number'],
                'course_college' => ['column' => 'course', 'audit' => 'course_college'],
                'sex' => ['column' => 'gender', 'audit' => 'sex'],
                'user_contact_no' => ['column' => 'contact_no', 'audit' => 'user_contact_no'],
                'user_year' => ['column' => 'year', 'audit' => 'user_year'],
                'user_section' => ['column' => 'section', 'audit' => 'user_section'],
            ] : [];
            $changedUserUpdates = [];
            $userPreviousValues = [];
            $userAuditFields = [];
            foreach ($userFieldMap as $inputField => $mapping) {
                if (!array_key_exists($inputField, $updates)) {
                    continue;
                }

                $currentValue = $user->getAttribute($mapping['column']);
                $nextValue = $updates[$inputField];
                if ($this->medicalInformationValuesAreEquivalent($mapping['audit'], $currentValue, $nextValue)) {
                    continue;
                }

                $changedUserUpdates[$mapping['column']] = $nextValue;
                if ($courseCodeSelected && $inputField === 'course_college') {
                    continue;
                }
                $userPreviousValues[$mapping['audit']] = $currentValue;
                $userAuditFields[] = $mapping['audit'];
            }

            $profileAuditFields = array_values(array_diff(array_keys($changedProfileUpdates), ['home_address']));
            if ($courseCodeSelected) {
                $profileAuditFields = array_values(array_diff($profileAuditFields, ['course_college']));
            }
            $changedFields = array_values(array_unique([...$profileAuditFields, ...$userAuditFields]));

            if ($changedFields === []) {
                if (array_key_exists('home_address', $changedProfileUpdates)) {
                    $profile->fill(['home_address' => $changedProfileUpdates['home_address']]);
                    $profile->save();
                }
                return [];
            }

            $previousValues = [];
            foreach ($changedFields as $field) {
                $value = array_key_exists($field, $changedProfileUpdates)
                    ? $profile->getAttribute($field)
                    : ($userPreviousValues[$field] ?? null);
                if ($field === 'no_allergies') {
                    $value = $value === null ? null : ($value ? 'No' : 'Yes');
                } elseif ($value instanceof \DateTimeInterface) {
                    $value = $value->format('Y-m-d');
                }
                $previousValues[$field] = $value;
            }

            if ($changedProfileUpdates !== []) {
                $profile->fill($changedProfileUpdates);
                $profile->save();
            }
            if ($changedUserUpdates !== []) {
                $user->forceFill($changedUserUpdates);
                $user->save();
            }
            $typeLabel = match ($profileType) {
                'faculty' => 'Faculty',
                'admin' => 'Admin',
                'applicant' => 'Applicant',
                default => 'Student',
            };
            $updatedFieldLabels = $this->medicalInformationFieldLabels($changedFields);
            $updatedValues = [];
            foreach ($changedFields as $field) {
                $mapping = $userFieldMap[$field] ?? null;
                $value = $mapping
                    ? $user->getAttribute($mapping['column'])
                    : $profile->getAttribute($field);
                if ($field === 'no_allergies') {
                    $value = $value === null ? null : ($value ? 'No' : 'Yes');
                } elseif ($value instanceof \DateTimeInterface) {
                    $value = $value->format('Y-m-d');
                }
                $updatedValues[$field] = $value;
            }
            $serializedUpdatedValues = json_encode(
                $updatedValues,
                JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
            );

            ActivityLog::create([
                'user_id' => $actor?->id,
                'user_name' => $actor?->name ?? $actor?->email ?? 'System',
                'user_role' => strtolower((string) ($actor?->user_role ?? '')),
                'action' => $typeLabel . ' Medical Information Updated',
                'module' => 'Health Records',
                'event_type' => strtolower($profileType) . '_medical_information_updated',
                'description' => 'Medical information was updated for ' . strtolower($typeLabel)
                    . ' health profile #' . $profileId . '. Updated fields: '
                    . implode(', ', $updatedFieldLabels) . '.',
                'route_name' => optional($request->route())->getName(),
                'http_method' => 'PUT',
                'request_path' => '/' . ltrim((string) $request->path(), '/'),
                'status_code' => 200,
                'subject_type' => $profileClass,
                'subject_id' => (string) $profileId,
                'metadata' => [
                    'profile_type' => $profileType,
                    'updated_fields' => $changedFields,
                    'updated_field_labels' => $updatedFieldLabels,
                    'updated_values_encrypted' => Crypt::encryptString($serializedUpdatedValues ?: '{}'),
                    'previous_values_encrypted' => Crypt::encryptString(
                        json_encode($previousValues, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}'
                    ),
                    'clearance_status_unchanged' => true,
                    'uploaded_documents_unchanged' => true,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);

            return $changedFields;
        });

        $pendingHealthFormPdfRefreshed = false;
        $pendingHealthFormPdfWarning = null;
        if ($updatedFields !== [] && $profileClass === HealthProfile::class) {
            try {
                $refreshedSubmission = app(HealthFormPdfSnapshotService::class)
                    ->refreshExistingSnapshot(HealthProfile::with('user')->findOrFail($profileId));
                $pendingHealthFormPdfRefreshed = $refreshedSubmission !== null;
            } catch (\Throwable $exception) {
                logger()->warning('Student health information was saved, but its pending Health Form PDF could not be refreshed.', [
                    'health_profile_id' => $profileId,
                    'exception_type' => get_class($exception),
                ]);
                $pendingHealthFormPdfWarning = 'Your changes were saved, but the pending Health Form PDF could not be refreshed. Please retry before approval.';
            }
        }

        $message = $updatedFields === []
            ? 'No medical information changes to save.'
            : ($pendingHealthFormPdfRefreshed
                ? 'Medical information and the pending Health Form PDF updated successfully.'
                : 'Medical information updated successfully.');

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $pendingHealthFormPdfWarning ?: $message,
                'updated_fields' => $updatedFields,
                'pending_health_form_pdf_refreshed' => $pendingHealthFormPdfRefreshed,
                'warning' => $pendingHealthFormPdfWarning,
            ]);
        }

        return redirect()->route($redirectRoute, $routeParameters)
            ->with($pendingHealthFormPdfWarning ? 'error' : 'success', $pendingHealthFormPdfWarning ?: $message);
    }

    private function medicalInformationValuesAreEquivalent(string $field, mixed $current, mixed $next): bool
    {
        $jsonFields = [
            'medical_history', 'medicine_allergies', 'vaccine_history', 'referral_details',
            'past_medical_history', 'family_history', 'head_findings', 'eyes_findings',
            'ears_findings', 'throat_findings', 'chest_lungs_findings', 'skin_findings', 'referred_to',
        ];
        if (in_array($field, $jsonFields, true)) {
            $normalizeJson = function (mixed $value) use (&$normalizeJson): mixed {
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    $value = json_last_error() === JSON_ERROR_NONE ? $decoded : trim($value);
                }

                if ($value === null || $value === '') {
                    return [];
                }

                if (!is_array($value)) {
                    return $value;
                }

                if (!array_is_list($value)) {
                    ksort($value);
                }

                foreach ($value as $key => $item) {
                    $value[$key] = $normalizeJson($item);
                }

                return $value;
            };

            return json_encode($normalizeJson($current)) === json_encode($normalizeJson($next));
        }

        $dateFields = [
            'birthday', 'covid_positive_date', 'assessment_date', 'med_cert_date',
            'medical_certificate_issued_at', 'chest_xray_date', 'genito_urinary_date_lmp', 'follow_up_on',
        ];
        if (in_array($field, $dateFields, true)) {
            $normalizeDate = static function (mixed $value): ?string {
                if ($value === null || trim((string) $value) === '') {
                    return null;
                }

                try {
                    return Carbon::parse($value)->format('Y-m-d');
                } catch (\Throwable) {
                    return trim((string) $value);
                }
            };

            return $normalizeDate($current) === $normalizeDate($next);
        }

        $booleanFields = [
            'no_allergies', 'has_disability', 'previous_hospitalization', 'operation_surgery',
            'cigarette_smoking', 'alcohol_drinking', 'traveled_abroad',
        ];
        if (in_array($field, $booleanFields, true)) {
            $normalizeBoolean = static function (mixed $value): ?bool {
                if ($value === null || $value === '') {
                    return null;
                }

                if (is_bool($value)) {
                    return $value;
                }

                return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                    ?? (bool) $value;
            };

            return $normalizeBoolean($current) === $normalizeBoolean($next);
        }

        $numericFields = ['weight', 'bmi', 'hr', 'rr', 'temperature', 'pulse_rate', 'respiratory_rate'];
        if (in_array($field, $numericFields, true)) {
            $normalizeNumber = static function (mixed $value): ?string {
                if ($value === null || trim((string) $value) === '') {
                    return null;
                }

                if (!is_numeric($value)) {
                    return trim((string) $value);
                }

                $normalized = rtrim(rtrim(number_format((float) $value, 10, '.', ''), '0'), '.');

                return $normalized === '' || $normalized === '-0' ? '0' : $normalized;
            };

            return $normalizeNumber($current) === $normalizeNumber($next);
        }

        $normalizeValue = static function (mixed $value): ?string {
            if ($value instanceof \DateTimeInterface) {
                return $value->format('Y-m-d H:i:s');
            }

            $value = trim((string) ($value ?? ''));

            return $value === '' ? null : $value;
        };

        return $normalizeValue($current) === $normalizeValue($next);
    }

    public function requestHealthProfilePullout(Request $request, $id)
    {
        $actor = Auth::user();
        abort_unless($actor && $actor->hasRole(User::ROLE_SUPERADMIN), 403);

        $validated = $request->validate([
            'pullout_reason' => ['required', 'string', 'max:255'],
            'pullout_request_remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $profile = DB::transaction(function () use ($id, $validated, $actor) {
            $profile = HealthProfile::with('user')->lockForUpdate()->findOrFail($id);
            $clearanceStatus = trim((string) $profile->clearance_status);

            if (!in_array($clearanceStatus, ['Issued', 'Fully Cleared'], true)) {
                throw ValidationException::withMessages([
                    'pullout_reason' => 'Only approved health records can be requested for pullout.',
                ]);
            }

            if (in_array($profile->pullout_status, [
                HealthProfile::PULLOUT_PENDING,
                HealthProfile::PULLOUT_COMPLETED,
            ], true)) {
                throw ValidationException::withMessages([
                    'pullout_reason' => 'This health record already has an active pullout workflow.',
                ]);
            }

            if ((int) $profile->user_id === (int) $actor->id) {
                throw ValidationException::withMessages([
                    'pullout_reason' => 'You cannot pull out your own clinic system account.',
                ]);
            }

            $previousUserStatus = $this->blockHealthProfileUserAccess($profile);

            $profile->forceFill([
                'pullout_status' => HealthProfile::PULLOUT_COMPLETED,
                'pullout_reason' => trim((string) $validated['pullout_reason']),
                'pullout_request_remarks' => trim((string) ($validated['pullout_request_remarks'] ?? '')) ?: null,
                'pullout_requested_by_user_id' => $actor?->id,
                'pullout_requested_at' => now(),
                'pullout_reference' => null,
                'pullout_completion_remarks' => null,
                'pullout_completed_by_user_id' => $actor->id,
                'pullout_completed_at' => now(),
                'pullout_previous_user_status' => $previousUserStatus,
                'pullout_restore_reason' => null,
                'pullout_restored_by_user_id' => null,
                'pullout_restored_at' => null,
            ])->save();

            return $profile->fresh('user');
        });

        $this->logHealthProfilePulloutActivity(
            $request,
            $profile,
            'Health Profile Marked as Pulled Out',
            'health_profile_pulled_out',
            'Health profile #' . $profile->id . ' was directly marked as pulled out by a Super Admin. No medical data or files were deleted.',
            ['reason_provided' => filled($profile->pullout_reason), 'direct_superadmin_action' => true]
        );

        if ($profile->user) {
            app(StudentNotificationMailer::class)->sendHealthRecordNotice($profile->user, 'pulled_out');
        }

        return redirect()->route('reports.pulled-out-records.show', $profile)
            ->with('success', 'Health record and clinic system access were marked as pulled out.');
    }

    public function completeHealthProfilePullout(Request $request, $id)
    {
        $actor = Auth::user();
        abort_unless($actor && $actor->hasRole(User::ROLE_SUPERADMIN), 403);

        $validated = $request->validate([
            'pullout_reference' => ['nullable', 'string', 'max:120'],
            'pullout_completion_remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $profile = DB::transaction(function () use ($id, $validated, $actor) {
            $profile = HealthProfile::with('user')->lockForUpdate()->findOrFail($id);

            if ($profile->pullout_status !== HealthProfile::PULLOUT_PENDING) {
                throw ValidationException::withMessages([
                    'pullout_reference' => 'Only a pending pullout request can be marked as pulled out.',
                ]);
            }

            $previousUserStatus = $this->blockHealthProfileUserAccess($profile);

            $profile->forceFill([
                'pullout_status' => HealthProfile::PULLOUT_COMPLETED,
                'pullout_reference' => trim((string) ($validated['pullout_reference'] ?? '')) ?: null,
                'pullout_completion_remarks' => trim((string) ($validated['pullout_completion_remarks'] ?? '')) ?: null,
                'pullout_completed_by_user_id' => $actor->id,
                'pullout_completed_at' => now(),
                'pullout_previous_user_status' => $previousUserStatus,
            ])->save();

            return $profile->fresh('user');
        });

        $this->logHealthProfilePulloutActivity(
            $request,
            $profile,
            'Health Profile Marked as Pulled Out',
            'health_profile_pulled_out',
            'Health profile #' . $profile->id . ' was manually marked as pulled out after external coordination. No medical data or files were deleted.',
            ['pullout_reference' => SensitiveLogRedactor::identifier((string) $profile->pullout_reference)]
        );

        if ($profile->user) {
            app(StudentNotificationMailer::class)->sendHealthRecordNotice($profile->user, 'pulled_out');
        }

        return redirect()->route('reports.pulled-out-records.show', $profile)
            ->with('success', 'Health record and clinic system access were marked as pulled out.');
    }

    public function restoreHealthProfilePullout(Request $request, $id)
    {
        $actor = Auth::user();
        abort_unless($actor && $actor->hasRole(User::ROLE_SUPERADMIN), 403);

        $restoreReasonOptions = [
            'pullout_error' => 'Record was pulled out in error',
            'owner_request' => 'Record owner requested restoration',
            'issue_resolved' => 'The pullout concern has been resolved',
            'eligibility_confirmed' => 'Clinic access eligibility was confirmed',
        ];
        if (array_key_exists('pullout_restore_reason_option', $request->all())) {
            $request->merge([
                'pullout_restore_reason_other' => trim((string) $request->input('pullout_restore_reason_other', '')),
            ]);
            $validated = $request->validate([
                'pullout_restore_reason_option' => ['required', 'string', Rule::in(array_merge(array_keys($restoreReasonOptions), ['other']))],
                'pullout_restore_reason_other' => ['required_if:pullout_restore_reason_option,other', 'nullable', 'string', 'max:2000'],
            ]);

            $reasonOption = $validated['pullout_restore_reason_option'];
            $restoreReason = $reasonOption === 'other'
                ? 'Other: ' . $validated['pullout_restore_reason_other']
                : $restoreReasonOptions[$reasonOption];
        } else {
            $validated = $request->validate([
                'pullout_restore_reason' => ['required', 'string', 'max:2000'],
            ]);
            $restoreReason = trim((string) $validated['pullout_restore_reason']);
        }

        $profile = DB::transaction(function () use ($id, $restoreReason, $actor) {
            $profile = HealthProfile::with('user')->lockForUpdate()->findOrFail($id);

            if ($profile->pullout_status !== HealthProfile::PULLOUT_COMPLETED) {
                throw ValidationException::withMessages([
                    'pullout_restore_reason' => 'Only a pulled-out health record can be restored.',
                ]);
            }

            $this->restoreHealthProfileUserAccess($profile);

            $profile->forceFill([
                'pullout_status' => HealthProfile::PULLOUT_RESTORED,
                'pullout_restore_reason' => $restoreReason,
                'pullout_restored_by_user_id' => $actor->id,
                'pullout_restored_at' => now(),
            ])->save();

            return $profile->fresh('user');
        });

        $this->logHealthProfilePulloutActivity(
            $request,
            $profile,
            'Pulled-Out Health Profile Restored',
            'health_profile_pullout_restored',
            'Health profile #' . $profile->id . ' was restored to active access. Its original clearance and medical data were preserved.',
            ['restore_reason_provided' => filled($profile->pullout_restore_reason)]
        );

        if ($profile->user) {
            app(StudentNotificationMailer::class)->sendHealthRecordNotice($profile->user, 'pullout_restored');
        }

        return redirect()->route('reports.pulled-out-records')
            ->with('success', 'Health record and clinic system access were restored.');
    }

    private function blockHealthProfileUserAccess(HealthProfile $profile): string
    {
        $user = $profile->user_id
            ? User::query()->lockForUpdate()->find($profile->user_id)
            : null;
        $previousStatus = strtolower(trim((string) ($user?->status ?? 'active')));
        $previousStatus = in_array($previousStatus, ['active', 'inactive'], true)
            ? $previousStatus
            : 'active';

        if (!$user) {
            return $previousStatus;
        }

        if (Schema::hasColumn('users', 'status')) {
            $user->status = 'inactive';
        }
        if (Schema::hasColumn('users', 'remember_token')) {
            $user->remember_token = null;
        }
        $user->save();

        if (Schema::hasTable('personal_access_tokens')) {
            DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->where('tokenable_id', $user->id)
                ->delete();
        }

        return $previousStatus;
    }

    private function restoreHealthProfileUserAccess(HealthProfile $profile): void
    {
        if (!$profile->user_id) {
            return;
        }

        $user = User::query()->lockForUpdate()->find($profile->user_id);
        if (!$user || !Schema::hasColumn('users', 'status')) {
            return;
        }

        $previousStatus = strtolower(trim((string) ($profile->pullout_previous_user_status ?? 'active')));
        $user->status = in_array($previousStatus, ['active', 'inactive'], true)
            ? $previousStatus
            : 'active';
        $user->save();
    }

    public function updateHealthFormSubmissionStatus(Request $request, HealthFormSubmission $submission)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([
                HealthFormSubmission::STATUS_SUBMITTED,
                HealthFormSubmission::STATUS_APPROVED,
                HealthFormSubmission::STATUS_NEEDS_CORRECTION,
            ])],
        ]);

        $targetStatus = $validated['status'];
        $updatedSubmission = DB::transaction(function () use ($submission, $targetStatus) {
            $updatedSubmission = HealthFormSubmission::query()
                ->lockForUpdate()
                ->findOrFail($submission->id);
            $newHealthFormRequest = HealthProfileCorrectionRequest::query()
                ->where('health_form_submission_id', $updatedSubmission->id)
                ->where('type', HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM)
                ->lockForUpdate()
                ->first();

            if (($updatedSubmission->approved_at || strcasecmp((string) $updatedSubmission->status, HealthFormSubmission::STATUS_APPROVED) === 0)
                && $targetStatus === HealthFormSubmission::STATUS_APPROVED) {
                return $updatedSubmission;
            }

            if (($updatedSubmission->approved_at || strcasecmp((string) $updatedSubmission->status, HealthFormSubmission::STATUS_APPROVED) === 0)
                && $targetStatus !== HealthFormSubmission::STATUS_APPROVED) {
                throw ValidationException::withMessages([
                    'status' => 'An approved Health Form version cannot be moved back. Submit a new correction or Health Form request instead.',
                ]);
            }

            if ($newHealthFormRequest && $targetStatus === HealthFormSubmission::STATUS_APPROVED) {
                if ($updatedSubmission->status !== HealthFormSubmission::STATUS_SUBMITTED
                    || !$updatedSubmission->submitted_at
                    || !$updatedSubmission->profile_snapshot) {
                    throw ValidationException::withMessages([
                        'status' => 'This requested Health Form must be submitted with a saved snapshot before it can be approved.',
                    ]);
                }

                $profile = HealthProfile::query()->lockForUpdate()->findOrFail($updatedSubmission->health_profile_id);
                $user = User::query()->lockForUpdate()->findOrFail($updatedSubmission->user_id);
                $updatedSubmission->forceFill([
                    'status' => HealthFormSubmission::STATUS_APPROVED,
                    'approved_at' => now(),
                    'approved_by_user_id' => Auth::guard('admin')->id() ?: Auth::id(),
                    'status_changed_by_user_id' => Auth::guard('admin')->id() ?: Auth::id(),
                ]);

                app(HealthProfileSnapshotService::class)->promoteApprovedSubmission(
                    $profile,
                    $updatedSubmission,
                    $user,
                    Auth::guard('admin')->id() ?: Auth::id()
                );

                app(HealthFormPdfSnapshotService::class)->saveApprovedSnapshot($profile->fresh('user'), $user, null, null, $updatedSubmission);

                $newHealthFormRequest->forceFill([
                    'status' => HealthProfileCorrectionRequest::STATUS_APPROVED,
                    'reviewed_at' => now(),
                    'reviewed_by_user_id' => Auth::guard('admin')->id() ?: Auth::id(),
                ])->save();

                return $updatedSubmission->fresh();
            }

            $updatedSubmission->status = $targetStatus;
            $updatedSubmission->status_changed_by_user_id = Auth::guard('admin')->id() ?: Auth::id();
            if ($targetStatus === HealthFormSubmission::STATUS_APPROVED) {
                $updatedSubmission->approved_at = now();
                $updatedSubmission->approved_by_user_id = Auth::guard('admin')->id() ?: Auth::id();
                if ($updatedSubmission->healthProfile && $updatedSubmission->user) {
                    app(HealthFormPdfSnapshotService::class)->saveApprovedSnapshot(
                        $updatedSubmission->healthProfile,
                        $updatedSubmission->user,
                        $updatedSubmission->category,
                        $updatedSubmission->remarks,
                        $updatedSubmission
                    );
                    $updatedSubmission->refresh();
                }
            } else {
                $updatedSubmission->approved_at = null;
            }
            $updatedSubmission->save();

            return $updatedSubmission->fresh();
        });

        $this->logActivity(
            'Health Form Submission Status Updated',
            'Updated Health Form submission #' . $updatedSubmission->id . ' to ' . str_replace('_', ' ', $updatedSubmission->status) . '.',
            'Health Records',
            'ACTION'
        );

        return back()->with('success', 'Health Form submission status updated.');
    }

    public function showHealthFormSubmissionPdf(HealthFormSubmission $submission)
    {
        $path = ltrim((string) $submission->pdf_path, '/');
        $path = preg_replace('#^(?:public/)?storage/#', '', $path) ?? $path;
        abort_if($path === '' || !$this->healthFiles()->exists($path), 404, 'Saved Health Form PDF not found.');

        return $this->healthFiles()->fileResponse($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . str_replace('"', '', basename($path)) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    private function logHealthProfilePulloutActivity(
        Request $request,
        HealthProfile $profile,
        string $action,
        string $eventType,
        string $description,
        array $metadata = []
    ): void {
        $actor = Auth::user();

        ActivityLog::create([
            'user_id' => $actor?->id,
            'user_name' => $actor?->name ?? $actor?->email ?? 'System',
            'user_role' => strtolower((string) ($actor?->user_role ?? '')),
            'action' => $action,
            'module' => 'Health Records',
            'event_type' => $eventType,
            'description' => $description,
            'route_name' => optional($request->route())->getName(),
            'http_method' => 'POST',
            'request_path' => '/' . ltrim((string) $request->path(), '/'),
            'status_code' => 200,
            'subject_type' => HealthProfile::class,
            'subject_id' => (string) $profile->id,
            'metadata' => array_merge([
                'health_profile_id' => $profile->id,
                'user_id' => $profile->user_id,
                'reference_number' => SensitiveLogRedactor::identifier((string) $profile->reference_number),
                'pullout_status' => $profile->pullout_status,
                'reason_encrypted' => filled($eventType === 'health_profile_pullout_restored' ? $profile->pullout_restore_reason : $profile->pullout_reason)
                    ? Crypt::encryptString((string) ($eventType === 'health_profile_pullout_restored' ? $profile->pullout_restore_reason : $profile->pullout_reason))
                    : null,
                'remarks_encrypted' => $eventType === 'health_profile_pulled_out' && filled($profile->pullout_request_remarks)
                    ? Crypt::encryptString((string) $profile->pullout_request_remarks)
                    : null,
            ], $metadata),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);
    }

    public function showHealthFormSubmissionDocument(HealthFormSubmission $submission, string $document)
    {
        $employeeDocumentFields = [
            'student_photo',
            'health_declaration',
            'medical_certificate',
            'chest_xray_document',
            'pwd_id_proof',
        ];
        $isEmployeeSubmission = filled($submission->employee_health_profile_id);
        abort_unless(
            $isEmployeeSubmission
                ? in_array($document, $employeeDocumentFields, true)
                : in_array($document, HealthProfileSnapshotService::DOCUMENT_FIELDS, true),
            404
        );

        $profileData = $submission->snapshotProfile();
        if ($isEmployeeSubmission) {
            if ($profileData === []) {
                $profileData = $submission->employeeHealthProfile?->attributesToArray() ?? [];
            }

            $path = $document === 'student_photo'
                ? ($profileData['student_photo'] ?? $profileData['employee_photo'] ?? '')
                : ($profileData[$document] ?? '');
            $path = ltrim((string) $path, '/');
            $path = preg_replace('#^(?:public/)?storage/#', '', $path) ?? $path;
            abort_if($path === '' || !$this->healthFiles()->exists($path), 404, 'Historical document not found.');

            $disk = $this->healthFiles();
            $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';

            return $disk->fileResponse($path, [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'inline; filename="' . str_replace('"', '', basename($path)) . '"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
            ]);
        }

        if ($profileData === []) {
            $latestSubmission = HealthFormSubmission::query()
                ->where('user_id', $submission->user_id)
                ->whereIn('status', [
                    HealthFormSubmission::STATUS_SUBMITTED,
                    HealthFormSubmission::STATUS_APPROVED,
                    HealthFormSubmission::STATUS_NEEDS_CORRECTION,
                ])
                ->latest('submitted_at')
                ->latest('approved_at')
                ->latest('id')
                ->first();

            if ($latestSubmission && (int) $latestSubmission->id === (int) $submission->id) {
                $profileData = $submission->healthProfile?->attributesToArray() ?? [];
            }
        }

        if ($document === 'health_declaration') {
            $user = $submission->user ?? optional($submission->healthProfile)->user;
            $healthProfile = $submission->healthProfile;

            $path = ltrim((string) ($profileData[$document] ?? optional($healthProfile)->health_declaration ?? ''), '/');
            $path = preg_replace('#^(?:public/)?storage/#', '', $path) ?? $path;
            if ($path !== '' && $this->healthFiles()->exists($path)) {
                $disk = $this->healthFiles();
                $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';

                return $disk->fileResponse($path, [
                    'Content-Type' => $mimeType,
                    'Content-Disposition' => 'inline; filename="' . str_replace('"', '', basename($path)) . '"',
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                    'Pragma' => 'no-cache',
                ]);
            }

            $categorySelected = trim((string) ($submission->category ?: optional($healthProfile)->health_form_category ?: ''));
            abort_unless($this->shouldGenerateStudentDeclarationTemplate(
                $healthProfile,
                $categorySelected,
                (string) ($profileData['reference_number'] ?? optional($healthProfile)->reference_number ?? '')
            ), 404, 'Historical document not found.');

            if ($categorySelected === '') {
                $categorySelected = 'Student';
            }
            $declarationPurpose = $this->studentDeclarationPurposeText($categorySelected, $user?->student_type);
            $purposeUnderline1 = $declarationPurpose['purpose'];
            $purposeUnderline2 = $declarationPurpose['endorsement'];

            $studentFullName = trim(implode(' ', array_filter([
                $user?->first_name,
                $user?->middle_name,
                $user?->last_name,
                $user?->suffix_name,
            ]))) ?: ($user?->name ?? '');

            $digitalSignaturePath = ltrim((string) ($profileData['digital_signature'] ?? optional($healthProfile)->digital_signature ?? ''), '/');
            $studentSignatureSrc = $digitalSignaturePath !== '' && $this->healthFiles()->exists($digitalSignaturePath)
                ? app(\App\Services\StoredImageDataUri::class)->fromStorage($digitalSignaturePath)
                : null;

            $age = (int) ($profileData['age'] ?? optional($healthProfile)->age ?? 0);
            $isMinorStudent = $age < 18;
            $guardianSignaturePath = ltrim((string) ($profileData['guardian_signature'] ?? optional($healthProfile)->guardian_signature ?? ''), '/');
            $guardianSignatureSrc = $isMinorStudent && $guardianSignaturePath !== '' && $this->healthFiles()->exists($guardianSignaturePath)
                ? app(\App\Services\StoredImageDataUri::class)->fromStorage($guardianSignaturePath)
                : null;

            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('student.print_declaration_form', [
                'user' => $user,
                'studentFullName' => $studentFullName,
                'studentNumber' => $profileData['student_number'] ?? optional($healthProfile)->student_number ?? optional($healthProfile)->reference_number,
                'course' => $profileData['course_college'] ?? optional($healthProfile)->course_college,
                'age' => $age,
                'guardianName' => $profileData['guardian_name'] ?? optional($healthProfile)->guardian_name,
                'isMinor' => $isMinorStudent,
                'categorySelected' => $categorySelected,
                'purposeUnderline1' => $purposeUnderline1,
                'purposeUnderline2' => $purposeUnderline2,
                'studentSignatureSrc' => $studentSignatureSrc,
                'guardianSignatureSrc' => $guardianSignatureSrc,
                'signatureDate' => optional($submission->submitted_at ?? optional($healthProfile)->updated_at)->format('m/d/Y') ?: now()->format('m/d/Y'),
                'remarks' => '',
            ])->setPaper('letter', 'portrait');

            return $pdf->stream('declaration-form-' . ($submission->id) . '.pdf', [
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]);
        }

        $path = ltrim((string) ($profileData[$document] ?? ''), '/');
        $path = preg_replace('#^(?:public/)?storage/#', '', $path) ?? $path;
        abort_if($path === '' || !$this->healthFiles()->exists($path), 404, 'Historical document not found.');

        $disk = $this->healthFiles();
        $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';

        return $disk->fileResponse($path, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="' . str_replace('"', '', basename($path)) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function resyncPuptasHealthProfile($id, PuptasWebhookService $puptasService)
    {
        $profile = HealthProfile::with('user')->findOrFail($id);

        if (in_array($profile->user?->clinicAccountTypeKey(), ['student', 'faculty', 'non_teaching_staff', 'dependent'], true)) {
            return back()->with('error', 'Local clinic health records are issued locally and do not sync to PUPTAS.');
        }

        if (!in_array((string) $profile->clearance_status, ['Issued', 'Fully Cleared'], true)) {
            return back()->with('error', 'Only issued health records can be synced to PUPTAS.');
        }

        $referenceNumber = $this->resolvePuptasReferenceNumber($profile);
        $idpStudentId = $this->resolvePuptasIdpStudentId($profile);
        $upperReference = strtoupper($referenceNumber);

        if ($referenceNumber === '') {
            $this->updatePuptasSyncState($profile, 'missing_reference_number', 'PUPTAS resync skipped because the reference number is missing.');
            $this->logActivity('PUPTAS Resync Skipped', "PUPTAS resync skipped for health profile #{$profile->id}: missing reference number.", 'Health Records', 'ACTION');

            return back()->with('error', 'PUPTAS resync skipped because the reference number is missing.');
        }

        if (
            str_starts_with($upperReference, 'CLN-')
            || str_starts_with($upperReference, 'LOC-')
            || str_starts_with($upperReference, 'TEST-LOCAL')
        ) {
            $this->updatePuptasSyncState($profile, 'not_applicable', 'PUPTAS resync skipped because this is a local employee reference.');
            $this->logActivity('PUPTAS Resync Skipped', "PUPTAS resync skipped for {$referenceNumber}: local employee reference.", 'Health Records', 'ACTION');

            return back()->with('info', 'PUPTAS resync is not applicable for local employee references.');
        }

        $this->updatePuptasSyncState($profile, 'syncing', 'Manual PUPTAS resync is in progress.');
        $this->logActivity('PUPTAS Resync Attempted', "Manual PUPTAS resync attempted for {$referenceNumber}.", 'Health Records', 'ACTION');

        $syncResult = $puptasService->sendWithRetry($referenceNumber, $idpStudentId, true);

        if ($syncResult['success'] ?? false) {
            $this->updatePuptasSyncState($profile, 'synced', 'Approved health clearance synced to PUPTAS.', true);
            $this->logActivity('PUPTAS Resync Successful', "Manual PUPTAS resync succeeded for {$referenceNumber}.", 'Health Records', 'ACTION');

            return back()->with('success', 'PUPTAS resync completed successfully.');
        }

        $message = $syncResult['message'] ?? 'The PUPTAS resync attempt failed.';
        $this->updatePuptasSyncState($profile, 'failed', $message);
        $this->logActivity('PUPTAS Resync Failed', "Manual PUPTAS resync failed for {$referenceNumber}: {$message}", 'Health Records', 'ERROR');

        return back()->with('error', 'PUPTAS resync failed: ' . $message);
    }

    public function exportHealthPdf($id)
    {
        $profile = HealthProfile::with('user')->findOrFail($id);
        $submission = HealthFormSubmission::query()
            ->where(function ($query) use ($profile) {
                $query->where('health_profile_id', $profile->id)
                    ->orWhere('user_id', $profile->user_id);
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
            return $this->healthFiles()->download($snapshotPath, basename($snapshotPath), [
                'Content-Type' => 'application/pdf',
            ]);
        }

        $calculatedAge = !empty($profile->user->DOB)
            ? Carbon::parse($profile->user->DOB)->age
            : null;

        $pdf = Pdf::loadView('admin.show_health_pdf', compact('profile', 'calculatedAge'));
        $pdf->setPaper([0, 0, 612, 936]);

        $studentNumber = trim((string) ($profile->user->student_number ?: $profile->user->student_id ?: $profile->id));
        $fileName = 'health-form-' . preg_replace('/[^A-Za-z0-9\\-_]+/', '-', $studentNumber) . '.pdf';

        $response = $pdf->download($fileName);
        $response->headers->add(HealthFileStorage::NO_STORE_HEADERS);

        return $response;
    }

    public function showHealthPlain($id)
    {
        $profile = HealthProfile::with('user')->findOrFail($id);
        $calculatedAge = !empty($profile->user->DOB)
            ? Carbon::parse($profile->user->DOB)->age
            : null;

        $pdf = Pdf::loadView('admin.show_health_pdf', compact('profile', 'calculatedAge'));
        $pdf->setPaper([0, 0, 612, 936]);

        $studentNumber = trim((string) ($profile->user->student_number ?: $profile->user->student_id ?: $profile->id));
        $fileName = 'health-form-' . preg_replace('/[^A-Za-z0-9\-_]+/', '-', $studentNumber) . '.pdf';

        return $pdf->stream($fileName, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

// 1. Para lumabas 'yung page (GET)
public function showSignPage($id)
{
    if (!$this->canSignHealthClearance()) {
        return redirect()->route('admin.health_records')
            ->with('error', 'Only authorized clinic officers can verify and approve health records.');
    }

    // Ginaya ko ang variable name na $record para tugma sa blade na binigay ko kanina
    $record = HealthProfile::with('user')->findOrFail($id);
    return view('admin.sign_clearance', compact('record'));
}

// 2. Para sa pag-save ng pinirmahan (PUT)
public function updateClearance(Request $request, $id)
{
    if (!$this->canSignHealthClearance()) {
        return redirect()->route('admin.health_records')
            ->with('error', 'Only authorized clinic officers can verify and approve health records.');
    }

    $request->validate([
        'clearance_status' => ['required', Rule::in(['Fully Cleared', 'Issued', 'For Verification', 'Pending/Conditional', 'Pending Resubmission', 'Rejected'])],
        'pending_reason'   => ['nullable', 'string'],
        'verified_at'      => ['nullable', 'date'],
        'medical_condition_remarks' => ['nullable', 'string'],
        'physical_assessment_status' => ['required', Rule::in(['Not Yet Conducted', 'Completed / Passed'])],
        'documents_valid' => ['nullable', Rule::in(['yes', 'on', '1', '0'])],
        'resubmission_required_documents' => ['nullable', 'array'],
        'resubmission_required_documents.*' => ['string', Rule::in(['student_photo', 'health_declaration', 'medical_certificate', 'chest_xray_result', 'pwd_id_proof'])],
    ]);

    $record = HealthProfile::with('user')->findOrFail($id);
    $recordClinicAccountType = $record->user?->clinicAccountTypeKey();
    $recordIsLocalOnly = in_array($recordClinicAccountType, ['student', 'faculty', 'non_teaching_staff', 'dependent'], true);
    $recordIsRegularStudent = app(\App\Services\HealthRecordCategoryFilter::class)->isRegularStudentReview($record);

    if (in_array($request->input('clearance_status'), ['Issued', 'Fully Cleared'], true)
        && HealthProfileCorrectionRequest::query()->where('health_profile_id', $record->id)
            ->where('type', HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION)->active()->get()
            ->contains(fn ($correction) => data_get($correction->metadata, 'return_for_correction'))) {
        return back()->withInput()->with('error', 'This Health Form was returned for correction. Wait for the record owner to resubmit it before approval.');
    }
    $previousStatus = (string) $record->clearance_status;
    $requestedStatus = (string) $request->input('clearance_status');
    $isApproval = in_array($requestedStatus, ['Issued', 'Fully Cleared'], true);
    $documentsValid = $request->boolean('documents_valid');

    if (in_array($requestedStatus, ['Pending/Conditional', 'Pending Resubmission'], true) && trim((string) $request->input('pending_reason')) === '') {
        return back()->withInput()->with('error', 'Nurse remarks are required when setting a student as pending or requesting resubmission.');
    }

    if ($requestedStatus === 'Pending Resubmission' && empty($request->input('resubmission_required_documents', []))) {
        return back()->withInput()->with('error', 'Select at least one document that needs resubmission.');
    }

    $assessmentIncomplete = !$recordIsRegularStudent
        && $request->input('physical_assessment_status') !== 'Completed / Passed';
    if ($isApproval && (!$documentsValid || $assessmentIncomplete)) {
        $approvalError = $recordIsRegularStudent
            ? 'This student health record can only be approved after documents are marked valid.'
            : 'Medical clearance can only be issued after documents are marked valid and physical assessment is Completed / Passed.';

        return back()->withInput()->with('error', $approvalError);
    }

    $newHealthFormRequest = null;
    $newHealthFormSubmission = null;
    if ($isApproval) {
        $newHealthFormRequest = HealthProfileCorrectionRequest::query()
            ->where('health_profile_id', $record->id)
            ->where('type', HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM)
            ->whereIn('status', [
                HealthProfileCorrectionRequest::STATUS_PENDING,
                HealthProfileCorrectionRequest::STATUS_SUBMITTED,
                HealthProfileCorrectionRequest::STATUS_UNDER_REVIEW,
            ])
            ->latest('requested_at')
            ->latest('id')
            ->first();
        $newHealthFormSubmission = $newHealthFormRequest?->healthFormSubmission;

        if ($newHealthFormSubmission
            && $newHealthFormSubmission->status === HealthFormSubmission::STATUS_SUBMITTED
            && (!$newHealthFormSubmission->submitted_at || !$newHealthFormSubmission->profile_snapshot)) {
            return back()->withInput()->with('error', 'The submitted Health Form version is missing its saved snapshot and cannot be approved.');
        }
    }

    // Update Status
    $record->clearance_status = $requestedStatus;
    $record->clearance_revoked_at = null;
    $record->pending_reason   = $isApproval ? null : $request->pending_reason;
    $record->medical_condition_remarks = $request->input('medical_condition_remarks');
    $record->physical_assessment_status = $request->input('physical_assessment_status');
    $record->documents_valid = $requestedStatus === 'Pending Resubmission' ? false : $documentsValid;
    $approvalDate = $isApproval ? ($request->verified_at ?? now()) : null;
    $record->verified_at = $approvalDate;
    $record->approved_by_user_id = $isApproval ? auth()->id() : null;
    $record->resubmission_required_documents = $requestedStatus === 'Pending Resubmission'
        ? array_values(array_unique((array) $request->input('resubmission_required_documents', [])))
        : null;
    $record->resubmission_requested_at = $requestedStatus === 'Pending Resubmission' ? now() : null;
    if ($requestedStatus === 'Pending Resubmission') {
        $record->pending_compliance_reminder_sent_at = null;
        $record->pending_compliance_reminder_count = 0;
    }
    $record->resubmitted_at = $requestedStatus === 'Pending Resubmission' ? null : $record->resubmitted_at;

    $approvalTransactionLevel = DB::transactionLevel();
    try {
        DB::beginTransaction();
        $recordSaved = $record->save();
        if ($recordSaved && $isApproval && $newHealthFormRequest && $newHealthFormSubmission
            && $newHealthFormSubmission->status === HealthFormSubmission::STATUS_SUBMITTED) {
            $promotedProfile = DB::transaction(function () use ($record, $newHealthFormRequest, $newHealthFormSubmission, $requestedStatus) {
                $lockedProfile = HealthProfile::with('user')->lockForUpdate()->findOrFail($record->id);
                $lockedSubmission = HealthFormSubmission::query()->lockForUpdate()->findOrFail($newHealthFormSubmission->id);
                $lockedRequest = HealthProfileCorrectionRequest::query()->lockForUpdate()->findOrFail($newHealthFormRequest->id);

                if ((int) $lockedRequest->health_form_submission_id !== (int) $lockedSubmission->id
                    || $lockedSubmission->status !== HealthFormSubmission::STATUS_SUBMITTED
                    || !$lockedSubmission->submitted_at
                    || !$lockedSubmission->profile_snapshot) {
                    throw ValidationException::withMessages(['clearance_status' => 'This submitted Health Form is no longer available for approval. Refresh the record and try again.']);
                }

                $approvalAt = $lockedProfile->verified_at ?: now();
                $lockedSubmission->forceFill([
                    'status' => HealthFormSubmission::STATUS_APPROVED,
                    'approved_at' => $approvalAt,
                    'approved_by_user_id' => auth()->id(),
                    'status_changed_by_user_id' => auth()->id(),
                ]);

                app(HealthProfileSnapshotService::class)->promoteApprovedSubmission(
                    $lockedProfile,
                    $lockedSubmission,
                    $lockedProfile->user,
                    auth()->id()
                );

                $lockedProfile->clearance_status = $requestedStatus;
                $lockedProfile->verified_at = $approvalAt;
                $lockedProfile->approved_by_user_id = auth()->id();
                $lockedProfile->save();

                app(HealthFormPdfSnapshotService::class)->saveApprovedSnapshot(
                    $lockedProfile->fresh('user'), $lockedProfile->user, null, null, $lockedSubmission
                );

                $lockedRequest->forceFill([
                    'status' => HealthProfileCorrectionRequest::STATUS_APPROVED,
                    'reviewed_at' => now(),
                    'reviewed_by_user_id' => auth()->id(),
                ])->save();

                return $lockedProfile->fresh('user');
            });

            if ($promotedProfile) {
                $record = $promotedProfile;
            }
        }

        if ($recordSaved && $isApproval && !$newHealthFormRequest && $record->user) {
            app(HealthFormPdfSnapshotService::class)->saveApprovedSnapshot($record->fresh('user'));
        }
        if ($recordSaved && $isApproval && $record->user && $this->isStudentHealthProfile($record)) {
            app(\App\Services\MedicalClearanceService::class)->refreshAfterApproval($record->fresh('user'), auth()->user());
        }
        DB::commit();
    } catch (\Throwable $exception) {
        if (DB::transactionLevel() > $approvalTransactionLevel) DB::rollBack();
        \Log::error('Unable to finalize the approved Health Form PDF.', [
            'health_profile_id' => $record->id,
            ...SensitiveLogRedactor::exceptionContext($exception),
        ]);
        return back()->withInput()->with('error', 'The Health Form PDF could not be finalized. Approval was not saved. Please try again.');
    }

    if ($recordSaved) {

        try {
            app(MarClearanceIssuanceService::class)->syncApprovedHealthProfile(
                $record->fresh('user'),
                $isApproval
            );
        } catch (\Throwable $exception) {
            \Log::warning('Health profile MAR issuance synchronization failed.', [
                'health_profile_id' => $record->id,
                'clearance_status' => $requestedStatus,
                ...SensitiveLogRedactor::exceptionContext($exception),
            ]);
        }

        if ($requestedStatus === 'Pending Resubmission') {
            HealthProfileCorrectionRequest::query()->updateOrCreate(
                [
                    'user_id' => $record->user_id,
                    'health_profile_id' => $record->id,
                    'type' => str_contains(strtolower((string) $record->pending_reason), 'health form correction')
                        ? HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION
                        : HealthProfileCorrectionRequest::TYPE_FILE_CORRECTION,
                    'status' => HealthProfileCorrectionRequest::STATUS_PENDING,
                ],
                [
                    'profile_kind' => 'student',
                    'required_documents' => $record->resubmission_required_documents ?? [],
                    'admin_note' => trim((string) $record->pending_reason) ?: null,
                    'requested_by_user_id' => auth()->id(),
                    'requested_at' => $record->resubmission_requested_at ?: now(),
                    'metadata' => [
                        'source' => 'clearance_update',
                        'previous_status' => $previousStatus,
                    ],
                ]
            );
        }

        if ($record->user) {
            $record->user->is_health_profile_completed = $isApproval ? 1 : 0;
            $record->user->save();

            if ($isApproval && !in_array($previousStatus, ['Issued', 'Fully Cleared'], true)) {
                app(StudentNotificationMailer::class)->sendHealthRecordNotice($record->user, 'approved', [
                    'approved_at' => optional($record->verified_at)->format('F j, Y'),
                    'reference_number' => trim((string) (
                        $record->reference_number
                        ?: $record->student_number
                        ?: optional($record->user)->reference_number
                    )),
                ]);
            } elseif ($requestedStatus === 'Pending Resubmission') {
                $resubmissionEvent = str_contains(strtolower((string) $record->pending_reason), 'health form correction')
                    ? 'health_form_correction'
                    : 'resubmission';
                app(StudentNotificationMailer::class)->sendHealthRecordNotice($record->user, $resubmissionEvent);
            }

            if ($isApproval) {
                HealthProfileCorrectionRequest::query()
                    ->where('health_profile_id', $record->id)
                    ->where('type', '!=', HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM)
                    ->whereIn('status', [
                        HealthProfileCorrectionRequest::STATUS_PENDING,
                        HealthProfileCorrectionRequest::STATUS_SUBMITTED,
                        HealthProfileCorrectionRequest::STATUS_UNDER_REVIEW,
                    ])
                    ->update([
                        'status' => HealthProfileCorrectionRequest::STATUS_APPROVED,
                        'reviewed_at' => now(),
                        'reviewed_by_user_id' => auth()->id(),
                        'updated_at' => now(),
                    ]);

                if (!$newHealthFormRequest) {
                    $currentSubmission = HealthFormSubmission::query()
                        ->where('health_profile_id', $record->id)->latest('id')->first();
                    HealthFormSubmission::query()
                        ->whereKey($currentSubmission?->id)
                        ->whereIn('status', [
                            HealthFormSubmission::STATUS_SUBMITTED,
                            HealthFormSubmission::STATUS_NEEDS_CORRECTION,
                        ])
                        ->update([
                            'status' => HealthFormSubmission::STATUS_APPROVED,
                            'approved_at' => $record->verified_at ?: now(),
                            'approved_by_user_id' => auth()->id(),
                            'status_changed_by_user_id' => auth()->id(),
                            'updated_at' => now(),
                        ]);
                }

                if ($recordIsLocalOnly) {
                    $this->updatePuptasSyncState($record, 'not_applicable', 'PUPTAS sync is not applicable to local clinic health records.');
                } else {
                    try {
                        $puptasService = app(PuptasWebhookService::class);
                        $referenceNumber = $this->resolvePuptasReferenceNumber($record);
                        $idpStudentId = $this->resolvePuptasIdpStudentId($record);

                        if ($referenceNumber === '') {
                            $this->updatePuptasSyncState($record, 'missing_reference_number', 'PUPTAS sync skipped because the reference number is still missing.');
                            \Log::warning("PUPTAS Sync Skipped for User {$record->user->id}: missing reference_number.");
                            return redirect()->route('admin.health_records')
                                ->with('success', 'Medical clearance updated, but PUPTAS sync was skipped because reference number is missing.');
                        }

                        $this->updatePuptasSyncState($record, 'syncing', 'Preparing the approved health clearance for PUPTAS.');
                        $syncResult = $puptasService->sendWithRetry($referenceNumber, $idpStudentId, true);

                        if (!$syncResult['success']) {
                            $this->updatePuptasSyncState(
                                $record,
                                'failed',
                                $syncResult['message'] ?? 'The PUPTAS sync attempt failed.',
                            );
                            \Log::error('PUPTAS health clearance sync failed.', [
                                'health_profile_id' => $record->id,
                                'reference_number' => SensitiveLogRedactor::identifier($referenceNumber),
                                'student_id' => SensitiveLogRedactor::identifier($idpStudentId),
                                'status' => $syncResult['status'] ?? null,
                                'error_type' => $syncResult['error_type'] ?? 'webhook_error',
                            ]);
                        } else {
                            $this->updatePuptasSyncState($record, 'synced', 'Approved health clearance synced to PUPTAS.', true);
                        }
                    } catch (\Exception $e) {
                        $referenceNumber = trim((string) (($record->reference_number ?? '') ?: ($record->student_number ?? '') ?: optional($record->user)->student_number));
                        $idpStudentId = trim((string) (optional($record->user)->student_id ?: $record->student_id));
                        $this->updatePuptasSyncState($record, 'failed', $e->getMessage());
                        \Log::error('PUPTAS health clearance sync exception.', [
                            'health_profile_id' => $record->id,
                            'reference_number' => SensitiveLogRedactor::identifier($referenceNumber),
                            'student_id' => SensitiveLogRedactor::identifier($idpStudentId),
                            ...SensitiveLogRedactor::exceptionContext($e),
                        ]);
                    }
                }
            } else {
                $this->updatePuptasSyncState($record, null, null);
            }
        }

        return redirect()->route('admin.health_records')
                         ->with('success', 'Health Clearance status updated successfully.');
    }

    return back()->with('error', 'Failed to save to database.');
}

    public function withdrawHealthProfile($id)
    {
        $record = HealthProfile::query()->findOrFail($id);

        return $this->markHealthRecordWithdrawn($record);
    }

    public function withdrawEmployeeHealthProfile(EmployeeHealthProfile $employeeProfile)
    {
        return $this->markHealthRecordWithdrawn($employeeProfile);
    }

    private function markHealthRecordWithdrawn(HealthProfile|EmployeeHealthProfile $record)
    {
        $result = DB::transaction(function () use ($record): string {
            $record = $record->newQuery()
                ->lockForUpdate()
                ->findOrFail($record->getKey());
            $status = trim((string) $record->clearance_status);
            $normalizedStatus = strtolower($status);

            if ($normalizedStatus === 'withdrawn') {
                return 'already_withdrawn';
            }

            if (in_array($normalizedStatus, ['issued', 'fully cleared'], true)) {
                return 'already_approved';
            }

            $record->clearance_status = 'Withdrawn';
            $record->resubmission_requested_at = null;
            $record->pending_compliance_reminder_sent_at = null;
            $record->pending_compliance_reminder_count = 0;

            if ($record instanceof EmployeeHealthProfile) {
                $record->resubmission_required_fields = null;
                $correctionRequestQuery = HealthProfileCorrectionRequest::query()
                    ->where('employee_health_profile_id', $record->id);
            } else {
                $record->resubmission_required_documents = null;
                $correctionRequestQuery = HealthProfileCorrectionRequest::query()
                    ->where('health_profile_id', $record->id);
            }

            $record->save();

            $correctionRequestQuery
                ->where('user_id', $record->user_id)
                ->whereIn('status', [
                    HealthProfileCorrectionRequest::STATUS_PENDING,
                    HealthProfileCorrectionRequest::STATUS_UNDER_REVIEW,
                    HealthProfileCorrectionRequest::STATUS_SUBMITTED,
                ])
                ->update([
                    'status' => HealthProfileCorrectionRequest::STATUS_CANCELLED,
                    'reviewed_at' => now(),
                    'reviewed_by_user_id' => auth()->id(),
                    'updated_at' => now(),
                ]);

            return 'withdrawn';
        });

        if ($result !== 'withdrawn') {
            $message = $result === 'already_approved'
                ? 'An approved health record cannot be marked as withdrawn here.'
                : 'This health record is already marked as withdrawn.';

            return back()->with('error', $message);
        }

        return redirect()->route('admin.health_records')
            ->with('success', 'Record marked as withdrawn. Its saved health information and documents were kept.');
    }

    public function requestHealthProfileResubmission(Request $request, $id)
    {
        $validated = $request->validate([
            'pending_reason' => ['required', 'string', 'max:2000'],
            'needs_health_form_correction' => ['nullable', 'boolean'],
            'resubmission_required_documents' => ['nullable', 'array'],
            'resubmission_required_documents.*' => ['string', Rule::in([
                'student_photo',
                'health_declaration',
                'medical_certificate',
                'chest_xray_result',
                'pwd_id_proof',
            ])],
            'clear_uploaded_documents' => ['nullable', 'boolean'],
            'return_to' => ['nullable', 'string', Rule::in(['health_records', 'show_health'])],
        ]);

        $record = HealthProfile::with('user')->findOrFail($id);
        $activeCorrectionRequest = HealthProfileCorrectionRequest::query()
            ->where('user_id', $record->user_id)
            ->where('health_profile_id', $record->id)
            ->whereIn('type', [
                HealthProfileCorrectionRequest::TYPE_FILE_CORRECTION,
                HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION,
            ])
            ->whereIn('status', [
                HealthProfileCorrectionRequest::STATUS_PENDING,
                HealthProfileCorrectionRequest::STATUS_SUBMITTED,
                HealthProfileCorrectionRequest::STATUS_UNDER_REVIEW,
            ])
            ->latest('requested_at')
            ->latest('id')
            ->first();
        $legacyCorrectionRequestIsActive = $record->resubmission_requested_at
            && (!$record->resubmitted_at || $record->resubmitted_at->lt($record->resubmission_requested_at));
        if ($activeCorrectionRequest || $legacyCorrectionRequestIsActive) {
            $returnTo = (string) ($validated['return_to'] ?? '');
            $redirect = $returnTo === 'health_records'
                ? redirect()->route('admin.health_records', ['tab' => 'approved'])
                : redirect()->route('admin.show_health', $record->id);

            return $redirect->with('info', 'A correction request is already active for this record. Open it to review the existing request instead of sending another one.');
        }

        $wasAlreadyIssued = in_array($record->clearance_status, ['Issued', 'Fully Cleared'], true)
            || !empty($record->verified_at);
        $requestedDocuments = array_values(array_unique((array) ($validated['resubmission_required_documents'] ?? [])));
        $needsHealthFormCorrection = $request->boolean('needs_health_form_correction')
            || str_contains(strtolower((string) $validated['pending_reason']), 'health form correction');

        if (!$needsHealthFormCorrection && empty($requestedDocuments)) {
            return back()->withInput()->with('error', 'Select at least one file or Health Form Correction.');
        }

        $documentColumns = [
            'student_photo' => 'student_photo',
            'health_declaration' => 'health_declaration',
            'medical_certificate' => 'medical_certificate',
            'chest_xray_result' => 'chest_xray_result',
            'pwd_id_proof' => 'pwd_id_proof',
        ];

        $requestedAt = now();
        $previousProfileState = [
            'clearance_status' => $record->clearance_status,
            'pending_reason' => $record->pending_reason,
            'documents_valid' => $record->documents_valid,
            'resubmission_required_documents' => $record->resubmission_required_documents,
            'resubmission_requested_at' => $record->resubmission_requested_at?->toISOString(),
            'resubmitted_at' => $record->resubmitted_at?->toISOString(),
            'pending_compliance_reminder_sent_at' => $record->pending_compliance_reminder_sent_at?->toISOString(),
            'pending_compliance_reminder_count' => $record->pending_compliance_reminder_count,
            'is_health_profile_completed' => $record->user?->is_health_profile_completed,
        ];
        $clearedDocumentValues = [];

        if ($request->boolean('clear_uploaded_documents')) {
            foreach ($requestedDocuments as $documentKey) {
                $column = $documentColumns[$documentKey] ?? null;
                if ($column) {
                    $clearedDocumentValues[$column] = $record->{$column};
                }
            }
        }

        if (!$wasAlreadyIssued) {
            $record->clearance_status = 'Pending Resubmission';
        }

        $pendingReason = trim((string) $validated['pending_reason']);
        if ($needsHealthFormCorrection && !str_contains(strtolower($pendingReason), 'health form correction')) {
            $pendingReason = trim($pendingReason . "\nHealth Form Correction");
        }

        $record->pending_reason = $pendingReason;
        $record->documents_valid = $wasAlreadyIssued ? ($record->documents_valid ?? true) : false;
        $record->resubmission_required_documents = $requestedDocuments;
        $record->resubmission_requested_at = $requestedAt;
        $record->pending_compliance_reminder_sent_at = null;
        $record->pending_compliance_reminder_count = 0;
        $record->resubmitted_at = null;

        if ($request->boolean('clear_uploaded_documents')) {
            foreach ($requestedDocuments as $documentKey) {
                $column = $documentColumns[$documentKey] ?? null;
                if ($column) {
                    $record->{$column} = null;
                }
            }
        }

        $record->save();

        HealthProfileCorrectionRequest::query()->updateOrCreate(
            [
                'user_id' => $record->user_id,
                'health_profile_id' => $record->id,
                'type' => $needsHealthFormCorrection
                    ? HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION
                    : HealthProfileCorrectionRequest::TYPE_FILE_CORRECTION,
                'status' => HealthProfileCorrectionRequest::STATUS_PENDING,
            ],
            [
                'profile_kind' => 'student',
                'required_documents' => $requestedDocuments,
                'health_form_submission_id' => !$needsHealthFormCorrection
                    ? app(\App\Services\HealthFormDocumentAttachmentService::class)->target($record, null, $wasAlreadyIssued)?->id
                    : null,
                'admin_note' => $pendingReason,
                'requested_by_user_id' => auth()->id(),
                'requested_at' => now(),
                'metadata' => [
                    'was_already_issued' => $wasAlreadyIssued,
                    'cleared_document_references' => $request->boolean('clear_uploaded_documents'),
                    'previous_profile_state' => $previousProfileState,
                    'cleared_document_values' => $clearedDocumentValues,
                ],
            ]
        );

        if ($needsHealthFormCorrection && $record->user) {
            $submission = HealthFormSubmission::query()
                ->where(function ($query) use ($record) {
                    $query->where('health_profile_id', $record->id)
                        ->orWhere('user_id', $record->user_id);
                })
                ->whereIn('status', [
                    HealthFormSubmission::STATUS_SUBMITTED,
                    HealthFormSubmission::STATUS_APPROVED,
                    HealthFormSubmission::STATUS_NEEDS_CORRECTION,
                ])
                ->latest('submitted_at')
                ->latest('approved_at')
                ->latest('id')
                ->first();

            if ($submission) {
                if ($wasAlreadyIssued) {
                    $submission->remarks = trim((string) ($submission->remarks ?: $pendingReason)) ?: null;
                    $submission->save();
                } else {
                    $submission->status = HealthFormSubmission::STATUS_NEEDS_CORRECTION;
                    $submission->approved_at = null;
                    $submission->status_changed_by_user_id = auth()->id();
                    $submission->remarks = trim((string) ($submission->remarks ?: $pendingReason)) ?: null;
                    $submission->save();
                }
            }
        }

        if ($record->user && !$wasAlreadyIssued) {
            $record->user->is_health_profile_completed = 0;
            $record->user->save();
        }

        ActivityLog::create([
            'user_id' => auth()->id(),
            'user_name' => auth()->user()?->name ?? auth()->user()?->email ?? 'System',
            'user_role' => strtolower((string) (auth()->user()?->user_role ?? '')),
            'action' => 'Health Profile Resubmission Requested',
            'module' => 'Health Records',
            'event_type' => 'health_profile_resubmission_requested',
            'description' => 'Requested correction for approved health profile #' . $record->id . ': ' . implode(', ', array_filter([
                empty($requestedDocuments) ? null : 'Files: ' . implode(', ', $requestedDocuments),
                $needsHealthFormCorrection ? 'Health Form Correction' : null,
            ])),
            'route_name' => optional(request()->route())->getName(),
            'request_method' => request()->method(),
            'request_path' => request()->path(),
            'response_status' => 200,
            'ip_address' => request()->ip(),
        ]);

        $emailStatus = 'skipped';
        if ($record->user) {
            $emailResult = app(StudentNotificationMailer::class)->sendHealthRecordNotice(
                $record->user,
                $needsHealthFormCorrection ? 'health_form_correction' : 'resubmission'
            );
            $emailStatus = $emailResult['status'];
        }

        $message = $needsHealthFormCorrection && empty($requestedDocuments)
            ? 'Health form correction request sent. The student can update their health form details.'
            : ($request->boolean('clear_uploaded_documents')
            ? 'Replacement file request sent. Selected uploaded document references were removed from the record.'
            : 'Replacement file request sent. The student will see the reupload prompt in Health Records.');

        if ($emailStatus === 'sent') {
            $message .= ' Email notification sent.';
        } elseif ($emailStatus === 'failed') {
            $message .= ' The student will still see the request in the portal, but email delivery could not be confirmed.';
        } elseif ($emailStatus === 'skipped') {
            $message .= ' Email notification was not sent.';
        }

        $returnTo = (string) ($validated['return_to'] ?? '');
        $redirect = (!$wasAlreadyIssued || $returnTo === 'health_records')
            ? redirect()->route('admin.health_records', ['tab' => $wasAlreadyIssued ? 'approved' : 'pending_compliance'])
            : redirect()->route('admin.show_health', $record->id);

        return $redirect->with('success', $message);
    }

    public function requestEmployeeHealthProfileResubmission(Request $request, EmployeeHealthProfile $employeeProfile)
    {
        $validated = $request->validate([
            'pending_reason' => ['required', 'string', 'max:2000'],
            'needs_health_form_correction' => ['nullable', 'boolean'],
            'resubmission_required_documents' => ['nullable', 'array'],
            'resubmission_required_documents.*' => ['string', Rule::in([
                'student_photo',
                'health_declaration',
                'medical_certificate',
                'chest_xray_result',
                'pwd_id_proof',
            ])],
            'clear_uploaded_documents' => ['nullable', 'boolean'],
            'return_to' => ['nullable', 'string', Rule::in(['health_records'])],
        ]);

        $employeeProfile->loadMissing('user');
        $wasAlreadyIssued = in_array($employeeProfile->clearance_status, ['Issued', 'Fully Cleared'], true)
            || !empty($employeeProfile->verified_at);
        $requestedDocuments = array_values(array_unique((array) ($validated['resubmission_required_documents'] ?? [])));
        $needsHealthFormCorrection = $request->boolean('needs_health_form_correction')
            || str_contains(strtolower((string) $validated['pending_reason']), 'health form correction');

        if (!$needsHealthFormCorrection && empty($requestedDocuments)) {
            return back()->withInput()->with('error', 'Select at least one file or Health Form Correction.');
        }

        $documentColumns = [
            'student_photo' => 'student_photo',
            'health_declaration' => 'health_declaration',
            'medical_certificate' => 'medical_certificate',
            'chest_xray_result' => 'chest_xray_document',
            'pwd_id_proof' => 'pwd_id_proof',
        ];

        if (!$wasAlreadyIssued) {
            $employeeProfile->clearance_status = 'Pending Resubmission';
        }

        $pendingReason = trim((string) $validated['pending_reason']);
        if ($needsHealthFormCorrection && !str_contains(strtolower($pendingReason), 'health form correction')) {
            $pendingReason = trim($pendingReason . "\nHealth Form Correction");
        }

        $employeeProfile->pending_reason = $pendingReason;
        $employeeProfile->documents_valid = false;
        $employeeProfile->resubmission_required_fields = $requestedDocuments;
        $employeeProfile->resubmission_requested_at = now();
        $employeeProfile->pending_compliance_reminder_sent_at = null;
        $employeeProfile->pending_compliance_reminder_count = 0;
        $employeeProfile->resubmitted_at = null;
        $employeeProfile->verified_at = $wasAlreadyIssued ? $employeeProfile->verified_at : null;
        $employeeProfile->approved_by_user_id = $wasAlreadyIssued ? $employeeProfile->approved_by_user_id : null;
        $employeeProfile->submission_status = $wasAlreadyIssued ? $employeeProfile->submission_status : 'pending';

        if ($request->boolean('clear_uploaded_documents')) {
            foreach ($requestedDocuments as $documentKey) {
                $column = $documentColumns[$documentKey] ?? null;
                if ($column) {
                    $employeeProfile->{$column} = null;
                }
            }
        }

        $employeeProfile->save();

        HealthProfileCorrectionRequest::query()->updateOrCreate(
            [
                'user_id' => $employeeProfile->user_id,
                'employee_health_profile_id' => $employeeProfile->id,
                'type' => $needsHealthFormCorrection
                    ? HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION
                    : HealthProfileCorrectionRequest::TYPE_FILE_CORRECTION,
                'status' => HealthProfileCorrectionRequest::STATUS_PENDING,
            ],
            [
                'profile_kind' => 'employee',
                'required_documents' => $requestedDocuments,
                'health_form_submission_id' => !$needsHealthFormCorrection
                    ? app(\App\Services\HealthFormDocumentAttachmentService::class)->target($employeeProfile, null, $wasAlreadyIssued)?->id
                    : null,
                'admin_note' => $pendingReason,
                'requested_by_user_id' => auth()->id(),
                'requested_at' => now(),
                'metadata' => [
                    'was_already_issued' => $wasAlreadyIssued,
                    'cleared_document_references' => $request->boolean('clear_uploaded_documents'),
                ],
            ]
        );

        if ($employeeProfile->user && !$wasAlreadyIssued) {
            $employeeProfile->user->is_health_profile_completed = 0;
            $employeeProfile->user->save();
        }

        ActivityLog::create([
            'user_id' => auth()->id(),
            'user_name' => auth()->user()?->name ?? auth()->user()?->email ?? 'System',
            'user_role' => strtolower((string) (auth()->user()?->user_role ?? '')),
            'action' => 'Employee Health Profile Resubmission Requested',
            'module' => 'Health Records',
            'event_type' => 'employee_health_profile_resubmission_requested',
            'description' => 'Requested correction for employee health profile #' . $employeeProfile->id . ': ' . implode(', ', array_filter([
                empty($requestedDocuments) ? null : 'Files: ' . implode(', ', $requestedDocuments),
                $needsHealthFormCorrection ? 'Health Form Correction' : null,
            ])),
            'route_name' => optional($request->route())->getName(),
            'http_method' => $request->method(),
            'request_path' => '/' . ltrim((string) $request->path(), '/'),
            'status_code' => 200,
            'subject_type' => EmployeeHealthProfile::class,
            'subject_id' => (string) $employeeProfile->id,
            'metadata' => [
                'employee_profile_id' => $employeeProfile->id,
                'employee_number' => $employeeProfile->employee_number,
                'requested_documents' => $requestedDocuments,
                'health_form_correction' => $needsHealthFormCorrection,
                'cleared_document_references' => $request->boolean('clear_uploaded_documents'),
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        $emailStatus = 'skipped';
        if ($employeeProfile->user) {
            $emailResult = app(StudentNotificationMailer::class)->sendHealthRecordNotice(
                $employeeProfile->user,
                $needsHealthFormCorrection ? 'health_form_correction' : 'resubmission'
            );
            $emailStatus = $emailResult['status'];
        }

        $message = $needsHealthFormCorrection && empty($requestedDocuments)
            ? 'Health form correction request sent. The employee can update their health form details.'
            : ($request->boolean('clear_uploaded_documents')
                ? 'Replacement file request sent. Selected uploaded document references were removed from the record.'
                : 'Replacement file request sent. The employee will see the reupload prompt in Health Records.');

        if ($emailStatus === 'sent') {
            $message .= ' Email notification sent.';
        } elseif ($emailStatus === 'failed') {
            $message .= ' The employee will still see the request in the portal, but email delivery could not be confirmed.';
        } elseif ($emailStatus === 'skipped') {
            $message .= ' Email notification was not sent.';
        }

        return redirect()
            ->route('admin.health_records', ['tab' => $wasAlreadyIssued ? 'approved' : 'pending_compliance'])
            ->with('success', $message);
    }

    public function markHealthProfileForFinalReview(Request $request, $id)
    {
        $record = HealthProfile::with('user')->findOrFail($id);

        if (app(\App\Services\HealthRecordCategoryFilter::class)->isRegularStudentReview($record)) {
            return redirect()
                ->route('admin.health_records', ['tab' => 'pending_compliance'])
                ->with('error', 'Regular, Shiftee and Returnee student forms use direct approval, not Applicants Final Review.');
        }

        $record->clearance_status = 'For Final Review';
        $record->physical_assessment_status = 'Encoded / For Final Review';
        $record->verified_at = null;
        $record->approved_by_user_id = null;
        $record->save();
        try {
            app(MarClearanceIssuanceService::class)->syncApprovedHealthProfile($record, false);
        } catch (\Throwable $exception) {
            \Log::warning('Health profile MAR issuance cleanup failed.', [
                'health_profile_id' => $record->id,
                'clearance_status' => $record->clearance_status,
                ...SensitiveLogRedactor::exceptionContext($exception),
            ]);
        }
        $this->updateCurrentHealthFormSubmissionStatus($record, HealthFormSubmission::STATUS_SUBMITTED);
        HealthProfileCorrectionRequest::query()
            ->where('health_profile_id', $record->id)
            ->whereIn('status', [
                HealthProfileCorrectionRequest::STATUS_PENDING,
                HealthProfileCorrectionRequest::STATUS_SUBMITTED,
            ])
            ->update([
                'status' => HealthProfileCorrectionRequest::STATUS_UNDER_REVIEW,
                'updated_at' => now(),
            ]);

        ActivityLog::create([
            'user_id' => auth()->id(),
            'user_name' => auth()->user()?->name ?? auth()->user()?->email ?? 'System',
            'user_role' => strtolower((string) (auth()->user()?->user_role ?? '')),
            'action' => 'Health Profile Moved to Final Review',
            'module' => 'Health Records',
            'event_type' => 'health_profile_for_final_review',
            'description' => 'Pending compliance record was moved to Final Review without triggering PUPTAS sync.',
            'route_name' => optional($request->route())->getName(),
            'http_method' => 'POST',
            'request_path' => '/' . ltrim((string) $request->path(), '/'),
            'status_code' => 200,
            'subject_type' => HealthProfile::class,
            'subject_id' => (string) $record->id,
            'metadata' => [
                'health_profile_id' => $record->id,
                'reference_number' => SensitiveLogRedactor::identifier((string) $record->reference_number),
                'student_id' => SensitiveLogRedactor::identifier((string) $record->student_id),
                'had_previous_pending_reason' => filled($record->pending_reason),
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        return redirect()
            ->route('admin.health_records')
            ->with('success', 'Record moved to Final Review. It will appear in the Final Review applicant list.');
    }

    public function markHealthProfileForApproval(Request $request, $id)
    {
        $record = HealthProfile::with('user')->findOrFail($id);

        $previousPendingReason = $record->pending_reason;
        $previousTrackingRemarks = $record->medical_condition_remarks;
        $previousDocuments = $record->resubmission_required_documents;

        $record->clearance_status = 'For Verification';
        $record->physical_assessment_status = 'Not Yet Conducted';
        $record->pending_reason = null;
        $record->medical_condition_remarks = null;
        $record->resubmission_required_documents = null;
        $record->resubmission_requested_at = null;
        $record->resubmitted_at = null;
        $record->verified_at = null;
        $record->approved_by_user_id = null;
        $record->save();
        try {
            app(MarClearanceIssuanceService::class)->syncApprovedHealthProfile($record, false);
        } catch (\Throwable $exception) {
            \Log::warning('Health profile MAR issuance cleanup failed.', [
                'health_profile_id' => $record->id,
                'clearance_status' => $record->clearance_status,
                ...SensitiveLogRedactor::exceptionContext($exception),
            ]);
        }
        $this->updateCurrentHealthFormSubmissionStatus($record, HealthFormSubmission::STATUS_SUBMITTED);

        ActivityLog::create([
            'user_id' => auth()->id(),
            'user_name' => auth()->user()?->name ?? auth()->user()?->email ?? 'System',
            'user_role' => strtolower((string) (auth()->user()?->user_role ?? '')),
            'action' => 'Health Profile Moved to Pending Approval',
            'module' => 'Health Records',
            'event_type' => 'health_profile_for_approval',
            'description' => 'Pending compliance record was moved back to Pending Approval without triggering PUPTAS sync.',
            'route_name' => optional($request->route())->getName(),
            'http_method' => 'POST',
            'request_path' => '/' . ltrim((string) $request->path(), '/'),
            'status_code' => 200,
            'subject_type' => HealthProfile::class,
            'subject_id' => (string) $record->id,
            'metadata' => [
                'health_profile_id' => $record->id,
                'reference_number' => SensitiveLogRedactor::identifier((string) $record->reference_number),
                'student_id' => SensitiveLogRedactor::identifier((string) $record->student_id),
                'had_previous_pending_reason' => filled($previousPendingReason),
                'had_previous_tracking_remarks' => filled($previousTrackingRemarks),
                'previous_resubmission_document_count' => is_array($previousDocuments) ? count($previousDocuments) : 0,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        return redirect()
            ->route('admin.health_records', ['tab' => 'pending_approval'])
            ->with('success', 'Record moved to Pending Approval.');
    }

    public function uploadMedicalAssessmentCopy(Request $request)
    {
        $validated = $request->validate([
            'reference_number' => ['required', 'string', 'max:120'],
            'medical_assessment_copy' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        $referenceNumber = trim((string) $validated['reference_number']);
        $file = $request->file('medical_assessment_copy');

        // Try to find existing user first
        $user = User::query()
            ->where('student_number', $referenceNumber)
            ->orWhere('student_id', $referenceNumber)
            ->first();

        // If user exists, save to health profile
        if ($user) {
            $profile = HealthProfile::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'student_id' => (string) ($user->student_id ?? ''),
                    'student_number' => (string) ($user->student_number ?? ''),
                    'reference_number' => $referenceNumber,
                    'course_college' => (string) ($user->course ?? ''),
                    'birthday' => (string) ($user->DOB ?? ''),
                    'sex' => (string) ($user->gender ?? ''),
                ]
            );

            $profile->student_id = $profile->student_id ?: (string) ($user->student_id ?? '');
            $profile->student_number = $profile->student_number ?: (string) ($user->student_number ?? '');
            $profile->reference_number = $referenceNumber;
            $profile->course_college = $profile->course_college ?: (string) ($user->course ?? '');
            $profile->birthday = $profile->birthday ?: (string) ($user->DOB ?? '');
            $profile->sex = $profile->sex ?: (string) ($user->gender ?? '');

            $oldPath = (string) $profile->medical_assessment_upload;
            $newPath = $this->healthFiles()->store(
                $file,
                'health_profiles/medical_assessment_uploads'
            );
            try {
                $profile->medical_assessment_upload = $newPath;
                $profile->save();
            } catch (\Throwable $exception) {
                $this->healthFiles()->delete($newPath);
                throw $exception;
            }

            if ($oldPath !== '' && $oldPath !== $newPath && $this->healthFiles()->exists($oldPath)) {
                $this->healthFiles()->delete($oldPath);
            }
        } else {
            // Applicant not yet in system - save to pending assessments table
            // Will be linked when they register/login later
            $filePath = $this->healthFiles()->store($file, 'pending_medical_assessments');

            \App\Models\PendingMedicalAssessment::updateOrCreate(
                [
                    'reference_number' => $referenceNumber,
                    // Email will need to come from applicant data in the form
                ],
                [
                    'email' => trim((string) $request->input('email', '')),
                    'file_path' => $filePath,
                    'file_name' => $file->getClientOriginalName(),
                    'file_type' => $file->getMimeType(),
                    'file_size' => $file->getSize(),
                ]
            );
        }

        $message = 'Medical assessment copy uploaded successfully.';

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'ok',
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    public function appointments()
    {
        Appointment::expireOverduePending();

        $request = request();
        $filters = $request->validate([
            'period' => 'nullable|in:last90,today,week,month,year,custom',
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d',
            'type' => 'nullable|in:online,walkin',
            'service' => 'nullable|string|max:120',
            'status' => 'nullable|in:Completed,Cancelled,Rejected,Missed,Expired',
            'search' => 'nullable|string|max:100',
            'per_page' => 'nullable|in:20,40,80,100',
        ]);
        $period = $filters['period'] ?? ($request->filled('date_from') || $request->filled('date_to') ? 'custom' : 'last90');
        $dateFrom = match ($period) {
            'today' => now()->toDateString(),
            'week' => now()->startOfWeek()->toDateString(),
            'month' => now()->startOfMonth()->toDateString(),
            'year' => now()->startOfYear()->toDateString(),
            'custom' => $filters['date_from'] ?? now()->subDays(89)->toDateString(),
            default => now()->subDays(89)->toDateString(),
        };
        $dateTo = $period === 'custom' ? ($filters['date_to'] ?? now()->toDateString()) : now()->toDateString();
        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }
        $typeFilter = $filters['type'] ?? '';
        $serviceFilter = $filters['service'] ?? '';
        $statusFilter = $filters['status'] ?? '';
        $searchFilter = trim($filters['search'] ?? '');
        $hasExplicitDateFilter = $request->filled('period') || $request->filled('date_from') || $request->filled('date_to');
        $perPage = (int) ($filters['per_page'] ?? 20);
        $appointmentRelations = [
            'user.healthProfile',
            'user.healthProfileStaff',
            'user.employeeHealthProfile',
            'user.dependentProfile',
            'consultation.medicalCondition',
            'consultation.attendingStaff',
            'consultation.medicines.item',
            'consultation.supplies.item',
            'consultation.medicineItem',
        ];
        $summaryQuery = Appointment::with($appointmentRelations)
            ->whereIn('status', ['Completed', 'Cancelled', 'Rejected', 'Missed', 'Expired'])
            ->where(function ($query) use ($dateFrom, $dateTo, $request, $searchFilter, $hasExplicitDateFilter) {
                if ($searchFilter === '' || $hasExplicitDateFilter) {
                    $query->whereBetween('date', [$dateFrom, $dateTo]);
                }
                if (ctype_digit((string) $request->query('highlight_appointment'))) {
                    $query->orWhere('id', (int) $request->query('highlight_appointment'));
                }
            });
        if ($typeFilter !== '') {
            $summaryQuery->whereIn('type', $typeFilter === 'walkin' ? ['walkin', 'walk-in'] : ['online']);
        }
        if ($serviceFilter !== '') {
            $summaryQuery->where('service', $serviceFilter);
        }
        if ($statusFilter !== '') {
            $summaryQuery->where('status', $statusFilter);
        }
        if ($searchFilter !== '') {
            $hasInventoryIssuances = Schema::hasTable('appointment_inventory_issuances');
            $summaryQuery->where(function ($query) use ($searchFilter, $hasInventoryIssuances) {
                $query->where('name', 'like', "%{$searchFilter}%")
                    ->orWhere('email', 'like', "%{$searchFilter}%")
                    ->orWhere('apt_id', 'like', "%{$searchFilter}%")
                    ->orWhere('student_number', 'like', "%{$searchFilter}%")
                    ->orWhereHas('consultation.medicalCondition', function ($conditionQuery) use ($searchFilter) {
                        $conditionQuery->where('name', 'like', "%{$searchFilter}%");
                    });
                if ($hasInventoryIssuances) {
                    $query->orWhereExists(function ($issuanceQuery) use ($searchFilter) {
                        $issuanceQuery->selectRaw('1')
                            ->from('appointment_inventory_issuances')
                            ->whereColumn('appointment_inventory_issuances.appointment_id', 'appointments.id')
                            ->where('appointment_inventory_issuances.item_name', 'like', "%{$searchFilter}%");
                    });
                }
                if (ctype_digit($searchFilter)) {
                    $query->orWhere('id', (int) $searchFilter);
                }
            });
        }
        $summaryPage = $summaryQuery
            ->orderByDesc('date')->orderByDesc('time')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();
        $serviceOptions = Appointment::query()->whereNotNull('service')->where('service', '<>', '')
            ->distinct()->orderBy('service')->pluck('service');
        $activeAppointments = Appointment::with($appointmentRelations)
            ->whereIn('status', Appointment::ACTIVE_BOOKING_STATUSES)
            ->orderByRaw("CASE LOWER(status)
                WHEN 'pending' THEN 0
                WHEN 'approved' THEN 1
                WHEN 'scheduled' THEN 2
                ELSE 8
            END")
            ->orderBy('date')
            ->orderBy('time')
            ->latest()
            ->get();
        $appointments = $activeAppointments->concat($summaryPage->getCollection());
        $completedAppointments = $appointments->filter(
            fn ($appointment) => strtolower(trim((string) $appointment->status)) === 'completed'
        );
        $earliestLoadedAt = $appointments->pluck('created_at')->filter()->min();
        $approvalAuditTimes = ActivityLog::query()
            ->when($earliestLoadedAt, fn ($query) => $query->where('created_at', '>=', $earliestLoadedAt))
            ->where(function ($query) {
                $query->where(function ($statusQuery) {
                    $statusQuery->where('action', 'Status Updated')
                        ->where('description', 'like', 'Updated Appointment #% status to Approved%');
                })->orWhere(function ($rescheduleQuery) {
                    $rescheduleQuery->where('action', 'Appointment Rescheduled')
                        ->where('description', 'like', 'Rescheduled Appointment #% to % Status set to Approved.%');
                });
            })
            ->get(['description', 'created_at'])
            ->map(function ($log) {
                if (!preg_match('/Appointment #(\d+)/i', (string) $log->description, $matches)) {
                    return null;
                }

                return [
                    'appointment_id' => (int) $matches[1],
                    'created_at' => $log->created_at,
                ];
            })
            ->filter()
            ->groupBy('appointment_id')
            ->map(fn ($logs) => $logs->sortBy('created_at')->first()['created_at']);
        $consultationsByMatchKey = collect();

        if ($completedAppointments->isNotEmpty()) {
            $consultationsByMatchKey = Consultation::query()
                ->with(['medicalCondition', 'attendingStaff', 'medicines.item', 'supplies.item', 'medicineItem'])
                ->whereIn('user_id', $completedAppointments->pluck('user_id')->filter()->unique())
                ->whereIn('consultation_date', $completedAppointments->pluck('date')->filter()->unique())
                ->latest('consultation_date')
                ->latest('time_in')
                ->get()
                ->groupBy(function ($consultation) {
                    $service = strtolower(trim(preg_replace('/\s+/', ' ', (string) $consultation->service)));
                    return $consultation->user_id . '|'
                        . optional($consultation->consultation_date)->format('Y-m-d') . '|'
                        . $service;
                });
        }

        $consultationCandidates = $completedAppointments->map(fn ($appointment) => $appointment->consultation)
            ->filter()->merge($consultationsByMatchKey->flatten(1));
        $certificateCodes = $consultationCandidates->pluck('certificate_type')->filter()->unique();
        $clearanceLabels = collect();
        if ($certificateCodes->isNotEmpty()) {
            // Historical selections remain readable after a type is disabled or removed.
            $clearanceLabels = MarClearanceType::withTrashed()->whereIn('code', $certificateCodes)->pluck('name', 'code');
            MarClearanceSubcategory::withTrashed()->with('clearanceType')->whereIn('code', $certificateCodes)->get()
                ->each(function ($subcategory) use ($clearanceLabels) {
                    $parent = trim((string) $subcategory->clearanceType?->name);
                    $clearanceLabels->put($subcategory->code, ($parent !== '' ? $parent.' - ' : '').$subcategory->name);
                });
        }
        $referralCodes = $consultationCandidates->pluck('referral_type')->filter()->unique();
        $referralLabels = $referralCodes->isEmpty() ? collect() : ClinicServiceOption::query()
            ->forGroup(ClinicServiceOption::GROUP_REFERRAL)->whereIn('code', $referralCodes)->pluck('name', 'code');

        $inventoryIssuances = Schema::hasTable('appointment_inventory_issuances')
            ? AppointmentInventoryIssuance::whereIn('appointment_id', $appointments->pluck('id'))
                ->orderBy('issued_on')->orderBy('id')->get()->groupBy('appointment_id')
            : collect();

        $appointments->each(function ($appointment) use ($consultationsByMatchKey, $approvalAuditTimes, $clearanceLabels, $referralLabels, $inventoryIssuances) {
            $issued = $inventoryIssuances->get($appointment->id, collect());
            $line = fn ($entry) => $entry->item_name.' - '
                .$this->formatInventoryQuantity((float) $entry->quantity).' '.$entry->unit
                .' (Issued '.$entry->issued_on->format('M d, Y').')';
            $appointment->inventory_dispensing_payload = [
                'medicines' => $issued->filter(fn ($entry) => strtolower($entry->item_category) === 'medicine')->map($line)->values()->all(),
                'supplies' => $issued->filter(fn ($entry) => strtolower($entry->item_category) !== 'medicine')->map($line)->values()->all(),
            ];
            $appointment->approved_at_display = $appointment->approved_at
                ?: $approvalAuditTimes->get((int) $appointment->id);
            $isCompleted = strtolower(trim((string) $appointment->status)) === 'completed';
            $consultation = $isCompleted ? $appointment->consultation : null;

            if ($isCompleted && !$consultation && $appointment->user_id && $appointment->date) {
                $service = strtolower(trim(preg_replace('/\s+/', ' ', (string) $appointment->service)));
                $key = $appointment->user_id . '|'
                    . Carbon::parse($appointment->date)->format('Y-m-d') . '|'
                    . $service;
                $candidates = $consultationsByMatchKey->get($key, collect());
                $source = strtolower(trim((string) $appointment->type));
                $expectedSource = in_array($source, ['online', 'walkin', 'walk-in'], true)
                    ? ($source === 'online' ? 'online' : 'walkin')
                    : null;
                $consultation = $expectedSource
                    ? $candidates->first(fn ($candidate) => strtolower(trim((string) $candidate->consultation_source)) === $expectedSource)
                    : $candidates->first();
            }

            $appointment->clinical_findings_comment = $isCompleted
                ? trim((string) ($consultation?->comments ?? ''))
                : '';
            $appointment->consultation_details_payload = null;

            if (!$consultation || !$isCompleted) {
                return;
            }

            $details = [];
            $addDetail = static function (string $label, $value) use (&$details): void {
                if (is_scalar($value) && trim((string) $value) !== '') {
                    $details[] = ['label' => $label, 'value' => trim((string) $value)];
                }
            };

            $addDetail('Consultation date', optional($consultation->consultation_date)->format('M d, Y'));
            $addDetail('Attending staff', $consultation->attending_staff_name ?: $consultation->attendingStaff?->name);
            foreach (['Time In' => 'time_in', 'Time Out' => 'time_out'] as $label => $field) {
                $time = trim((string) $consultation->{$field});
                if ($time !== '') {
                    $addDetail($label, Carbon::parse($time)->format('h:i A'));
                }
            }
            $addDetail('Medical condition', $consultation->medicalCondition?->name);

            if (strtolower(trim((string) $consultation->covid_status)) !== '') {
                $covidStatus = trim((string) $consultation->covid_status);
                $positiveDate = optional($consultation->covid_positive_date)->format('M d, Y');
                $addDetail('COVID-19 status', $covidStatus . ($positiveDate ? ' (' . $positiveDate . ')' : ''));
            }

            $clearances = [];
            $certificateType = trim((string) $consultation->certificate_type);
            if ($certificateType !== '' && strtolower($certificateType) !== 'none') {
                $clearances[] = ['label' => 'Type', 'value' => $clearanceLabels->get($certificateType)
                    ?: ucwords(str_replace('_', ' ', $certificateType))];
                $certificateDetails = trim((string) $consultation->certificate_details);
                if ($certificateDetails !== '') {
                    $clearances[] = ['label' => 'Details', 'value' => $certificateDetails];
                }
            }

            $referrals = [];
            $referralType = trim((string) $consultation->referral_type);
            if ($referralType !== '' && strtolower($referralType) !== 'none') {
                $referrals[] = ['label' => 'Referral', 'value' => $referralLabels->get($referralType)
                    ?: ucwords(str_replace('_', ' ', $referralType))];
                $referralDetails = trim((string) $consultation->referral_details);
                if ($referralDetails !== '') {
                    $referrals[] = ['label' => 'Details', 'value' => $referralDetails];
                }
            }

            $vitals = [];

            foreach ([
                ['Height', 'height', 'ft'],
                ['Weight', 'weight', 'lbs'],
                ['Temperature', 'temperature', '°C'],
                ['Blood pressure', 'blood_pressure', 'mmHg'],
                ['Pulse rate', 'pulse_rate', 'bpm'],
                ['Respiratory rate', 'respiratory_rate', '/min'],
            ] as [$label, $field, $unit]) {
                $value = $consultation->{$field};
                if ($value !== null && trim((string) $value) !== '') {
                    $vitals[] = ['label' => $label, 'value' => trim((string) $value) . ' ' . $unit];
                }
            }

            $medicines = $consultation->medicines
                ->map(function ($line) {
                    $name = trim((string) ($line->medicine ?: $line->item?->name));
                    if ($name === '') {
                        return '';
                    }
                    $quantity = rtrim(rtrim(number_format((float) $line->quantity, 4, '.', ''), '0'), '.');
                    $unit = trim((string) ($line->unit ?: $line->item?->dispensing_unit ?: $line->item?->unit ?: ''));
                    return $name . ' - ' . $quantity . ($unit !== '' ? ' ' . $unit : '');
                })
                ->filter(fn ($line) => trim($line) !== '')
                ->values();

            if ($medicines->isEmpty() && trim((string) $consultation->medicine) !== ''
                && strtolower(trim((string) $consultation->medicine)) !== 'none') {
                $quantity = rtrim(rtrim(number_format((float) $consultation->medicine_quantity, 4, '.', ''), '0'), '.');
                $unit = trim((string) ($consultation->medicine_unit ?: $consultation->medicineItem?->dispensing_unit ?: $consultation->medicineItem?->unit ?: ''));
                $medicines->push(trim((string) $consultation->medicine) . ' - ' . $quantity . ($unit !== '' ? ' ' . $unit : ''));
            }

            $supplies = $consultation->supplies
                ->map(function ($line) {
                    $name = trim((string) ($line->supply ?: $line->item?->name));
                    $quantity = rtrim(rtrim(number_format((float) $line->quantity, 4, '.', ''), '0'), '.');
                    $unit = trim((string) $line->unit);
                    return $name !== '' ? $name . ' - ' . $quantity . ($unit !== '' ? ' ' . $unit : '') : '';
                })
                ->filter()
                ->values();

            $appointment->consultation_details_payload = [
                'reason' => trim((string) $consultation->reason_for_visit),
                'details' => $details,
                'clearances' => $clearances,
                'referrals' => $referrals,
                'showVitals' => $vitals !== [],
                'vitals' => $vitals,
                'medicines' => $medicines->all(),
                'supplies' => $supplies->all(),
            ];
        });

        $view = view('admin.appointments', compact('appointments', 'summaryPage', 'serviceOptions', 'period', 'dateFrom', 'dateTo', 'typeFilter', 'serviceFilter', 'statusFilter', 'searchFilter', 'perPage'));

        return $request->ajax() && $request->boolean('summary_only')
            ? $view->fragment('appointment-summary-table')
            : $view;
    }

    public function inventory(?string $openedDraftId = null)
    {
        $items = Item::query()
            ->with(['medicineType', 'illnessCategory'])
            ->orderBy('name')
            ->get();
        $medicineTypes = MedicineType::query()
            ->orderBy('name')
            ->get();
        $inventoryImportMedicineTypes = $medicineTypes;
        if ($medicineTypes->isEmpty()) {
            $defaultMedicineTypes = [
                'ANALGESIC',
                'MUSCLE RELAXANT',
                'ANTIPYRETIC',
                'MUCOLYTIC',
                'DECONGESTANT',
                'ANTITUSSIVE',
                'ANTI-HYPERTENSION',
                'CORONARY DILATOR',
                'ANTIVERTIGO',
                'ANTIBIOTIC',
                'ANTISPASMODIC',
                'GASTROKINETIC/ANTIEMETIC',
                'ANTIMOTILITY',
                'ELECTROLYTE ORAL',
                'ANTACID/ANTIFLATULENT',
                'PROTON PUMP INHIBITOR',
                'ANTIHISTAMINE',
                'ANTI-ASTHMA',
                'IV SET',
                'TOPICAL OINTMENT/GEL/LOTION',
                'EYE / EAR DROPS',
            ];

            $medicineTypes = collect($defaultMedicineTypes)->map(function ($name) {
                return (object) [
                    'id' => $name,
                    'name' => $name,
                ];
            });
        }
        $reportMonth = now()->format('Y-m');

        $ownedDrafts = \App\Models\InventoryImportDraft::query()->where('user_id', auth()->id())
            ->orderByDesc('updated_at')->orderByDesc('id')->get();
        $inventoryImportDrafts = $ownedDrafts->map(fn ($draft) => [
            'id' => $draft->id,
            'source_name' => $draft->payload['source_name'] ?? 'Inventory upload',
            'row_count' => count($draft->payload['rows'] ?? []),
            'updated_at' => $draft->updated_at,
        ]);
        // Only the explicitly opened file is rendered as an editable review.
        $draft = $ownedDrafts->firstWhere('id', $openedDraftId);
        $inventoryImportPreview = $draft?->preview();

        $existingUnits = $items->pluck('unit')->merge($items->pluck('dispensing_unit'))
            ->merge(collect($inventoryImportPreview['rows'] ?? [])->pluck('unit'))->all();
        $inventoryUnitGroups = app(\App\Services\InventoryUnitCatalog::class)->groups($existingUnits);
        $canAddInventoryUnit = app(\App\Services\ModulePermissionService::class)->can(auth()->user(), 'inventory.manage');

        return view('admin.inventory', compact('items', 'medicineTypes', 'inventoryImportMedicineTypes', 'reportMonth', 'inventoryImportPreview', 'inventoryImportDrafts', 'inventoryUnitGroups', 'canAddInventoryUnit'));
    }

    public function inventoryItemMovements(Item $item)
    {
        $movements = $item->movements()
            ->with('user:id,name')
            ->get()
            ->map(function (InventoryMovement $movement): array {
                return [
                    'type' => $movement->type,
                    'quantity' => $movement->quantity,
                    'stock_before' => $movement->stock_before,
                    'stock_after' => $movement->stock_after,
                    'unit' => $movement->unit,
                    'notes' => $movement->notes,
                    'reason' => $movement->reason,
                    'user_name' => $movement->user?->name,
                    'patient_type' => $movement->patient_type,
                    'patient_name' => $movement->patient_name,
                    'patient_identifier_type' => $movement->patient_identifier_type,
                    'patient_identifier' => $movement->patient_identifier,
                    'appointment_reference' => $movement->appointment_reference,
                    'created_at' => $movement->created_at?->format('M d, Y g:i A'),
                    'created_date' => $movement->created_at?->format('M d, Y'),
                    'created_date_iso' => $movement->created_at?->format('Y-m-d'),
                    'created_time' => $movement->created_at?->format('g:i A'),
                    'created_at_iso' => $movement->created_at?->toIso8601String(),
                ];
            })
            ->values();

        return response()->json(['movements' => $movements]);
    }

    public function reports()
{
    Appointment::expireOverduePending();

   
    $appointments = Appointment::all();
    $total = Appointment::count();
    $approved = Appointment::where('status', 'Approved')->count();
    $cancelled = Appointment::whereIn('status', ['Cancelled', 'Rejected'])->count();
    

    $lowStockCount = Item::whereColumn('quantity', '<=', 'minimum_stock')->where('quantity', '>', 0)->count(); 
    
   
    $appointmentsToday = Appointment::where('status', 'Approved')
                                    ->whereDate('date', \Carbon\Carbon::today())
                                    ->count();


    $totalConsultations = Appointment::where('status', 'Approved')
                                     ->whereMonth('date', \Carbon\Carbon::now()->month)
                                     ->count();

    $items = Item::all();

    return view('admin.reports', compact(
        'appointments', 'total', 'approved', 'cancelled', 
        'lowStockCount', 'appointmentsToday', 'totalConsultations', 'items'
    ));
}

    public function settings()
    {
        $admin = Auth::user();
        $settings = Setting::first();
        if(!$settings) { $settings = new Setting(); }
        $cmsProfile = $admin ? $this->buildCmsAdminProfile($admin) : [];

        return view('admin.settings', compact('admin', 'settings', 'cmsProfile'));
    }

    public function settingsPersonal(EmergencyTwoFactorService $twoFactor)
    {
        $admin = Auth::user();
        $settings = Setting::first();
        if(!$settings) { $settings = new Setting(); }
        $admin?->loadMissing(['adminProfile', 'employeeHealthProfile']);
        $cmsProfile = $admin ? $this->buildCmsAdminProfile($admin) : [];
        $reportIdentity = $admin && Schema::hasTable('admins')
            ? $this->findLinkedAdminProfile($admin)
            : null;
        $canEditReportCredentials = $admin
            && Schema::hasTable('admins')
            && !$this->isStudentAssistantAccount($admin)
            && in_array(User::normalizeRole((string) $admin->user_role), [User::ROLE_ADMIN, User::ROLE_SUPERADMIN], true);
        $canEditReportPosition = $admin
            && Schema::hasTable('admins')
            && $this->isSuperadminAccount($admin);

        $emergencyAccount = $admin && Schema::hasTable('emergency_accounts')
            ? EmergencyAccount::query()->where('email', strtolower(trim((string) $admin->email)))->first()
            : null;
        $emergencyPasswordRequest = $emergencyAccount && Schema::hasTable('emergency_password_change_requests')
            ? $emergencyAccount->passwordChangeRequests()->latest()->first()
            : null;

        $isPrimaryEmergencyDeveloper = $admin
            && $this->canAccessApiTesting($admin)
            && $this->isSuperadminAccount($admin)
            && strtolower(trim((string) $admin->email)) === strtolower(trim((string) config('services.emergency.email', '')));
        $hasPrimaryEmergencyAuthenticator = $isPrimaryEmergencyDeveloper && Schema::hasTable('system_settings')
            && $twoFactor->hasAuthenticator((string) $admin->email);
        $hasManagedEmergencyAuthenticator = $emergencyAccount && Schema::hasTable('system_settings')
            && $twoFactor->hasAuthenticator((string) $emergencyAccount->email);

        return view('admin.settings-personal', compact('admin', 'settings', 'cmsProfile', 'reportIdentity', 'canEditReportCredentials', 'canEditReportPosition', 'emergencyAccount', 'emergencyPasswordRequest', 'isPrimaryEmergencyDeveloper', 'hasPrimaryEmergencyAuthenticator', 'hasManagedEmergencyAuthenticator'));
    }

    private function myHealthProfileDocumentDefinitions(
        ?EmployeeHealthProfile $employeeProfile = null,
        bool $includeStudentPhoto = false
    ): array
    {
        $definitions = [
            'health_form' => ['field' => 'staff_health_form_pdf_path', 'type' => 'Health Form'],
            'health_declaration' => ['field' => 'health_declaration', 'type' => 'Health Declaration'],
        ];

        if ($includeStudentPhoto) {
            $definitions['student_photo'] = ['field' => 'student_photo', 'type' => '2x2 Photo'];
        }
        $definitions['medical_certificate'] = ['field' => 'medical_certificate', 'type' => 'Medical Certificate'];
        $definitions['chest_xray_document'] = ['field' => 'chest_xray_document', 'type' => 'Chest Xray'];
        if ($employeeProfile && (bool) $employeeProfile->has_disability) {
            $definitions['pwd_id_proof'] = ['field' => 'pwd_id_proof', 'type' => 'PWD'];
        }

        return $definitions;
    }

    private function canUseMyHealthProfile(?User $admin): bool
    {
        if (!$admin) {
            return false;
        }

        $currentRole = User::normalizeRole((string) ($admin->user_role ?? ''));
        $accessLevel = strtolower(trim((string) ($admin->adminProfile?->access_level ?? '')));
        $isClinicStaff = $currentRole === User::ROLE_ADMIN
            && in_array($accessLevel, ['clinic_staff', 'clinic staff', 'staff'], true);

        return $currentRole === User::ROLE_SUPERADMIN || $isClinicStaff;
    }

    public function myHealthProfile()
    {
        $admin = Auth::user();
        abort_unless($admin, 403);

        $admin->loadMissing(['adminProfile', 'employeeHealthProfile']);
        $currentRole = User::normalizeRole((string) ($admin->user_role ?? ''));
        $accessLevel = strtolower(trim((string) ($admin->adminProfile?->access_level ?? '')));
        $isClinicStaff = $currentRole === User::ROLE_ADMIN
            && in_array($accessLevel, ['clinic_staff', 'clinic staff', 'staff'], true);

        abort_unless($currentRole === User::ROLE_SUPERADMIN || $isClinicStaff, 403);

        $employeeProfile = $admin->employeeHealthProfile;
        $activeHealthFormRequest = $employeeProfile?->correctionRequests()
            ->where('user_id', $admin->id)
            ->whereIn('type', [
                HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION,
                HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM,
            ])
            ->active()->latest('requested_at')->latest('id')->first();
        $awaitingHealthFormReview = $employeeProfile?->isAwaitingHealthFormReview() ?? false;
        $documentDefinitions = $this->myHealthProfileDocumentDefinitions($employeeProfile);
        $healthFiles = $this->healthFiles();
        $documentRows = collect($documentDefinitions)
            ->map(function (array $definition, string $key) use ($employeeProfile, $healthFiles): array {
                $path = $employeeProfile
                    ? $healthFiles->normalizePath($employeeProfile->{$definition['field']} ?? null)
                    : '';
                $fileName = basename($path);
                $isUploaded = $path !== ''
                    && $fileName !== ''
                    && $fileName !== '.'
                    && $fileName !== DIRECTORY_SEPARATOR
                    && $healthFiles->exists($path);

                return [
                    'key' => $key,
                    'type' => $definition['type'],
                    'name' => $isUploaded ? $fileName : 'Missing',
                    'uploaded' => $isUploaded,
                    'view_url' => $isUploaded && $employeeProfile
                        ? ($key === 'health_form'
                            ? route('walkin.employeeHealthForm', ['employeeProfile' => $employeeProfile->id])
                            : route('walkin.employeeDocument', [
                                'employeeProfile' => $employeeProfile->id,
                                'document' => $key,
                            ]))
                        : null,
                    'download_url' => $isUploaded
                        ? route('admin.settings.health-profile.document.download', ['document' => $key])
                        : null,
                    'uploaded_at' => $isUploaded
                        ? (optional($employeeProfile?->updated_at)->format('M j, Y') ?: 'Date unavailable')
                        : '-',
                ];
            })
            ->values()
            ->all();
        $healthFormVersions = [];

        if ($employeeProfile) {
            $healthFormStatus = trim((string) ($employeeProfile->clearance_status ?: $employeeProfile->submission_status ?: 'Submitted'));
            $healthFormVersions[] = [
                'version' => 1,
                'label' => 'Version 1',
                'is_current' => true,
                'status' => $activeHealthFormRequest
                    ? ($activeHealthFormRequest->type === HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION
                        ? 'Correction Requested' : 'New Form Requested')
                    : ($awaitingHealthFormReview ? 'Pending Approval' : ucwords(str_replace(['_', '-'], ' ', $healthFormStatus))),
                'submitted_at' => optional($employeeProfile->form_date)->format('M j, Y')
                    ?: optional($employeeProfile->created_at)->format('M j, Y')
                    ?: 'Date unavailable',
                'documents' => $documentRows,
            ];
        }

        return view('admin.my_health_profile', [
            'admin' => $admin,
            'employeeProfile' => $employeeProfile,
            'healthFormVersions' => $healthFormVersions,
            'documentRows' => $documentRows,
            'activeHealthFormRequest' => $activeHealthFormRequest,
            'awaitingHealthFormReview' => $awaitingHealthFormReview,
        ]);
    }

    public function uploadMyHealthProfileDocument(Request $request, string $document)
    {
        $admin = Auth::user();
        $admin?->loadMissing(['adminProfile', 'employeeHealthProfile']);
        abort_unless($this->canUseMyHealthProfile($admin), 403);

        $employeeProfile = $admin->employeeHealthProfile;
        abort_unless($employeeProfile, 404);

        $definitions = $this->myHealthProfileDocumentDefinitions($employeeProfile);
        abort_unless(isset($definitions[$document]), 404);

        $documentExtensions = $document === 'pwd_id_proof' ? 'pdf' : 'pdf,jpg,jpeg,png';
        $validated = $request->validate([
            'document' => ['required', 'file', 'mimes:' . $documentExtensions, 'extensions:' . $documentExtensions, 'max:1024'],
        ], [
            'document.max' => 'The document must not be larger than 1 MB.',
        ]);

        $storageFolders = [
            'health_form' => 'health_profile_employees/health_forms',
            'health_declaration' => 'health_profile_employees/health_declarations',
            'medical_certificate' => 'health_profile_employees/medical_certificates',
            'chest_xray_document' => 'health_profile_employees/chest_xray_documents',
            'pwd_id_proof' => 'health_profile_employees/pwd_id_proofs',
        ];
        $field = $definitions[$document]['field'];
        $healthFiles = $this->healthFiles();
        $oldPath = $healthFiles->normalizePath($employeeProfile->{$field} ?? null);
        $newPath = $healthFiles->store($validated['document'], $storageFolders[$document]);

        $employeeProfile->{$field} = $newPath;
        $employeeProfile->save();

        if ($oldPath !== '' && $oldPath !== $newPath) {
            $healthFiles->delete($oldPath);
        }

        return redirect()
            ->route('admin.settings.health-profile')
            ->with('success', $definitions[$document]['type'] . ' uploaded successfully.');
    }

    public function downloadMyHealthProfileDocument(string $document)
    {
        $admin = Auth::user();
        $admin?->loadMissing(['adminProfile', 'employeeHealthProfile']);
        abort_unless($this->canUseMyHealthProfile($admin), 403);

        $employeeProfile = $admin->employeeHealthProfile;
        abort_unless($employeeProfile, 404);

        $definitions = $this->myHealthProfileDocumentDefinitions($employeeProfile);
        abort_unless(isset($definitions[$document]), 404);

        $healthFiles = $this->healthFiles();
        $path = $healthFiles->normalizePath($employeeProfile->{$definitions[$document]['field']} ?? null);
        abort_if($path === '' || !$healthFiles->exists($path), 404, 'Uploaded document not found.');

        return $healthFiles->download($path, basename($path), [
            'Content-Type' => $healthFiles->mimeType($path) ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function settingsClinic()
    {
        $admin = Auth::user();
        $settings = Setting::first();
        if(!$settings) { $settings = new Setting(); }
        $cmsProfile = $admin ? $this->buildCmsAdminProfile($admin) : [];

        return view('admin.settings-clinic', compact('admin', 'settings', 'cmsProfile'));
    }

    public function settingsPreferences()
    {
        $admin = Auth::user();
        $settings = Setting::first();
        if(!$settings) { $settings = new Setting(); }
        $cmsProfile = $admin ? $this->buildCmsAdminProfile($admin) : [];
        $academicYearRange = app(\App\Services\AcademicYearService::class)->configuredRange();
        $schoolYearReminder = app(\App\Services\AcademicYearReminderService::class)->initializeDefaults();
        $academicYearFrom = $academicYearRange['from'];
        $academicYearTo = $academicYearRange['to'];
        $currentSchoolYear = $academicYearFrom . '-' . $academicYearTo;
        $schoolYearReminderEnabled = $schoolYearReminder['enabled'];
        $schoolYearReminderDate = $schoolYearReminder['reminder_date'];

        return view('admin.settings-preferences', compact(
            'admin',
            'settings',
            'cmsProfile',
            'currentSchoolYear',
            'academicYearFrom',
            'academicYearTo',
            'schoolYearReminderEnabled',
            'schoolYearReminderDate'
        ));
    }

    public function handleSchoolYearReminder(Request $request)
    {
        abort_unless(optional($request->user())->canAccessPermission('settings.preferences'), 403);

        $action = $request->validate([
            'action' => ['required', Rule::in(['remind_later', 'confirm_current', 'update_year'])],
        ])['action'];
        $reminder = app(\App\Services\AcademicYearReminderService::class);

        if ($action === 'remind_later') {
            $reminder->snooze();

            return back()->with('success', 'School year reminder postponed for 7 days.');
        }

        if ($action === 'confirm_current') {
            $reminder->confirmCurrentYear();

            return back()->with('success', 'School year confirmed. We will remind you again in 10 months.');
        }

        $academicYearData = $request->validate([
            'academic_year_from' => ['required', 'integer', 'digits:4', 'between:1950,2099'],
            'academic_year_to' => ['required', 'integer', 'digits:4', 'between:1951,2100'],
        ]);
        if ((int) $academicYearData['academic_year_to'] !== (int) $academicYearData['academic_year_from'] + 1) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'academic_year_to' => 'The ending year must be one year after the starting year.',
            ]);
        }

        $currentYear = app(\App\Services\AcademicYearService::class)->configuredRange();
        if ((string) $academicYearData['academic_year_from'] === $currentYear['from']
            && (string) $academicYearData['academic_year_to'] === $currentYear['to']) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'academic_year_from' => 'Choose a different school year, or select “This school year is still current.”',
            ]);
        }

        DB::transaction(function () use ($academicYearData, $reminder): void {
            SystemSetting::putValue('academic_year_from', (string) $academicYearData['academic_year_from']);
            SystemSetting::putValue('academic_year_to', (string) $academicYearData['academic_year_to']);
            $reminder->scheduleAfterYearUpdate();
        });

        $updatedSchoolYear = $academicYearData['academic_year_from'] . '-' . $academicYearData['academic_year_to'];
        ActivityLog::create([
            'user_id' => $request->user()->id,
            'user_name' => $request->user()->name,
            'user_role' => strtolower((string) ($request->user()->user_role ?? '')),
            'action' => 'Academic Year Updated',
            'module' => 'Settings',
            'event_type' => 'update',
            'description' => 'Updated the school year to ' . $updatedSchoolYear . ' from the school year reminder.',
            'route_name' => optional($request->route())->getName(),
            'http_method' => $request->method(),
            'request_path' => '/' . ltrim($request->path(), '/'),
            'status_code' => 200,
            'subject_type' => 'settings',
            'subject_id' => 'academic_year',
            'metadata' => [
                'academic_year_from' => (string) $academicYearData['academic_year_from'],
                'academic_year_to' => (string) $academicYearData['academic_year_to'],
                'school_year_reminder_date' => $reminder->configuration()['reminder_date'],
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return back()->with('success', 'School year updated to ' . $updatedSchoolYear . '. Existing health forms and records were not changed.');
    }

    public function settingsMedicalConfiguration()
    {
        $admin = Auth::user();
        $settings = Setting::first();
        if(!$settings) { $settings = new Setting(); }
        $cmsProfile = $admin ? $this->buildCmsAdminProfile($admin) : [];

        return view('admin.settings-medical-configuration', compact('admin', 'settings', 'cmsProfile'));
    }

    public function settingsFaqs()
    {
        $admin = Auth::user();
        $faqs = Faq::query()->latest()->get();

        return view('admin.settings-faqs', compact('admin', 'faqs'));
    }

    public function storeFaq(Request $request)
    {
        $validated = $request->validate([
            'category' => ['required', 'string', 'max:120'],
            'category_new' => ['nullable', 'string', 'max:120'],
            'question' => ['required', 'string', 'max:500'],
            'answer' => ['required', 'string', 'max:10000'],
        ]);

        $category = trim($validated['category'] === '__new__'
            ? (string) ($validated['category_new'] ?? '')
            : $validated['category']);
        if ($category === '') {
            return back()->withErrors(['category_new' => 'Enter a category name.'])->withInput();
        }

        Faq::create([
            'category' => $category,
            'question' => trim($validated['question']),
            'answer' => trim($validated['answer']),
            'is_active' => true,
            'created_by' => Auth::id(),
        ]);

        return redirect()->route('admin.settings.faqs')->with('success', 'FAQ added successfully.');
    }

    public function updateFaq(Request $request, Faq $faq)
    {
        $validated = $request->validate([
            'category' => ['required', 'string', 'max:120'],
            'category_new' => ['nullable', 'string', 'max:120'],
            'question' => ['required', 'string', 'max:500'],
            'answer' => ['required', 'string', 'max:10000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $category = trim($validated['category'] === '__new__'
            ? (string) ($validated['category_new'] ?? '')
            : $validated['category']);

        if ($category === '') {
            return back()->withErrors(['category_new' => 'Enter a category name.'])->withInput();
        }

        $faq->update([
            'category' => $category,
            'question' => trim($validated['question']),
            'answer' => trim($validated['answer']),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('admin.settings.faqs')->with('success', 'FAQ updated successfully.');
    }

    public function renameFaqCategory(Request $request)
    {
        $validated = $request->validate([
            'current_category' => ['required', 'string', 'max:120'],
            'category_name' => ['required', 'string', 'max:120'],
        ]);

        $currentCategory = trim($validated['current_category']);
        $categoryName = trim($validated['category_name']);

        if ($currentCategory === '' || $categoryName === '') {
            return back()->withErrors(['category_name' => 'Enter a category name.'])->withInput();
        }

        Faq::query()
            ->where('category', $currentCategory)
            ->update(['category' => $categoryName]);

        return redirect()->route('admin.settings.faqs')->with('success', 'FAQ category updated successfully.');
    }

    public function destroyFaq(Faq $faq)
    {
        $faq->delete();

        return redirect()->route('admin.settings.faqs')->with('success', 'FAQ removed successfully.');
    }

    public function notificationsFeed(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$user) {
            return response()->json([
                'count' => 0,
                'notifications' => [],
                'pending_appointments_count' => 0,
            ], 401);
        }

        $currentRole = User::normalizeRole((string) ($user->user_role ?? ''));
        $isStudentAssistant = $currentRole === User::ROLE_ADMIN;

        $appointmentsUrl = $isStudentAssistant ? url('/assistant/appointments') : url('/admin/appointments');
        $healthRecordsUrl = route('admin.health_records') . '?tab=pending_approval';
        $readMap = is_array($user->notification_read_map) ? $user->notification_read_map : [];

        $recentPendingAppointments = Appointment::query()
            ->where('status', 'Pending')
            ->orderByDesc('created_at')
            ->get();

        $recentHealthFormSubmissions = $isStudentAssistant
            ? collect()
            : HealthProfile::query()
                ->with('user.adminProfile')
                ->where(function ($query) {
                    $query->whereIn('clearance_status', ['Pending', 'For Verification'])
                        ->orWhereNull('clearance_status')
                        ->orWhere('clearance_status', '');
                })
                ->latest('created_at')
                ->get();

        $notifications = collect();

        foreach ($recentPendingAppointments as $appointment) {
            $notifications->push([
                'id' => 'appointment-pending:' . $appointment->id . ':' . optional($appointment->updated_at)->timestamp,
                'kind' => 'appointment',
                'title' => 'New appointment request',
                'message' => 'A new appointment request is waiting for review.',
                'link' => $appointmentsUrl . '?highlight_appointment=' . $appointment->id,
            ]);
        }

        foreach ($recentHealthFormSubmissions as $healthProfile) {
            $notifications->push([
                'id' => 'health-form:' . $healthProfile->id . ':' . optional($healthProfile->created_at)->timestamp,
                'kind' => 'health',
                'title' => 'New health form submission',
                'message' => 'A student submitted a health record for verification.',
                'link' => $healthRecordsUrl . '&highlight_health=' . $healthProfile->id,
            ]);
        }

        $unread = $notifications
            ->filter(function (array $notification) use ($readMap) {
                return !isset($readMap[$notification['id']]);
            })
            ->values();

        return response()->json([
            'count' => $unread->count(),
            'notifications' => $unread,
            'pending_appointments_count' => $recentPendingAppointments->count(),
        ]);
    }

    public function markAllAdminNotificationsRead(Request $request)
    {
        $user = Auth::user();

        if (!$user) {
            return back()->with('error', 'Unable to mark notifications as read.');
        }

        $notificationIds = collect((array) $request->input('notification_ids', []))
            ->map(fn ($id) => trim((string) $id))
            ->filter()
            ->unique()
            ->values();

        if ($notificationIds->isEmpty()) {
            return back()->with('success', 'No unread notifications to update.');
        }

        $readMap = is_array($user->notification_read_map) ? $user->notification_read_map : [];
        $timestamp = now()->toIso8601String();

        foreach ($notificationIds as $notificationId) {
            $readMap[$notificationId] = $timestamp;
        }

        $user->notification_read_map = $readMap;
        $user->save();

        $redirectTo = trim((string) $request->input('redirect_to', ''));
        if ($redirectTo !== '' && (str_starts_with($redirectTo, '/') || str_starts_with($redirectTo, url('/')))) {
            return redirect()->to($redirectTo)->with('success', 'All notifications marked as read.');
        }

        return back()->with('success', 'All notifications marked as read.');
    }

    // ==========================================
    //  PART 2: ACTION METHODS (The Real Logic)
    // ==========================================

    // --- 1. APPOINTMENT ACTIONS ---
    public function updateDoctorAvailability(Request $request)
    {
        $request->validate([
            'available' => ['required', 'boolean'],
        ]);

        $workflow = app(\App\Services\ClinicWorkflowService::class);
        abort_unless($workflow->canManageDoctorAvailability($request->user()), 403);

        $available = $request->boolean('available');
        if ($available && $workflow->clinicIsClosed()) {
            $workflow->setDoctorAvailability(false);

            return redirect()->back()->with('error', 'The clinic is closed. Doctor availability will remain off until the clinic reopens.');
        }

        $wasAvailable = $workflow->doctorIsAvailable();

        $workflow->setDoctorAvailability($available);

        if ($wasAvailable !== $available) {
            ActivityLog::create([
                'user_id' => auth()->id(),
                'user_name' => auth()->user()?->name ?: 'Clinic Administrator',
                'action' => $available ? 'Doctor Marked Available' : 'Doctor Marked Out',
                'description' => $available
                    ? 'Doctor availability was changed to available from the Clinic Workspace.'
                    : 'Doctor availability was changed to out from the Clinic Workspace.',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        return redirect()->back()->with(
            'success',
            $available
                ? 'Doctor marked as in.'
                : 'Doctor marked as out.'
        );
    }

    public function updateStatus($id, $status)
    {
        $appointmentScheduling = app(\App\Services\AppointmentSchedulingService::class);
        $previousStatus = '';
        $statusError = null;
        $actionMessage = trim((string) request()->query('message', ''));
        if (!in_array($status, ['Approved', 'Rejected'], true)) {
            return redirect()->back()->with('error', 'Appointments can only be approved or rejected by clinic staff.');
        }
        if ($status === 'Rejected' && $actionMessage === '') {
            return redirect()->back()->with('error', 'Please provide a reason for rejecting this appointment.');
        }
        $appointment = DB::transaction(function () use ($id, $status, $appointmentScheduling, $actionMessage, &$previousStatus, &$statusError) {
            $appointmentScheduling->lockSchedule();
            $appointment = Appointment::query()->lockForUpdate()->find($id);
            if (!$appointment) {
                return null;
            }

            if ($status !== 'Cancelled' && $appointmentScheduling->hasReservedSlot(
                (string) $appointment->date,
                substr((string) $appointment->time, 0, 5),
                (int) $appointment->id
            )) {
                $statusError = 'That time slot is already assigned to another appointment. The status was not changed.';
                return null;
            }

            $previousStatus = (string) $appointment->status;
            $appointment->status = $status;
            if ($status === 'Approved') {
                $appointment->approved_at = $appointment->approved_at ?: now();

                if (Schema::hasColumn('appointments', 'approval_message')) {
                    $appointment->approval_message = trim((string) request()->query('message', '')) ?: null;
                }

                if (Schema::hasColumn('appointments', 'approval_reminders')) {
                    $appointment->approval_reminders = collect((array) request()->query('reminders', []))
                        ->map(fn ($reminder) => trim((string) $reminder))
                        ->filter()
                        ->values()
                        ->all();
                }

                $appointment->appointment_reminder_email_sent_at = null;
            }
            if ($status === 'Rejected' && $actionMessage !== '') {
                $appointment->remarks = $actionMessage;
            }
            $appointment->save();

            return $appointment;
        });

        if (!$appointment) {
            return redirect()->back()->with('error', $statusError ?: 'Appointment not found.');
        }

        if ($appointment->user && $previousStatus !== $status) {
            $emailEvent = match (strtolower(trim((string) $status))) {
                'approved' => 'approved',
                'cancelled' => 'cancelled',
                'rejected' => 'rejected',
                'rescheduled' => 'rescheduled',
                default => null,
            };

            if ($emailEvent !== null) {
                app(StudentNotificationMailer::class)->sendAppointmentNotice($appointment->user, $appointment, $emailEvent);
            }
        }

        \App\Models\ActivityLog::create([
            'user_id'     => auth()->id(), 
            'user_name'   => auth()->user()->name,
            'action'      => 'Status Updated',
            'description' => "Updated Appointment #$id status to $status" . ($actionMessage !== '' ? ". Message: {$actionMessage}" : ''),
            'ip_address'  => request()->ip(),
            'user_agent'  => request()->userAgent(),
        ]);

        return redirect()->back()->with('success', "Appointment marked as $status.");
    }

    public function reschedule($id, Request $request)
    {
        $appointmentScheduling = app(\App\Services\AppointmentSchedulingService::class);
        $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i', Rule::in($appointmentScheduling->bookableTimeSlots())],
            'reschedule_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $selectedDate = Carbon::createFromFormat('Y-m-d', $request->date)->startOfDay();
        if ($selectedDate->lt(Carbon::today())) {
            return redirect()->back()->withInput()->with('error', 'Past dates are not available.');
        }

        if ($selectedDate->isWeekend()) {
            return redirect()->back()->withInput()->with('error', 'Appointments are available from Monday to Friday only.');
        }

        $selectedDateTime = Carbon::createFromFormat('Y-m-d H:i', $request->date . ' ' . $request->time);
        if ($selectedDateTime->lt(Carbon::now())) {
            return redirect()->back()->withInput()->with('error', 'Please choose a future appointment time.');
        }

        $scheduledClosure = app(\App\Services\ClinicWorkflowService::class)->activeClosure($selectedDateTime);
        if ($scheduledClosure) {
            $reopening = $scheduledClosure['ends_at']
                ? ' Reopening is expected on ' . $scheduledClosure['ends_at']->format('M d, Y g:i A') . '.'
                : '';

            return redirect()->back()->withInput()->with(
                'error',
                'That appointment time falls within a temporary clinic closure.' . $reopening . ' Please choose another schedule.'
            );
        }

        $rescheduleError = null;
        $appointment = DB::transaction(function () use ($id, $request, $appointmentScheduling, &$rescheduleError) {
            $appointmentScheduling->lockSchedule();
            $appointment = Appointment::query()->lockForUpdate()->find($id);
            if (!$appointment) {
                return null;
            }

            if ($appointmentScheduling->hasReservedSlot(
                $request->date,
                $request->time,
                (int) $appointment->id
            )) {
                $rescheduleError = 'That time slot is already taken. Please choose another time.';
                return null;
            }

            if ($appointmentScheduling->dailyAppointmentCount(
                $request->date,
                (int) $appointment->id
            ) >= 10) {
                $rescheduleError = 'That date is fully booked. Please choose another date.';
                return null;
            }

            $appointment->date = $request->date;
            $appointment->time = $request->time;
            $appointment->status = 'Approved';
            $appointment->approved_at = $appointment->approved_at ?: now();
            $appointment->appointment_reminder_email_sent_at = null;
            $appointment->save();

            return $appointment;
        });

        if (!$appointment) {
            return redirect()->back()->withInput()->with('error', $rescheduleError ?: 'Appointment not found.');
        }

        if ($appointment->user) {
            app(StudentNotificationMailer::class)->sendAppointmentNotice($appointment->user, $appointment, 'rescheduled');
        }

        // LOGS CODES
        \App\Models\ActivityLog::create([
            'user_id'     => auth()->id(),
            'user_name'   => auth()->user()->name,
            'action'      => 'Appointment Rescheduled', 
            'description' => "Rescheduled Appointment #$id to $request->date at $request->time. Status set to Approved." . ($request->filled('reschedule_reason') ? " Reason: {$request->reschedule_reason}" : ''), 
            'ip_address'  => request()->ip(),
            'user_agent'  => request()->userAgent(),
        ]);

        return redirect()->back()->with('success', "Appointment rescheduled successfully.");
    }

    // --- 2. INVENTORY ACTIONS ---
private function inventoryDispensingConfiguration(Request $request): array
{
    $stockUnit = trim((string) $request->input('unit', 'pcs')) ?: 'pcs';
    $dispensingUnit = trim((string) $request->input('dispensing_unit', '')) ?: null;
    $unitsPerStockUnit = $request->filled('units_per_stock_unit')
        ? max(1, (int) $request->input('units_per_stock_unit'))
        : null;

    if ($dispensingUnit !== null && mb_strtolower($dispensingUnit) === mb_strtolower($stockUnit)) {
        $unitsPerStockUnit = 1;
    }

    return [
        'dispensing_unit' => $dispensingUnit,
        'units_per_stock_unit' => $unitsPerStockUnit,
    ];
}

public function storeItem(Request $request)
{
    $normalizer = new InventoryDataNormalizer();
    $request->validate([
        'name' => ['required', 'string', 'max:255'],
        'category' => ['required', 'string', 'max:255'],
        'consultation_issuable' => ['nullable', 'boolean'],
        'stock_number' => ['nullable', 'string', 'max:50'],
        'consumed' => ['nullable', 'integer', 'min:0'],
        'quantity' => ['required', 'integer', 'min:0'],
        'unit' => ['required', 'string', 'max:50'],
        'minimum_stock' => ['nullable', 'integer', 'min:0'],
        'dispensing_unit' => ['nullable', 'string', 'max:50'],
        'units_per_stock_unit' => ['nullable', 'integer', 'min:1'],
        'date_added' => ['required', 'string'],
        'medicine_type_id' => ['nullable', 'string', 'max:255'],
        'medicine_type_custom' => ['nullable', 'string', 'max:255'],
        'expiration_date' => ['nullable', 'string', 'max:50', function ($attribute, $value, $fail) use ($normalizer) {
            if (filled($value) && $normalizer->normalizeExpirationDate((string) $value) === null) {
                $fail('Enter a valid expiration month and year.');
            }
        }],
    ]);

    $totalStock = (int) $request->input('quantity', 0);
    $consumedStock = (int) $request->input('consumed', 0);
    if ($consumedStock > $totalStock) {
        throw ValidationException::withMessages([
            'consumed' => ['Consumed stock cannot exceed the total stock.'],
        ]);
    }

    // 1. Prepare data and sanitize medicine-specific fields
    $data = $request->all();
    $data['date_added'] = $normalizer->normalizeDate($request->input('date_added')) ?: now()->toDateString();
    $data = array_replace($data, (new \App\Services\InventoryExpirationInput())->resolve($request->all()));
    $data['unit'] = trim((string) $request->input('unit', 'pcs')) ?: 'pcs';
    $data['consultation_issuable'] = $request->category === 'Supplies'
        ? $request->boolean('consultation_issuable')
        : true;
    if (Schema::hasColumn('items', 'stock_number')) {
        $data['stock_number'] = trim((string) $request->input('stock_number', '')) ?: null;
    }
    $data['consumed'] = $consumedStock;
    $data['quantity'] = $totalStock - $consumedStock;
    $data['starting_stock'] = $totalStock;
    $data['minimum_stock'] = $request->filled('minimum_stock') ? (int) $request->input('minimum_stock') : 10;
    $data = array_replace($data, $this->inventoryDispensingConfiguration($request));
    $selectedMedicineType = null;
    $medicineTypeValue = trim((string) $request->input('medicine_type_id', ''));
    $medicineTypeCustom = trim((string) $request->input('medicine_type_custom', ''));
    if ($medicineTypeValue === '__custom__' || $medicineTypeCustom !== '') {
        $medicineTypeName = $medicineTypeCustom !== '' ? $medicineTypeCustom : trim((string) $request->input('medicine_type_id', ''));
        if ($medicineTypeName !== '' && $medicineTypeName !== '__custom__') {
            $selectedMedicineType = MedicineType::firstOrCreate(['name' => $medicineTypeName]);
        }
    } elseif ($medicineTypeValue !== '') {
        $selectedMedicineType = ctype_digit($medicineTypeValue)
            ? MedicineType::find((int) $medicineTypeValue)
            : MedicineType::firstOrCreate(['name' => $medicineTypeValue]);
    }
    $data['medicine_type_id'] = $selectedMedicineType?->id;
    $data['medicine_type'] = $selectedMedicineType?->name;
    if ($request->category !== 'Medicine') {
        $data['medicine_type_id'] = null;
        $data['medicine_type'] = null;
        if ($request->category !== 'Supplies') {
            $data['expiration_date'] = null;
        }
        if ($request->category !== 'Supplies') {
            $data['dispensing_unit'] = null;
            $data['units_per_stock_unit'] = null;
        }
    }

    $item = Item::create($data);
    $this->recordInventoryMovement(
        $item,
        'created',
        (float) $item->starting_stock,
        0,
        (float) $item->starting_stock,
        'Initial stock encoded.'
    );
    if ((float) $item->consumed > 0) {
        $this->recordInventoryMovement(
            $item,
            'consumed',
            (float) $item->consumed,
            (float) $item->starting_stock,
            (float) $item->quantity,
            'Initial consumed quantity encoded.'
        );
    }

    // 2. LOGS CODES
    $typeInfo = $item->medicine_type ? " ({$item->medicine_type})" : "";
    $expInfo = $item->expiration_date ? " | Exp: " . $item->expiration_date->format('M d, Y') : "";
    $conversionInfo = $item->hasDispensingConversion()
        ? " | Dispense as: {$item->dispensing_unit} ({$item->units_per_stock_unit} per {$item->unit})"
        : "";

    \App\Models\ActivityLog::create([
        'user_id'     => auth()->id(),
        'user_name'   => auth()->user()->name,
        'action'      => 'Inventory Update', 
        'description' => "Added new item: " . $item->name . $typeInfo . " (Qty: " . $this->formatInventoryQuantity((float) $item->quantity) . " {$item->unit})" . $conversionInfo . $expInfo,
        'ip_address'  => request()->ip(),
        'user_agent'  => request()->userAgent(),
    ]);

    return redirect()->back()->with('success', 'New item added to inventory.');
}

public function updateItem($id, Request $request)
{
    $item = Item::find($id);
    
    if ($item) {
        $normalizer = new InventoryDataNormalizer();
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:255'],
            'consultation_issuable' => ['nullable', 'boolean'],
            'stock_number' => ['nullable', 'string', 'max:50'],
            'consumed' => ['nullable', 'integer', 'min:0'],
            'quantity' => ['required', 'integer', 'min:0'],
            'unit' => ['required', 'string', 'max:50'],
            'minimum_stock' => ['nullable', 'integer', 'min:0'],
            'dispensing_unit' => ['nullable', 'string', 'max:50'],
            'units_per_stock_unit' => ['nullable', 'integer', 'min:1'],
            'date_added' => ['required', 'date'],
            'medicine_type_id' => ['nullable', 'string', 'max:255'],
            'medicine_type_custom' => ['nullable', 'string', 'max:255'],
            'expiration_date' => ['nullable', 'string', 'max:50', function ($attribute, $value, $fail) use ($normalizer) {
                if (filled($value) && $normalizer->normalizeExpirationDate((string) $value) === null) {
                    $fail('Enter a valid expiration month and year.');
                }
            }],
        ]);

        $totalStock = (int) $request->input('quantity', 0);
        $consumedStock = (int) $request->input('consumed', 0);
        if ($consumedStock > $totalStock) {
            throw ValidationException::withMessages([
                'consumed' => ['Consumed stock cannot exceed the total stock.'],
            ]);
        }

        $oldName = $item->name;
        $oldQuantity = (float) $item->quantity;
        $oldAuditValues = $this->inventoryItemAuditValues($item);
        
        // 1. Prepare and sanitize data for update
        $data = $request->all();
        unset($data['starting_stock']);
        $data = array_replace($data, (new \App\Services\InventoryExpirationInput())->resolve($request->all(), $item));
        $data['unit'] = trim((string) $request->input('unit', 'pcs')) ?: 'pcs';
        $data['consultation_issuable'] = $request->category === 'Supplies'
            ? $request->boolean('consultation_issuable')
            : true;
        if (Schema::hasColumn('items', 'stock_number')) {
            $data['stock_number'] = trim((string) $request->input('stock_number', '')) ?: null;
        }
        $data['consumed'] = $consumedStock;
        $data['quantity'] = $totalStock - $consumedStock;
        $data['starting_stock'] = $totalStock;
        $data['minimum_stock'] = $request->filled('minimum_stock') ? (int) $request->input('minimum_stock') : (int) ($item->minimum_stock ?: 10);
        $data = array_replace($data, $this->inventoryDispensingConfiguration($request));
        $selectedMedicineType = null;
        $medicineTypeValue = trim((string) $request->input('medicine_type_id', ''));
        $medicineTypeCustom = trim((string) $request->input('medicine_type_custom', ''));
        if ($medicineTypeValue === '__custom__' || $medicineTypeCustom !== '') {
            $medicineTypeName = $medicineTypeCustom !== '' ? $medicineTypeCustom : trim((string) $request->input('medicine_type_id', ''));
            if ($medicineTypeName !== '' && $medicineTypeName !== '__custom__') {
                $selectedMedicineType = MedicineType::firstOrCreate(['name' => $medicineTypeName]);
            }
        } elseif ($medicineTypeValue !== '') {
            $selectedMedicineType = ctype_digit($medicineTypeValue)
                ? MedicineType::find((int) $medicineTypeValue)
                : MedicineType::firstOrCreate(['name' => $medicineTypeValue]);
        }
        $data['medicine_type_id'] = $selectedMedicineType?->id;
        $data['medicine_type'] = $selectedMedicineType?->name;
        if ($request->category !== 'Medicine') {
            $data['medicine_type_id'] = null;
            $data['medicine_type'] = null;
            if ($request->category !== 'Supplies') {
                $data['expiration_date'] = null;
            }
            if ($request->category !== 'Supplies') {
                $data['dispensing_unit'] = null;
                $data['units_per_stock_unit'] = null;
            }
        }

        $item->update($data);
        $item->unsetRelation('medicineType');
        $item->unsetRelation('illnessCategory');
        $newAuditValues = $this->inventoryItemAuditValues($item);
        $changes = [];
        foreach ($oldAuditValues as $field => $oldValue) {
            $newValue = $newAuditValues[$field] ?? '';
            if ($oldValue === $newValue) {
                continue;
            }

            $changes[$field] = [
                'from' => $oldValue !== '' ? $oldValue : 'Not specified',
                'to' => $newValue !== '' ? $newValue : 'Not specified',
            ];
        }
        $changeSummary = collect($changes)
            ->map(fn (array $change, string $field): string => "{$field}: {$change['from']} -> {$change['to']}")
            ->implode('; ');
        $newQuantity = (float) $item->quantity;
        $movementNotes = $changeSummary !== ''
            ? 'Updated fields: ' . $changeSummary
            : 'Stock quantity adjusted through item edit.';
        if (abs($newQuantity - $oldQuantity) > 0.00001) {
            $this->recordInventoryMovement(
                $item,
                'adjusted',
                $newQuantity - $oldQuantity,
                $oldQuantity,
                $newQuantity,
                $movementNotes
            );
        } elseif ($changes !== []) {
            $this->recordInventoryMovement($item, 'edited', 0, $oldQuantity, $newQuantity, $changeSummary);
        }

        \App\Models\ActivityLog::create([
            'user_id' => auth()->id(),
            'user_name' => auth()->user()->name,
            'user_role' => auth()->user()->user_role,
            'action' => 'Inventory Edited',
            'module' => 'Inventory',
            'event_type' => 'update',
            'description' => $changeSummary !== ''
                ? "Updated item {$oldName} (ID #{$id}). Changed fields: {$changeSummary}."
                : "Submitted an edit for item {$oldName} (ID #{$id}); no field values changed.",
            'route_name' => optional($request->route())->getName(),
            'http_method' => $request->method(),
            'request_path' => '/' . ltrim($request->path(), '/'),
            'status_code' => 302,
            'subject_type' => 'inventory_item',
            'subject_id' => (string) $item->id,
            'metadata' => ['inventory_changes' => $changes],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->back()->with('success', 'Item updated successfully.');
    }
    
    return redirect()->back()->with('error', 'Item not found.');
}

public function restockItem($id, Request $request)
{
    $item = Item::find($id);
    if (!$item) {
        return redirect()->back()->with('error', 'Item not found.');
    }

    $validated = $request->validate([
        'restock_quantity' => ['required', 'numeric', 'min:0.01'],
        'restock_date' => ['nullable', 'date'],
        'batch_number' => ['nullable', 'string', 'max:120'],
        'supplier_source' => ['nullable', 'string', 'max:255'],
        'restock_notes' => ['nullable', 'string', 'max:1000'],
    ]);

    $stockBefore = (float) $item->quantity;
    $restockQuantity = (float) $validated['restock_quantity'];
    $item->quantity = $stockBefore + $restockQuantity;

    if (trim((string) ($validated['batch_number'] ?? '')) !== '') {
        $item->batch_number = trim((string) $validated['batch_number']);
    }

    if (trim((string) ($validated['supplier_source'] ?? '')) !== '') {
        $item->supplier_source = trim((string) $validated['supplier_source']);
    }

    if (!empty($validated['restock_date'])) {
        $item->date_added = $validated['restock_date'];
    }

    $item->save();

    $this->recordInventoryMovement(
        $item,
        'restocked',
        $restockQuantity,
        $stockBefore,
        (float) $item->quantity,
        $validated['restock_notes'] ?? 'Stock restocked.'
    );

    ActivityLog::create([
        'user_id' => auth()->id(),
        'user_name' => auth()->user()->name,
        'action' => 'Inventory Restocked',
        'description' => "Restocked {$item->name}: +" . $this->formatInventoryQuantity($restockQuantity) . " {$item->unit}. Current stock: " . $this->formatInventoryQuantity((float) $item->quantity) . " {$item->unit}.",
        'ip_address' => request()->ip(),
        'user_agent' => request()->userAgent(),
    ]);

    return redirect()->back()->with('success', 'Item restocked successfully.');
}

public function issueStock($id, Request $request)
{
    $validated = $request->validate([
        'issue_quantity' => ['required', 'numeric', 'min:0.01'],
        'date_consumed' => ['required', 'date', 'before_or_equal:today'],
        'issue_reason' => ['required', Rule::in(['Dispensed to Patient', 'Clinic Usage', 'Damaged/Expired', 'Other'])],
        'issue_remarks' => ['nullable', 'string', 'max:1000'],
        'issue_request_token' => ['required', 'uuid'],
        'issue_appointment_id' => ['nullable', 'integer', 'min:1', 'prohibited_unless:issue_reason,Dispensed to Patient'],
        'issue_patient_query' => ['nullable', 'string', 'max:100', 'prohibited_unless:issue_reason,Dispensed to Patient'],
        'issue_patient_type' => ['nullable', 'string', Rule::in(['student', 'applicant', 'employee', 'dependent', 'guest', 'appointment']), 'required_with:issue_patient_record_id', 'prohibited_unless:issue_reason,Dispensed to Patient'],
        'issue_patient_record_id' => ['nullable', 'integer', 'min:1', 'required_with:issue_patient_type', 'prohibited_unless:issue_reason,Dispensed to Patient'],
    ]);

    if (($validated['issue_reason'] ?? null) === 'Dispensed to Patient'
        && trim((string) ($validated['issue_patient_query'] ?? '')) !== ''
        && empty($validated['issue_patient_record_id'])) {
        throw ValidationException::withMessages([
            'issue_patient_record_id' => 'Choose a patient from the search results, or clear the search to issue stock without a patient.',
        ]);
    }

    $issueQuantity = (float) $validated['issue_quantity'];
    $requestTokenKey = 'inventory:issue:' . (auth()->id() ?: 'guest') . ':' . $validated['issue_request_token'];

    if (!Cache::add($requestTokenKey, 'processing', now()->addMinutes(10))) {
        throw ValidationException::withMessages([
            'issue_quantity' => ['This stock issuance was already submitted. Refresh the inventory before trying again.'],
        ]);
    }

    try {
        $issueResult = DB::transaction(function () use ($id, $validated, $issueQuantity) {
        $dispensing = app(AppointmentInventoryDispensing::class);
        $patient = $dispensing->lockPatient(
            $validated['issue_patient_type'] ?? null,
            isset($validated['issue_patient_record_id']) ? (int) $validated['issue_patient_record_id'] : null
        );
        if ($patient) {
            foreach (['patient_type', 'patient_name', 'patient_identifier_type', 'patient_identifier', 'appointment_reference', 'request_token'] as $requiredAuditColumn) {
                if (!Schema::hasColumn('inventory_movements', $requiredAuditColumn)) {
                    throw ValidationException::withMessages(['issue_patient_type' => 'Patient-linked dispensing is not ready yet. Run the latest inventory migration, then try again.']);
                }
            }
        }
        $appointment = $dispensing->lockAppointment(
            isset($validated['issue_appointment_id']) ? (int) $validated['issue_appointment_id'] : null,
            $validated['issue_request_token'],
            $patient['user_id'] ?? null
        );
        if ($patient && $patient['record_type'] === 'appointment' && $appointment
            && (int) $appointment->id !== (int) $patient['record_id']) {
            throw ValidationException::withMessages(['issue_appointment_id' => 'Select the appointment shown for this patient, or clear the appointment link.']);
        }
        if (Schema::hasColumn('inventory_movements', 'request_token')
            && InventoryMovement::query()->where('request_token', $validated['issue_request_token'])->exists()) {
            throw ValidationException::withMessages(['issue_request_token' => 'This stock issuance was already saved. Refresh the inventory before trying again.']);
        }
        $item = Item::query()->lockForUpdate()->find($id);

        if (!$item) {
            throw ValidationException::withMessages([
                'issue_quantity' => ['The selected inventory item no longer exists.'],
            ]);
        }

        if ($item->requiresDispensingConversion() && !$item->hasDispensingSetup()) {
            throw ValidationException::withMessages([
                'issue_quantity' => ['Set the dispensing unit and units per stock unit before issuing this item.'],
            ]);
        }

        $availableIssueQuantity = $item->availableDispensingQuantity();
        if ($issueQuantity - $availableIssueQuantity > 0.00001) {
            $issueUnit = $item->hasDispensingSetup()
                ? ($item->dispensing_unit ?: $item->unit)
                : ($item->unit ?: 'pcs');

            throw ValidationException::withMessages([
                'issue_quantity' => [
                    'Only ' . $this->formatInventoryQuantity($availableIssueQuantity) . " {$issueUnit} are currently available.",
                ],
            ]);
        }

        $stockBefore = (float) $item->quantity;
        $stockDeduction = $item->convertDispensingQuantityToStockQuantity($issueQuantity);
        $stockAfter = max(0, $stockBefore - $stockDeduction);
        $issueUnit = $item->hasDispensingSetup()
            ? ($item->dispensing_unit ?: $item->unit)
            : ($item->unit ?: 'pcs');
        $stockUnit = $item->unit ?: 'pcs';
        $remarks = trim((string) ($validated['issue_remarks'] ?? ''));
        $conversionNote = $item->hasDispensingConversion()
            ? 'Issued ' . $this->formatInventoryQuantity($issueQuantity) . " {$issueUnit}; deducted "
                . $this->formatInventoryQuantity($stockDeduction) . " {$stockUnit} from stock."
            : null;
        $movementNotes = implode(' ', array_filter([$remarks !== '' ? $remarks : null, $conversionNote]));
        if ($appointment) {
            $movementNotes = trim($movementNotes.' Appointment: '.($appointment->apt_id ?: '#'.$appointment->id).'.');
        }

        $item->quantity = $stockAfter;
        $item->consumed = max(0, (float) ($item->consumed ?? 0)) + $stockDeduction;
        $item->save();

        if ($appointment) {
            AppointmentInventoryIssuance::create([
                'appointment_id' => $appointment->id, 'item_id' => $item->id,
                'issued_by' => auth()->id(), 'item_name' => $item->name,
                'item_category' => $item->category, 'quantity' => $issueQuantity,
                'unit' => $issueUnit, 'issued_on' => $validated['date_consumed'],
                'request_token' => $validated['issue_request_token'],
            ]);
        }

        $this->recordInventoryMovement(
            $item,
            'issued',
            -1 * $stockDeduction,
            $stockBefore,
            $stockAfter,
            $movementNotes !== '' ? $movementNotes : null,
            $validated['date_consumed'],
            $validated['issue_reason'],
            [
                'patient_type' => $patient['type_label'] ?? null,
                'patient_name' => $patient['name'] ?? null,
                'patient_identifier_type' => $patient['identifier_type'] ?? null,
                'patient_identifier' => $patient['identifier'] ?? null,
                'appointment_reference' => $appointment?->apt_id,
                'request_token' => $validated['issue_request_token'],
            ]
        );

        if (Schema::hasTable('inventory_logs')) {
            $legacyLog = [];
            $legacyMap = [
                'item_id' => $item->id,
                'user_id' => auth()->id(),
                'type' => 'issued',
                'quantity' => $stockDeduction,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'date_consumed' => $validated['date_consumed'],
                'movement_date' => $validated['date_consumed'],
                'reason' => $validated['issue_reason'],
                'purpose' => $validated['issue_reason'],
                'remarks' => $movementNotes !== '' ? $movementNotes : null,
                'notes' => $movementNotes !== '' ? $movementNotes : null,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            foreach ($legacyMap as $column => $value) {
                if (Schema::hasColumn('inventory_logs', $column)) {
                    $legacyLog[$column] = $value;
                }
            }

            if ($legacyLog !== []) {
                DB::table('inventory_logs')->insert($legacyLog);
            }
        }

            return [
                'item_name' => $item->name,
                'issued_quantity' => $issueQuantity,
                'issue_unit' => $issueUnit,
                'remaining_quantity' => $item->availableDispensingQuantity(),
                'reason' => $validated['issue_reason'],
            ];
        });
    } catch (\Throwable $exception) {
        Cache::forget($requestTokenKey);
        throw $exception;
    }

    Cache::put($requestTokenKey, 'completed', now()->addDay());

    ActivityLog::create([
        'user_id' => auth()->id(),
        'user_name' => auth()->user()->name,
        'action' => 'Inventory Stock Issued',
        'description' => 'Issued ' . $this->formatInventoryQuantity((float) $issueResult['issued_quantity'])
            . " {$issueResult['issue_unit']} of {$issueResult['item_name']}. Remaining: "
            . $this->formatInventoryQuantity((float) $issueResult['remaining_quantity'])
            . " {$issueResult['issue_unit']}. Reason: {$issueResult['reason']}.",
        'ip_address' => request()->ip(),
        'user_agent' => request()->userAgent(),
    ]);

    return redirect()->back()->with('success', 'Stock issued successfully.');
}

public function analyzeInventoryImport(Request $request, InventoryImportAnalyzer $analyzer)
{
    $validated = $request->validate([
        'inventory_import_file' => ['required', 'file', 'max:10240'],
    ]);

    $file = $request->file('inventory_import_file');
    $extension = strtolower((string) $file->getClientOriginalExtension());
    $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'csv', 'tsv', 'txt', 'json'];

    if (!in_array($extension, $allowedExtensions, true)) {
        return redirect()->back()
            ->with('inventory_import_feedback', [
                'status' => 'error',
                'title' => 'Unsupported inventory file',
                'message' => 'Upload a clear inventory image or a CSV, TSV, TXT, or JSON file.',
            ])
            ->with('error', 'Upload a clear inventory image or a CSV, TSV, TXT, or JSON file.');
    }

    $analysis = $analyzer->analyze($file);
    if (!($analysis['ok'] ?? false)) {
        return redirect()->back()
            ->with('inventory_import_feedback', [
                'status' => 'error',
                'title' => 'Inventory scan needs attention',
                'message' => (string) ($analysis['message'] ?? 'Inventory import analysis failed.'),
            ])
            ->with('error', (string) ($analysis['message'] ?? 'Inventory import analysis failed.'));
    }

    $preview = $this->buildInventoryImportPreview($analysis);
    if (empty($preview['rows'])) {
        return redirect()->back()
            ->with('inventory_import_feedback', [
                'status' => 'error',
                'title' => 'No inventory rows found',
                'message' => 'No usable inventory rows were found in the uploaded file. Try a clearer image or a CSV/TSV export.',
            ])
            ->with('error', 'No usable inventory rows were found in the uploaded file.');
    }

    $draft = \App\Models\InventoryImportDraft::create(['user_id' => auth()->id(), 'payload' => $preview]);

    ActivityLog::create([
        'user_id' => auth()->id(),
        'user_name' => auth()->user()->name,
        'action' => 'Inventory Import Analyzed',
        'description' => "Analyzed uploaded inventory file {$preview['source_name']} and prepared " . count($preview['rows']) . ' rows for review.',
        'ip_address' => $request->ip(),
        'user_agent' => $request->userAgent(),
    ]);

    return redirect()->route('admin.inventory.import.drafts.open', ['draft' => $draft->id])
        ->with('inventory_import_feedback', [
            'status' => 'success',
            'title' => 'Inventory scan ready',
            'message' => 'Review the extracted rows below, edit anything that looks wrong, then import the selected rows.',
        ])
        ->with('success', 'Inventory file analyzed. Review every row before importing.');
}

public function openInventoryImportDraft(string $draft)
{
    $ownedDraft = \App\Models\InventoryImportDraft::where('user_id', auth()->id())->whereKey($draft)->firstOrFail();

    return $this->inventory($ownedDraft->id);
}

public function commitInventoryImport(Request $request)
{
    $result = DB::transaction(function () use ($request) {
        $draft = $this->lockedInventoryImportDraft($request);
        $payload = $draft->payload;
        $rows = $this->inventoryImportDraftEdits($request, $payload['rows']);
        if (!collect($rows)->contains(fn ($row) => !empty($row['selected']))) {
            throw ValidationException::withMessages(['import_items' => 'Select at least one row to import.']);
        }
        $created = $updated = $failed = 0;
        $pending = [];
        foreach ($rows as $row) {
            if (empty($row['selected'])) {
                $pending[] = $row;
                continue;
            }
            try {
                // A savepoint prevents a failed row from partially changing stock or medicine types.
                $action = DB::transaction(fn () => $this->importPendingInventoryRow($row));
                $action === 'updated' ? $updated++ : $created++;
            } catch (ValidationException $exception) {
                $row['import_error'] = collect($exception->errors())->flatten()->first();
                if (isset($exception->errors()['match'])) {
                    $match = $this->findInventoryImportMatch($this->sanitizeInventoryImportRow($row, false));
                    $row['matched_item_id'] = $match?->id;
                    $row['matched_item_name'] = $match?->name;
                    $row['match_status'] = $match ? 'Existing item' : 'New item';
                }
                $pending[] = $row;
                $failed++;
            } catch (\Illuminate\Database\UniqueConstraintViolationException $exception) {
                $row['import_error'] = 'This stock number was assigned while importing. Review the row and try again.';
                $pending[] = $row;
                $failed++;
            }
        }
        if ($pending === []) {
            $draft->delete();
        } else {
            $payload['rows'] = array_values($pending);
            $draft->update(['payload' => $payload, 'version' => $draft->version + 1]);
        }
        ActivityLog::create([
            'user_id' => auth()->id(), 'user_name' => auth()->user()->name,
            'action' => 'Inventory Import Committed',
            'description' => "Imported inventory rows. Created: {$created}, Updated: {$updated}, Failed: {$failed}, Pending: ".count($pending).'.',
            'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(),
        ]);
        return compact('created', 'updated', 'failed') + ['pending' => count($pending)];
    }, 3);

    return redirect()->route('admin.inventory')->with($result['failed'] > 0 ? 'error' : 'success',
        "Inventory import complete. Created: {$result['created']}. Updated: {$result['updated']}. Failed: {$result['failed']}. Pending: {$result['pending']}."
    );
}

public function clearInventoryImportPreview(Request $request)
{
    DB::transaction(fn () => $this->lockedInventoryImportDraft($request)->delete());

    return redirect()->route('admin.inventory')
        ->with('success', 'Pending import discarded. Existing inventory records were not changed.');
}

public function savePendingInventoryImport(Request $request)
{
    DB::transaction(function () use ($request) {
        $draft = $this->lockedInventoryImportDraft($request);
        $payload = $draft->payload;
        $payload['rows'] = $this->inventoryImportDraftEdits($request, $payload['rows']);
        $draft->update(['payload' => $payload, 'version' => $draft->version + 1]);
    });
    return redirect()->route('admin.inventory')->with('success', 'Import saved as pending. No inventory stock was changed.');
}

private function lockedInventoryImportDraft(Request $request): \App\Models\InventoryImportDraft
{
    $request->validate(['draft_id' => ['required', 'uuid'], 'draft_version' => ['required', 'integer', 'min:1']]);
    $draft = \App\Models\InventoryImportDraft::query()->where('user_id', auth()->id())
        ->whereKey($request->input('draft_id'))->lockForUpdate()->firstOrFail();
    if ($draft->version !== (int) $request->input('draft_version')) {
        throw ValidationException::withMessages(['import_items' => 'This pending import changed in another tab. Reload and open Pending Imports before continuing.']);
    }
    return $draft;
}

private function inventoryImportDraftEdits(Request $request, array $savedRows): array
{
    $editable = ['name', 'category', 'stock_number', 'unit', 'consumed', 'quantity', 'minimum_stock', 'date_added', 'expiration_date', 'medicine_type'];
    $rules = ['import_items' => ['required', 'array'], 'import_items.*.row_id' => ['required', 'uuid', 'distinct'], 'import_items.*.selected' => ['nullable', 'boolean']];
    foreach ($editable as $field) {
        $rules['import_items.*.'.$field] = ['nullable', 'string', 'max:255'];
    }
    // HTTP form fields arrive as strings; numeric values from tests/API callers are accepted too.
    foreach (['consumed', 'quantity', 'minimum_stock'] as $field) {
        $rules['import_items.*.'.$field] = ['nullable', function ($attribute, $value, $fail) {
            if (!is_scalar($value) || strlen((string) $value) > 50) $fail('Invalid inventory quantity.');
        }];
    }
    $request->validate($rules);
    $posted = collect($request->input('import_items'))->keyBy('row_id');
    if ($posted->count() !== count($savedRows) || $posted->keys()->diff(collect($savedRows)->pluck('row_id'))->isNotEmpty()) {
        throw ValidationException::withMessages(['import_items' => 'The pending rows are incomplete or changed. Reload Pending Imports before continuing.']);
    }
    return array_map(function ($row) use ($posted, $editable) {
        $input = $posted->get($row['row_id']);
        $edited = false;
        foreach ($editable as $field) {
            $edited = $edited || (string) ($row[$field] ?? '') !== (string) ($input[$field] ?? '');
            $row[$field] = $input[$field] ?? '';
        }
        $row['selected'] = !empty($input['selected']);
        $row['ready_to_import'] = trim((string) $row['name']) !== '';
        if ($edited) {
            $row['issues'] = [];
            unset($row['import_error']);
        }
        return $row;
    }, $savedRows);
}

private function importPendingInventoryRow(array $row): string
{
    $normalizer = new InventoryDataNormalizer();
    if (($row['category'] ?? '') === 'Medicine') {
        \Illuminate\Support\Facades\Validator::make($row, [
            'medicine_type' => ['nullable', 'string', 'max:255', Rule::exists('medicine_types', 'name')],
        ], ['medicine_type.exists' => 'Choose an existing medicine type or leave it blank.'])->validate();
    }
    \Illuminate\Support\Facades\Validator::make($row, [
        'name' => ['required', 'string', 'max:255'],
        'category' => ['required', Rule::in(['Medicine', 'Supplies', 'Equipment'])],
        'stock_number' => ['nullable', 'string', 'max:50'], 'unit' => ['required', 'string', 'max:50'],
        'quantity' => ['required', 'numeric', 'min:0', 'max:99999999.999999'],
        'consumed' => ['required', 'numeric', 'min:0', 'max:99999999.999999'],
        'minimum_stock' => ['required', 'numeric', 'min:0', 'max:99999999.999999'],
        'date_added' => ['required', function ($attribute, $value, $fail) use ($normalizer) {
            if ($normalizer->normalizeDate((string) $value) === null) $fail('Enter a valid date added.');
        }],
        'expiration_date' => ['nullable', function ($attribute, $value, $fail) use ($normalizer) {
            if (filled($value) && $normalizer->normalizeExpirationDate((string) $value) === null) $fail('Enter a valid expiration date or leave it blank.');
        }],
    ])->validate();
    unset($row['starting_stock']);
    $data = $this->sanitizeInventoryImportRow($row);
    $expectedMatchId = (int) ($row['matched_item_id'] ?? 0);
    $currentMatch = $this->findInventoryImportMatch($data);
    if ($expectedMatchId !== (int) ($currentMatch?->id ?? 0)) {
        throw ValidationException::withMessages(['match' => 'The matching inventory record changed. Its match has been refreshed. Review the row before importing it again.']);
    }
    $existingItem = $expectedMatchId > 0 ? Item::query()->lockForUpdate()->find($expectedMatchId) : null;
    if ($expectedMatchId > 0 && !$existingItem) {
        throw ValidationException::withMessages(['match' => 'The matching inventory record changed. Its match has been refreshed. Review the row before importing it again.']);
    }
    if ($existingItem) {
        $oldQuantity = (float) $existingItem->quantity;
        $data = array_replace($data, (new \App\Services\InventoryExpirationInput())->resolve($data, $existingItem));
        $existingItem->update($data);
        $newQuantity = (float) $existingItem->quantity;
        $this->recordInventoryMovement($existingItem, abs($newQuantity - $oldQuantity) > 0.00001 ? 'adjusted' : 'edited',
            $newQuantity - $oldQuantity, $oldQuantity, $newQuantity, 'Updated from reviewed inventory import.', $data['date_added']);
        return 'updated';
    }
    $item = Item::create($data);
    $this->recordInventoryMovement($item, 'created', (float) $item->quantity, 0, (float) $item->quantity,
        'Created from reviewed inventory import.', $data['date_added']);
    return 'created';
}

private function buildInventoryImportPreview(array $analysis): array
{
    $rows = [];
    $normalizer = new InventoryDataNormalizer();

    foreach ((array) ($analysis['rows'] ?? []) as $index => $row) {
        if (!is_array($row)) {
            continue;
        }

        $data = $this->sanitizeInventoryImportRow($row, false);

        $match = $this->findInventoryImportMatch($data);
        $rowIssues = [];
        if ($data['name'] === '') {
            $rowIssues[] = 'Missing item name';
        }

        $dataIssues = $normalizer->getDataIssues($row);
        foreach ($dataIssues as $issueKey => $isPresent) {
            if (!$isPresent) {
                continue;
            }

            if ($issueKey === 'date_unparseable') {
                $rowIssues[] = 'Date format not recognized';
            } elseif ($issueKey === 'missing_stock_number') {
                $rowIssues[] = 'Stock number missing';
            } elseif ($issueKey === 'non_standard_unit') {
                $rowIssues[] = 'Non-standard unit (will be standardized)';
            }
        }

        $rows[] = array_merge($data, [
            'row_key' => $index,
            'row_id' => (string) Str::uuid(),
            'selected' => $data['name'] !== '',
            'matched_item_id' => $match ? $match->id : null,
            'matched_item_name' => $match ? $match->name : null,
            'match_status' => $data['name'] === '' ? 'Needs review' : ($match ? 'Existing item' : 'New item'),
            'ready_to_import' => $data['name'] !== '',
            'issues' => $rowIssues,
            'confidence' => (int) ($row['confidence'] ?? 100),
            'notes' => trim((string) ($row['notes'] ?? '')),
        ]);
    }

    return [
        'source_name' => (string) ($analysis['source_name'] ?? 'inventory upload'),
        'source_type' => (string) ($analysis['source_type'] ?? 'upload'),
        'quality' => (array) ($analysis['quality'] ?? []),
        'rows' => $rows,
    ];
}

private function sanitizeInventoryImportRow(array $row, bool $persistMedicineType = true): array
{
    $normalizer = new InventoryDataNormalizer();

    $text = static function ($value, int $maxLength): string {
        $value = trim((string) $value);

        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $maxLength);
        }

        return substr($value, 0, $maxLength);
    };

    $category = trim((string) ($row['category'] ?? 'Medicine'));
    if (!in_array($category, ['Medicine', 'Supplies', 'Equipment'], true)) {
        $category = 'Medicine';
    }

    $quantity = max(0, (float) ($row['quantity'] ?? 0));
    $consumed = max(0, (float) ($row['consumed'] ?? 0));
    $startingStock = max(0, (float) ($row['starting_stock'] ?? 0));
    if ($startingStock <= 0) {
        $startingStock = $quantity + $consumed;
    }

    $medicineTypeName = $text($row['medicine_type'] ?? '', 255);
    $medicineType = null;
    if ($persistMedicineType && $category === 'Medicine' && $medicineTypeName !== '') {
        $medicineType = MedicineType::where('name', $medicineTypeName)->first();
        if (!$medicineType) {
            throw ValidationException::withMessages(['medicine_type' => 'This medicine type is no longer available. Choose another type or leave it blank.']);
        }
    }

    $normalizedUnit = $normalizer->normalizeUnit($row['unit'] ?? 'pcs');
    $normalizedDate = $normalizer->normalizeDate($row['date_added'] ?? '');
    $normalizedExpiryDate = $normalizer->normalizeExpirationDate((string) ($row['expiration_date'] ?? ''));

    return [
        'name' => $text($row['name'] ?? '', 255),
        'category' => $category,
        'stock_number' => $normalizer->normalizeStockNumber($row['stock_number'] ?? '') ?: null,
        'medicine_type_id' => $category === 'Medicine' && $medicineType ? $medicineType->id : null,
        'medicine_type' => $category === 'Medicine' ? ($medicineType ? $medicineType->name : ($medicineTypeName ?: null)) : null,
        'quantity' => $quantity,
        'starting_stock' => $startingStock,
        'consumed' => $consumed,
        'minimum_stock' => max(0, (float) ($row['minimum_stock'] ?? 10)),
        'unit' => $text($normalizedUnit, 50),
        'dispensing_unit' => null,
        'units_per_stock_unit' => null,
        'date_added' => $normalizedDate ?: now()->toDateString(),
        'expiration_date' => in_array($category, ['Medicine', 'Supplies'], true) ? $normalizedExpiryDate : null,
        'description' => 'Imported from reviewed inventory upload.',
    ];
}

private function findInventoryImportMatch(array $row): ?Item
{
    $name = trim((string) ($row['name'] ?? ''));
    if ($name === '') {
        return null;
    }

    $query = Item::query()
        ->whereRaw('LOWER(name) = ?', [strtolower($name)])
        ->where('category', $row['category'] ?? 'Medicine');

    $stockNumber = trim((string) ($row['stock_number'] ?? ''));
    if ($stockNumber !== '') {
        $query->where('stock_number', $stockNumber);
    }

    return $query->first();
}

public function deleteItem($id)
{
    $item = Item::find($id);

    if ($item) {
        $itemName = $item->name; 
        $stockBefore = (float) $item->quantity;
        $this->recordInventoryMovement($item, 'deleted', 0, $stockBefore, 0, 'Item deleted from inventory.');

        $item->delete();

        // LOGS CODES
        \App\Models\ActivityLog::create([
            'user_id'     => auth()->id(),
            'user_name'   => auth()->user()->name,
            'action'      => 'Inventory Deleted',
            'description' => "Permanently removed item: $itemName (ID: #$id) from inventory.",
            'ip_address'  => request()->ip(),
            'user_agent'  => request()->userAgent(),
        ]);

        return redirect()->back()->with('success', 'Item removed.');
    }

    return redirect()->back()->with('error', 'Item not found.');
}
    // --- 3. SETTINGS & PROFILE ---
    public function updateSettings(Request $request)
    {
        $settingsPermission = ($request->boolean('preferences_form') || $request->boolean('admin_appointment_alert_only') || $request->boolean('student_health_request_settings_form'))
            ? 'settings.preferences'
            : 'settings.clinic';
        abort_unless(optional($request->user())->canAccessPermission($settingsPermission), 403);

        if ($request->boolean('student_health_request_settings_form')) {
            $data = $request->validate([
                'student_request_enabled' => ['required', 'boolean'],
                'student_request_purposes' => ['nullable', 'array'],
                'student_request_purposes.*' => ['integer', Rule::exists('health_form_categories', 'id')->where(fn ($query) => $query->where('is_active', true)->whereJsonContains('available_for', 'student'))],
                'student_request_years' => ['nullable', 'array'],
                'student_request_courses' => ['nullable', 'array'],
                'student_request_courses.*' => ['string', Rule::in(array_keys(\App\Services\StudentHealthFormRequestService::COURSES))],
                'student_request_years.*' => ['array'],
                'student_request_years.*.*' => ['integer', 'between:1,5'],
                'student_request_starts_on' => ['nullable', 'date_format:Y-m-d'],
                'student_request_ends_on' => array_filter(['nullable', 'date_format:Y-m-d', $request->filled('student_request_starts_on') ? 'after_or_equal:student_request_starts_on' : null]),
            ]);
            $years = $data['student_request_years'] ?? [];
            $courses = $request->has('student_request_course_selection')
                ? array_values(array_unique($data['student_request_courses'] ?? [])) : array_keys($years);
            $selectedCourseYears = array_intersect_key($years, array_flip($courses));
            foreach (array_keys($years) as $code) {
                if (!array_key_exists($code, \App\Services\StudentHealthFormRequestService::COURSES)) {
                    throw ValidationException::withMessages(['student_request_years' => 'Select a valid course.']);
                }
            }
            if ($request->boolean('student_request_enabled') && (empty($data['student_request_purposes']) || collect($selectedCourseYears)->flatten()->isEmpty())) {
                throw ValidationException::withMessages(['student_request_enabled' => 'Choose at least one purpose and one course/year combination before enabling requests.']);
            }
            $key = \App\Services\StudentHealthFormRequestService::SETTING_KEY;
            $before = SystemSetting::getValue($key);
            $saved = [
                'enabled' => $request->boolean('student_request_enabled'),
                'purpose_ids' => array_values(array_unique(array_map('intval', $data['student_request_purposes'] ?? []))),
                'eligible_courses' => $courses,
                'eligible_years' => collect($years)->map(fn ($values) => array_values(array_unique(array_map('intval', $values))))->all(),
                'starts_on' => $data['student_request_starts_on'] ?? null,
                'ends_on' => $data['student_request_ends_on'] ?? null,
            ];
            DB::transaction(function () use ($request, $key, $saved, $before) {
                SystemSetting::putValue($key, json_encode($saved));
                ActivityLog::create([
                    'user_id' => $request->user()->id, 'user_name' => $request->user()->name,
                    'user_role' => $request->user()->user_role, 'action' => 'Student Health Form Request Settings Updated',
                    'module' => 'Settings', 'description' => 'Updated student Health Form request eligibility and request period.',
                    'metadata' => ['before' => json_decode((string) $before, true), 'after' => $saved],
                    'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(),
                ]);
            });
            return back()->with('success', 'Student Health Form request settings saved.');
        }

        if ($request->boolean('admin_appointment_alert_only')) {
            $request->validate([
                'admin_appointment_email_alerts' => ['required', 'boolean'],
            ]);

            $admin = $request->user();
            $wasEnabled = (bool) $admin->admin_appointment_email_alerts;
            $isEnabled = $request->boolean('admin_appointment_email_alerts');
            $admin->admin_appointment_email_alerts = $isEnabled;
            $admin->save();

            \App\Models\ActivityLog::create([
                'user_id' => $admin->id,
                'user_name' => $admin->name,
                'user_role' => strtolower((string) $admin->user_role),
                'action' => 'Admin Appointment Email Alert Updated',
                'module' => 'Settings',
                'event_type' => 'update',
                'description' => $wasEnabled === $isEnabled
                    ? 'Saved admin appointment email alert preference.'
                    : ($isEnabled ? 'Enabled admin appointment email alerts.' : 'Disabled admin appointment email alerts.'),
                'route_name' => optional($request->route())->getName(),
                'http_method' => $request->method(),
                'request_path' => '/' . ltrim($request->path(), '/'),
                'status_code' => 200,
                'subject_type' => 'user',
                'subject_id' => (string) $admin->getKey(),
                'metadata' => ['from' => $wasEnabled, 'to' => $isEnabled],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return response()->json([
                'message' => 'Admin appointment email preference saved.',
                'enabled' => $isEnabled,
            ]);
        }

        if ($request->boolean('preferences_form')) {
            $closureRequired = Rule::requiredIf($request->boolean('clinic_closure_enabled'));
            $request->validate([
                'admin_appointment_email_alerts' => ['sometimes', 'boolean'],
                'appointment_reminder_hours' => ['required', 'integer', 'in:0,1,3,24,48'],
                'pending_compliance_reminder_days' => ['required', 'integer', 'in:0,1,3,7,14,30'],
                'pending_compliance_reminder_max_count' => ['required', 'integer', 'between:1,10'],
                'notification_quiet_hours_start' => ['required', 'date_format:H:i'],
                'notification_quiet_hours_end' => ['required', 'date_format:H:i'],
                'clinic_closure_starts_at' => [$closureRequired, 'nullable', 'date'],
                'clinic_closure_ends_at' => [$closureRequired, 'nullable', 'date', 'after:clinic_closure_starts_at'],
                'clinic_closure_reason' => ['nullable', 'string', 'max:100'],
                'clinic_closure_message' => ['nullable', 'string', 'max:500'],
            ]);
        }

        if ($request->boolean('school_year_settings_form')) {
            $academicYearData = $request->validate([
                'academic_year_from' => ['required', 'integer', 'digits:4', 'between:1950,2099'],
                'academic_year_to' => ['required', 'integer', 'digits:4', 'between:1951,2100'],
                'school_year_reminder_enabled' => ['required', 'boolean'],
                'school_year_reminder_date' => [
                    Rule::requiredIf($request->boolean('school_year_reminder_enabled')),
                    'nullable',
                    'date_format:Y-m-d',
                ],
            ]);
            if ((int) $academicYearData['academic_year_to'] !== (int) $academicYearData['academic_year_from'] + 1) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'academic_year_to' => 'The ending year must be one year after the starting year.',
                ]);
            }
        }

        if ($request->boolean('clinic_hours_form')) {
            $request->validate([
                'open_time' => ['required', 'date_format:H:i'],
                'close_time' => ['required', 'date_format:H:i'],
                'operating_days' => ['required', 'array', 'min:1'],
                'operating_days.*' => ['integer', 'between:1,7'],
            ]);
        }

        $settings = Setting::first();
        if(!$settings) { $settings = new Setting(); }
        $currentAdmin = $request->user();
        $adminAlertBefore = (bool) $currentAdmin->admin_appointment_email_alerts;
        $adminAlertAfter = $request->boolean('admin_appointment_email_alerts');

        $auditedPreferenceFields = [
            'appointment_reminder_hours',
            'pending_compliance_reminder_days', 'pending_compliance_reminder_max_count',
            'notification_quiet_hours_enabled', 'notification_quiet_hours_start',
            'notification_quiet_hours_end', 'clinic_closure_enabled',
            'clinic_closure_starts_at', 'clinic_closure_ends_at',
            'clinic_closure_reason', 'clinic_closure_message',
        ];
        $settingsBefore = $request->boolean('preferences_form')
            ? collect($auditedPreferenceFields)->mapWithKeys(fn ($field) => [$field => $settings->{$field}])->all()
            : [];
        $schoolYearBefore = $request->boolean('school_year_settings_form')
            ? app(\App\Services\AcademicYearService::class)->configuredRange()
            : null;
        $schoolYearReminderService = app(\App\Services\AcademicYearReminderService::class);
        $schoolYearReminderBefore = $request->boolean('school_year_settings_form')
            ? $schoolYearReminderService->configuration()
            : null;
        $schoolYearChanged = $schoolYearBefore !== null
            && ((string) $request->input('academic_year_from') !== $schoolYearBefore['from']
                || (string) $request->input('academic_year_to') !== $schoolYearBefore['to']);
        $schoolYearReminderEnabledAfter = $request->boolean('school_year_reminder_enabled');
        $schoolYearReminderDateAfter = trim((string) $request->input('school_year_reminder_date'));
        $schoolYearReminderChanged = $schoolYearReminderBefore !== null
            && ($schoolYearReminderEnabledAfter !== $schoolYearReminderBefore['enabled']
                || ($schoolYearReminderDateAfter !== ''
                    && $schoolYearReminderDateAfter !== $schoolYearReminderBefore['reminder_date']));
        if ($schoolYearReminderBefore !== null) {
            $settingsBefore['school_year_reminder_enabled'] = $schoolYearReminderBefore['enabled'];
            $settingsBefore['school_year_reminder_date'] = $schoolYearReminderBefore['reminder_date'];
        }

        $settings->clinic_name = $request->input('clinic_name', $settings->clinic_name ?: 'PUP Taguig Clinic');
        $settings->clinic_location = $request->input('clinic_location', $settings->clinic_location ?: 'Santos Ave, Lower Bicutan, Taguig');
        $settings->open_time = $request->input('open_time', $settings->open_time ?: '08:00');
        $settings->close_time = $request->input('close_time', $settings->close_time ?: '17:00');
        if ($request->has('operating_days')) {
            $settings->operating_days = collect($request->input('operating_days', []))
                ->map(fn ($day) => (int) $day)
                ->filter(fn ($day) => $day >= 1 && $day <= 7)
                ->unique()
                ->sort()
                ->values()
                ->all();
        }

        if ($request->boolean('preferences_form')) {
            $settings->appointment_reminder_hours = (int) $request->input('appointment_reminder_hours', 24);
            $settings->pending_compliance_reminder_days = (int) $request->input('pending_compliance_reminder_days', 7);
            $settings->pending_compliance_reminder_max_count = (int) $request->input('pending_compliance_reminder_max_count', 3);
            $settings->notification_quiet_hours_enabled = $request->boolean('notification_quiet_hours_enabled');
            $settings->notification_quiet_hours_start = $request->input('notification_quiet_hours_start', '20:00');
            $settings->notification_quiet_hours_end = $request->input('notification_quiet_hours_end', '07:00');
            $settings->workflow_preferences_saved_at = now();
            $settings->workflow_preferences_saved_by = auth()->user()->name ?? auth()->user()->email ?? 'Administrator';
            $settings->clinic_closure_enabled = $request->boolean('clinic_closure_enabled');
            $settings->clinic_closure_starts_at = $request->input('clinic_closure_starts_at') ?: null;
            $settings->clinic_closure_ends_at = $request->input('clinic_closure_ends_at') ?: null;
            $settings->clinic_closure_reason = $request->input('clinic_closure_reason') ?: null;
            $settings->clinic_closure_message = $request->input('clinic_closure_message') ?: null;
        }

        $cancelledAppointmentIds = DB::transaction(function () use (
            $settings,
            $request,
            $currentAdmin,
            $adminAlertAfter,
            $schoolYearReminderService,
            $schoolYearChanged,
            $schoolYearReminderBefore,
            $schoolYearReminderEnabledAfter,
            $schoolYearReminderDateAfter,
            $schoolYearReminderChanged
        ) {
            $settings->save();

            if ($request->boolean('school_year_settings_form')) {
                SystemSetting::putValue('academic_year_from', (string) $request->input('academic_year_from'));
                SystemSetting::putValue('academic_year_to', (string) $request->input('academic_year_to'));

                $reminderDate = $schoolYearReminderDateAfter !== '' ? $schoolYearReminderDateAfter : null;
                $shouldResetReminder = $schoolYearReminderEnabledAfter
                    && $schoolYearChanged
                    && $reminderDate === $schoolYearReminderBefore['reminder_date'];

                if ($schoolYearReminderChanged || $shouldResetReminder) {
                    $schoolYearReminderService->savePreferences(
                        $schoolYearReminderEnabledAfter,
                        $shouldResetReminder ? $schoolYearReminderService->nextReminderDate() : $reminderDate
                    );
                }
            }

            if (!$request->boolean('preferences_form')) {
                return [];
            }

            $currentAdmin->admin_appointment_email_alerts = $adminAlertAfter;
            $currentAdmin->save();

            if (!$settings->clinic_closure_enabled) {
                return [];
            }

            return $this->cancelAppointmentsDuringClinicClosure($settings);
        });
        $cancelledForClosure = count($cancelledAppointmentIds);
        if ($cancelledAppointmentIds !== []) {
            Appointment::query()
                ->with('user')
                ->whereIn('id', $cancelledAppointmentIds)
                ->get()
                ->each(function (Appointment $appointment): void {
                    if ($appointment->user) {
                        app(StudentNotificationMailer::class)->sendAppointmentNotice(
                            $appointment->user,
                            $appointment,
                            'clinic_closure'
                        );
                    }
                });
        }

        $logParts = [];
        if ($request->filled('clinic_name') || $request->filled('clinic_location') || $request->filled('open_time') || $request->filled('close_time')) {
            $logParts[] = "clinic configuration (Name: {$request->clinic_name}, Hours: {$request->open_time} - {$request->close_time})";
        }
        if ($request->boolean('preferences_form')) {
            $logParts[] = 'system preferences';
            if ($adminAlertBefore !== $adminAlertAfter) {
                $logParts[] = $adminAlertAfter
                    ? 'enabled new appointment email alerts for this admin account'
                    : 'disabled new appointment email alerts for this admin account';
            }
            if ($cancelledForClosure > 0) {
                $logParts[] = "cancelled {$cancelledForClosure} appointment(s) within the clinic closure window";
            }
        }
        $logDescription = $logParts !== []
            ? 'Modified ' . implode(', ', $logParts)
            : 'Updated system settings';

        $settingsAfter = $request->boolean('preferences_form')
            ? collect($auditedPreferenceFields)->mapWithKeys(fn ($field) => [$field => $settings->{$field}])->all()
            : [];
        if ($request->boolean('school_year_settings_form')) {
            $schoolYearAfter = app(\App\Services\AcademicYearService::class)->configuredRange();
            $schoolYearReminderAfter = $schoolYearReminderService->configuration();
            $settingsBefore['academic_year_from'] = $schoolYearBefore['from'];
            $settingsBefore['academic_year_to'] = $schoolYearBefore['to'];
            $settingsAfter['academic_year_from'] = $schoolYearAfter['from'];
            $settingsAfter['academic_year_to'] = $schoolYearAfter['to'];
            $settingsAfter['school_year_reminder_enabled'] = $schoolYearReminderAfter['enabled'];
            $settingsAfter['school_year_reminder_date'] = $schoolYearReminderAfter['reminder_date'];
        }
        $changedSettings = collect($settingsAfter)
            ->filter(fn ($value, $field) => (string) ($settingsBefore[$field] ?? '') !== (string) $value)
            ->mapWithKeys(fn ($value, $field) => [$field => [
                'from' => $settingsBefore[$field] ?? null,
                'to' => $value,
            ]])
            ->all();
        if ($changedSettings !== []) {
            $changedLabels = collect(array_keys($changedSettings))
                ->map(fn ($field) => ucwords(str_replace('_', ' ', $field)))
                ->implode(', ');
            $logDescription .= '. Changed: ' . $changedLabels;
        }

        // --- LOGS CODES ---
    \App\Models\ActivityLog::create([
        'user_id'     => auth()->id(),
        'user_name'   => auth()->user()->name,
        'user_role'   => strtolower((string) (auth()->user()->user_role ?? '')),
        'action'      => $request->boolean('closure_form') ? 'Clinic Closure Updated' : 'System Preferences Updated',
        'module'      => 'Settings',
        'event_type'  => 'update',
        'description' => $logDescription,
        'route_name'  => optional($request->route())->getName(),
        'http_method' => $request->method(),
        'request_path'=> '/' . ltrim($request->path(), '/'),
        'status_code' => 200,
        'subject_type'=> 'settings',
        'subject_id'  => (string) $settings->getKey(),
        'metadata'    => [
            'changed_settings' => $changedSettings,
            'admin_appointment_email_alerts' => $adminAlertBefore === $adminAlertAfter ? null : [
                'from' => $adminAlertBefore,
                'to' => $adminAlertAfter,
            ],
            'cancelled_appointments' => $cancelledForClosure,
            'save_mode' => $request->expectsJson() ? 'automatic' : 'manual',
        ],
        'ip_address'  => request()->ip(),
        'user_agent'  => request()->userAgent(),
    ]);

        $successMessage = 'System settings saved.';
        if ($cancelledForClosure > 0) {
            $successMessage .= " {$cancelledForClosure} affected appointment(s) were cancelled and students were asked to rebook.";
        }

        if ($request->expectsJson()) {
            $schoolYearReminderAfter = $request->boolean('school_year_settings_form')
                ? $schoolYearReminderService->configuration()
                : null;

            return response()->json([
                'message' => $successMessage,
                'saved_at' => optional($settings->workflow_preferences_saved_at)->toIso8601String(),
                'saved_at_label' => optional($settings->workflow_preferences_saved_at)->format('M d, Y g:i:s A'),
                'saved_by' => $settings->workflow_preferences_saved_by,
                'school_year_reminder_date' => $schoolYearReminderAfter['reminder_date'] ?? null,
            ]);
        }

        return redirect()->back()->with('success', $successMessage);
    }

    private function cancelAppointmentsDuringClinicClosure(Setting $settings): array
    {
        if (!$settings->clinic_closure_starts_at || !$settings->clinic_closure_ends_at) {
            return [];
        }

        $timezone = config('app.timezone');
        $startsAt = Carbon::parse($settings->clinic_closure_starts_at, $timezone);
        $endsAt = Carbon::parse($settings->clinic_closure_ends_at, $timezone);
        $reason = trim((string) ($settings->clinic_closure_reason ?: 'Temporary Clinic Closure'));
        $closureNote = sprintf(
            '[Clinic Closure] %s. Clinic unavailable from %s until %s. Please book a new appointment after reopening.',
            $reason,
            $startsAt->format('M d, Y g:i A'),
            $endsAt->format('M d, Y g:i A')
        );

        $appointments = Appointment::query()
            ->whereIn('status', ['Pending', 'Approved'])
            ->whereBetween('date', [$startsAt->toDateString(), $endsAt->toDateString()])
            ->lockForUpdate()
            ->get();

        $cancelled = [];
        foreach ($appointments as $appointment) {
            if (!$appointment->date || !$appointment->time) {
                continue;
            }

            $appointmentAt = Carbon::parse($appointment->date . ' ' . $appointment->time, $timezone);
            if (!$this->appointmentFallsWithinClinicClosure($appointmentAt, $startsAt, $endsAt)) {
                continue;
            }

            $existingRemarks = trim((string) $appointment->remarks);
            $appointment->status = 'Cancelled';
            $appointment->remarks = $existingRemarks === ''
                ? $closureNote
                : $existingRemarks . PHP_EOL . PHP_EOL . $closureNote;
            $appointment->save();
            $cancelled[] = $appointment->id;
        }

        return $cancelled;
    }

    private function appointmentFallsWithinClinicClosure(Carbon $appointmentAt, Carbon $startsAt, Carbon $endsAt): bool
    {
        return $appointmentAt->gte($startsAt) && $appointmentAt->lt($endsAt);
    }

    public function updateProfile(Request $request)
{
    $hasSplitAddress = $request->hasAny(['address_street', 'address_barangay', 'address_municipality', 'address_province']);
    if ($hasSplitAddress) {
        $address = collect(['address_street', 'address_barangay', 'address_municipality', 'address_province'])
            ->map(fn ($field) => trim((string) $request->input($field, '')))
            ->filter(fn ($part) => $part !== '')
            ->implode(', ');
        $request->merge(['address' => $address]);
    }
    $request->validate([
        'first_name' => 'required|string|max:255',
        'last_name' => 'required|string|max:255',
        'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore(Auth::id())],
        'middle_name' => 'nullable|string|max:255',
        'suffix_name' => 'nullable|string|max:50',
        'birthday' => 'nullable|date',
        'address' => 'nullable|string|max:255',
        'address_street' => 'nullable|string|max:255',
        'address_barangay' => 'nullable|string|max:255',
        'address_municipality' => 'nullable|string|max:255',
        'address_province' => 'nullable|string|max:255',
        'contact_number' => 'nullable|string|max:30',
        'gender' => 'nullable|string|max:255',
        'civil_status' => 'nullable|string|max:255',
        'emergency_contact_person' => 'nullable|string|max:255',
        'emergency_contact_no' => 'nullable|string|max:255',
        'office' => 'nullable|string|max:255',
        'clinic_position' => ['nullable', Rule::in(['Doctor', 'Nurse', 'Other'])],
        'clinic_position_other' => ['nullable', 'string', 'max:255', 'required_if:clinic_position,Other'],
        'report_credentials' => 'nullable|string|max:255',
        'role' => 'nullable|string|max:255',
        'status' => 'nullable|in:active,inactive',
        'password' => 'nullable|string|min:6|confirmed',
    ]);
    
    /** @var \App\Models\User $user */
    $user = Auth::user();
    $isStudentAssistant = $this->isStudentAssistantAccount($user);
    $originalEmail = (string) $user->email;
    

    $passwordChanged = $request->filled('password') ? ' (Password was also updated)' : '';
    $user->first_name = $request->first_name;
    if (Schema::hasColumn('users', 'middle_name')) {
        $user->middle_name = $request->middle_name;
    }
    $user->last_name = $request->last_name;
    $user->name = trim(implode(' ', array_filter([
        $request->first_name,
        $request->middle_name,
        $request->last_name,
        $request->suffix_name,
    ])));
    $user->email = $request->email;

    if (!$isStudentAssistant && $request->filled('role')) {
        $user->user_role = User::normalizeRole($request->role);
    }

    if (Schema::hasColumn('users', 'status') && $request->filled('status')) {
        $user->status = $request->status;
    }

    if ($request->filled('password')) {
        $user->password = bcrypt($request->password);
    }
    
    $user->save();

    $profileMessageSuffix = '';

    if ($this->isSuperadminAccount($user) && Schema::hasTable('admins')) {
        $linkedAdminProfile = $this->findLinkedAdminProfileByEmails([
            $originalEmail,
            $request->email,
        ]);

        if (!$linkedAdminProfile) {
            $linkedAdminProfile = new Admin();
        }

        if (Admin::hasColumn('first_name')) {
            $linkedAdminProfile->first_name = $request->first_name;
        }

        if (Admin::hasColumn('middle_name')) {
            $linkedAdminProfile->middle_name = $request->middle_name;
        }

        if (Admin::hasColumn('last_name')) {
            $linkedAdminProfile->last_name = $request->last_name;
        }

        if (Admin::hasColumn('suffix_name')) {
            $linkedAdminProfile->suffix_name = $request->suffix_name;
        }

        if (Admin::hasColumn('name')) {
            $linkedAdminProfile->name = $user->name;
        }

        if (Admin::hasColumn('email')) {
            $linkedAdminProfile->email = $request->email;
        }

        if (Admin::hasColumn('email_address')) {
            $linkedAdminProfile->email_address = $request->email;
        }

        if (Admin::hasColumn('birthday')) {
            $linkedAdminProfile->birthday = $request->birthday;
        }

        if (Admin::hasColumn('age')) {
            $linkedAdminProfile->age = $request->filled('birthday')
                ? Carbon::parse($request->birthday)->age
                : null;
        }

        if (Admin::hasColumn('address')) {
            $linkedAdminProfile->address = $request->address;
        }
        if ($hasSplitAddress || $request->exists('address')) {
            foreach (['street', 'barangay', 'municipality', 'province'] as $field) {
                if (Admin::hasColumn($field)) {
                    $linkedAdminProfile->{$field} = $hasSplitAddress ? $request->input('address_'.$field) : null;
                }
            }
        }

        if (Admin::hasColumn('gender')) {
            $linkedAdminProfile->gender = $request->gender;
        }

        if (Admin::hasColumn('civil_status')) {
            $linkedAdminProfile->civil_status = $request->civil_status;
        }

        if (Admin::hasColumn('emergency_contact_person')) {
            $linkedAdminProfile->emergency_contact_person = $request->emergency_contact_person;
        }

        if (Admin::hasColumn('emergency_contact_no')) {
            $linkedAdminProfile->emergency_contact_no = $request->emergency_contact_no ?: $request->contact_number;
        } elseif (Admin::hasColumn('contact_no')) {
            $linkedAdminProfile->contact_no = $request->contact_number;
        }

        if (Admin::hasColumn('office')) {
            $linkedAdminProfile->office = $request->office;
        }

        if (Admin::hasColumn('report_name')) {
            $linkedAdminProfile->report_name = trim((string) $user->name) ?: null;
        }
        if (Admin::hasColumn('report_position') && array_key_exists('clinic_position', $request->all())) {
            $positionChoice = trim((string) $request->input('clinic_position', ''));
            $position = $positionChoice === 'Other'
                ? trim((string) $request->input('clinic_position_other', ''))
                : (in_array($positionChoice, ['Doctor', 'Nurse'], true) ? $positionChoice : '');
            $linkedAdminProfile->report_position = $position !== '' ? $position : null;
        }
        if (Admin::hasColumn('report_credentials') && array_key_exists('report_credentials', $request->all())) {
            $linkedAdminProfile->report_credentials = trim((string) $request->input('report_credentials')) ?: null;
        }

        $normalizedRole = User::normalizeRole((string) ($user->user_role ?? ''));
        if (Admin::hasColumn('access_level')) {
            if ($request->filled('role')) {
                $requestRole = User::normalizeRole($request->role);
                $linkedAdminProfile->access_level = match ($requestRole) {
                    User::ROLE_SUPERADMIN => 'superadmin',
                    User::ROLE_ADMIN => in_array(strtolower((string) ($linkedAdminProfile->access_level ?? '')), ['clinic_staff', 'designee'], true)
                        ? strtolower((string) $linkedAdminProfile->access_level)
                        : 'clinic_staff',
                    default => null,
                };
            } else {
                $linkedAdminProfile->access_level = match ($normalizedRole) {
                    User::ROLE_SUPERADMIN => 'superadmin',
                    User::ROLE_ADMIN => in_array(strtolower((string) ($linkedAdminProfile->access_level ?? '')), ['clinic_staff', 'designee'], true)
                        ? strtolower((string) $linkedAdminProfile->access_level)
                        : 'clinic_staff',
                    default => null,
                };
            }
        } elseif (Admin::hasColumn('role')) {
            $linkedAdminProfile->role = $request->role ?: ($normalizedRole === User::ROLE_SUPERADMIN ? 'superadmin' : ($normalizedRole === User::ROLE_ADMIN ? 'clinic_staff' : null));
        }

        if (Admin::hasColumn('status')) {
            $linkedAdminProfile->status = $request->status;
        }

        $linkedAdminProfile->save();
        $profileMessageSuffix = ' CMS admin profile saved locally for the superadmin account.';
    } elseif ($isStudentAssistant) {
        $profileMessageSuffix = ' Student assistant profile sync is pending external API integration, so extra profile fields remain temporary.';
    } else {
        $profileMessageSuffix = ' Extra CMS profile fields are display-only for admin accounts right now and were not saved.';
    }

    if (!$this->isSuperadminAccount($user)
        && !$isStudentAssistant
        && User::normalizeRole((string) $user->user_role) === User::ROLE_ADMIN
        && Schema::hasTable('admins')) {
        $reportIdentityProfile = $this->findLinkedAdminProfileByEmails([
            $originalEmail,
            $request->email,
        ]);

        if (!$reportIdentityProfile) {
            $reportIdentityProfile = new Admin();
            if (Admin::hasColumn('user_id')) {
                $reportIdentityProfile->user_id = $user->id;
            }
            if (Admin::hasColumn('first_name')) {
                $reportIdentityProfile->first_name = $user->first_name;
            }
            if (Admin::hasColumn('last_name')) {
                $reportIdentityProfile->last_name = $user->last_name;
            }
            if (Admin::hasColumn('name')) {
                $reportIdentityProfile->name = $user->name;
            }
            if (Admin::hasColumn('email')) {
                $reportIdentityProfile->email = $user->email;
            }
            if (Admin::hasColumn('email_address')) {
                $reportIdentityProfile->email_address = $user->email;
            }
        }

        if (Admin::hasColumn('report_name')) {
            $reportIdentityProfile->report_name = trim((string) $user->name) ?: null;
        }
        if (Admin::hasColumn('report_credentials') && array_key_exists('report_credentials', $request->all())) {
            $reportIdentityProfile->report_credentials = trim((string) $request->input('report_credentials')) ?: null;
        }

        $reportIdentityProfile->save();
        $profileMessageSuffix = ' Report identity saved locally for this clinic staff account.';
    }

    // --- LOGS CODES ---
    \App\Models\ActivityLog::create([
        'user_id'     => $user->id,
        'user_name'   => $user->name,
        'action'      => 'Security Update', 
        'description' => "User updated admin profile info: Name/Email{$passwordChanged}. Source email before update: {$originalEmail}.",
        'ip_address'  => $request->ip(),
        'user_agent'  => $request->userAgent(),
    ]);

    return redirect()->back()->with('success', 'Profile updated successfully.' . $profileMessageSuffix);
}

    // --- 4. EXPORTS (CSV) ---
    public function exportReports()
{
    $appointments = Appointment::all();
    $filename = "appointments_" . date('Y-m-d_H-i-s') . ".csv";
    $headers = ["Content-Type" => "text/csv", "Content-Disposition" => "attachment; filename={$filename}"];
    $columns = ['ID','Name','Email','Student ID','Service','Date','Time','Status','Reason','Remarks'];

    // --- LOGS CODES ---
    \App\Models\ActivityLog::create([
        'user_id'     => auth()->id(),
        'user_name'   => auth()->user()->name,
        'action'      => 'Report Exported',
        'description' => "Downloaded appointment reports as CSV ($filename). Total records: " . $appointments->count(),
        'ip_address'  => request()->ip(),
        'user_agent'  => request()->userAgent(),
    ]);

    $callback = function() use ($appointments, $columns) {
        $file = fopen('php://output', 'w');
        fputcsv($file, $columns);
        foreach ($appointments as $appt) {
            fputcsv($file, [
                $appt->id,
                $appt->name,
                $appt->email,
                $appt->student_id,
                $appt->service,
                $appt->date,
                $appt->time,
                $appt->status,
                $appt->reason,
                $appt->remarks
            ]);
        }
        fclose($file);
    };

    return Response::stream($callback, 200, $headers);
}

public function exportInventory()
{
    $monthFilter = request()->query('month', now()->format('Y-m'));
    $monthStart = Carbon::parse($monthFilter . '-01')->startOfMonth();
    $monthEnd = (clone $monthStart)->endOfMonth();

    $consumedByItem = InventoryMovement::query()
        ->select('item_id', DB::raw('SUM(ABS(quantity)) as consumed_total'))
        ->where('type', 'consumed')
        ->whereBetween('created_at', [$monthStart, $monthEnd])
        ->groupBy('item_id')
        ->pluck('consumed_total', 'item_id');

      $items = Item::query()
          ->orderBy('name')
          ->get()
          ->map(function ($item) use ($consumedByItem) {
              $consumedInStockUnit = (float) ($consumedByItem[$item->id] ?? 0);
              $item->unit = $item->unit ?: 'pcs';
              $item->starting_stock = (float) $item->quantity + $consumedInStockUnit;
              $item->consumed = $consumedInStockUnit;
              $item->consumed_display = $item->hasDispensingConversion()
                  ? $consumedInStockUnit * $item->unitsPerStockUnit()
                  : $consumedInStockUnit;
              $item->current_balance = (float) $item->quantity;
              $item->report_category = $this->inventoryReportCategoryLabel($item);
              return $item;
          });

      $filename = "inventory_" . date('Y-m-d_H-i-s') . ".csv";
      $headers = ["Content-Type" => "text/csv", "Content-Disposition" => "attachment; filename={$filename}"];
      $columns = ['Medicine Name','Category','Unit','Starting Stock','Consumed','Current Balance'];

    // --- LOGS CODES ---
    \App\Models\ActivityLog::create([
        'user_id'     => auth()->id(),
        'user_name'   => auth()->user()->name,
        'action'      => 'Inventory Exported',
        'description' => "Exported full inventory list to CSV ($filename). Total items logged: " . $items->count(),
        'ip_address'  => request()->ip(),
        'user_agent'  => request()->userAgent(),
    ]);

    $callback = function() use ($items, $columns) {
        $file = fopen('php://output', 'w');
        fputcsv($file, $columns);
          foreach ($items as $item) {
              fputcsv($file, [
                  $item->name,
                  $item->report_category,
                  $item->unit,
                  $this->formatInventoryQuantity((float) $item->starting_stock),
                  $this->formatInventoryQuantity((float) $item->consumed),
                  $this->formatInventoryQuantity((float) $item->current_balance)
              ]);
          }
        fclose($file);
    };

    return Response::stream($callback, 200, $headers);
}

    // --- 5. COMPLETE APPOINTMENT & DEDUCT INVENTORY ---
    public function completeWithMedicine(Request $request, $id)
{
    $appointment = Appointment::find($id);
    if(!$appointment) return redirect()->back()->with('error', 'Appointment not found.');

    if ($appointment->status === 'Completed') {
        return redirect()->back()->with('success', 'Appointment was already completed.');
    }

    $appointment->status = 'Completed';
    $appointment->save();

    $logDescription = "Completed Appointment #$id for {$appointment->name}.";

      if ($request->filled('item_id')) {
        $item = Item::find($request->item_id);
        if ($item && (float) $item->quantity > 0) {
            $item->decrement('quantity', 1);
            $logDescription .= " Deducted 1 {$item->unit} of {$item->name} from inventory."; 
            
            $this->logActivity('Appointment & Inventory', $logDescription); 
            return redirect()->back()->with('success', "Appointment completed and 1 {$item->unit} of {$item->name} deducted.");
        } 
    }

    $this->logActivity('Appointment Completed', $logDescription);
    return redirect()->back()->with('success', 'Appointment completed (No medicine deducted).');
}

    // 6. FOR INVENTORY SUMMARY
public function inventorySummary()
{
    $fallbackMonth = request()->query('month', now()->format('Y-m'));
    $fallbackStart = Carbon::parse($fallbackMonth . '-01')->startOfMonth();
    $fallbackEnd = (clone $fallbackStart)->endOfMonth();

    try {
        $dateFrom = request()->filled('date_from')
            ? Carbon::parse(request()->query('date_from'))->startOfDay()
            : $fallbackStart;
    } catch (\Throwable $exception) {
        $dateFrom = $fallbackStart;
    }

    try {
        $dateTo = request()->filled('date_to')
            ? Carbon::parse(request()->query('date_to'))->endOfDay()
            : $fallbackEnd;
    } catch (\Throwable $exception) {
        $dateTo = $fallbackEnd;
    }

    if ($dateTo->lt($dateFrom)) {
        [$dateFrom, $dateTo] = [$dateTo->copy()->startOfDay(), $dateFrom->copy()->endOfDay()];
    }

    $consumedByItem = InventoryMovement::query()
        ->select('item_id', DB::raw('SUM(ABS(quantity)) as consumed_total'))
        ->where('type', 'consumed')
        ->whereBetween('created_at', [$dateFrom, $dateTo])
        ->groupBy('item_id')
        ->pluck('consumed_total', 'item_id');

    $itemPerformance = Item::query()
        ->orderBy('name')
        ->get()
        ->map(function ($item) use ($consumedByItem) {
            $consumedInStockUnit = (float) ($consumedByItem[$item->id] ?? 0);
            $item->unit = $item->unit ?: 'pcs';
            $item->consumed = $consumedInStockUnit;
            $item->consumed_display = $item->hasDispensingConversion()
                ? $consumedInStockUnit * $item->unitsPerStockUnit()
                : $consumedInStockUnit;
            $item->current_balance = (float) $item->quantity;
            $item->starting_stock = $item->current_balance + $consumedInStockUnit;
            $item->report_category = $this->inventoryReportCategoryLabel($item);
            return $item;
        });

    $totalItems = $itemPerformance->count();
    $totalStock = $itemPerformance->sum('current_balance');
    $totalConsumed = $itemPerformance->sum('consumed');
    $outOfStock = $itemPerformance->where('current_balance', 0)->count();
    $lowStockItems = $itemPerformance
        ->filter(fn($item) => $item->current_balance > 0 && $item->current_balance <= (float) ($item->minimum_stock ?: 10))
        ->values();
    $lowStockCount = $lowStockItems->count();

    $nearExpiryStart = Carbon::today();
    $nearExpiryEnd = $nearExpiryStart->copy()->addMonths(3)->endOfDay();
    $nearExpiryItems = $itemPerformance
        ->filter(function ($item) use ($nearExpiryStart, $nearExpiryEnd) {
            return (float) $item->current_balance > 0
                && $item->expiration_date
                && $item->expiration_date->greaterThanOrEqualTo($nearExpiryStart)
                && $item->expiration_date->lessThanOrEqualTo($nearExpiryEnd);
        })
        ->sortBy('expiration_date')
        ->values();

    $paginateInventoryCollection = static function ($items, string $pageName): LengthAwarePaginator {
        $perPage = 5;
        $page = max(1, (int) request()->query($pageName, 1));

        return new LengthAwarePaginator(
            $items->forPage($page, $perPage)->values(),
            $items->count(),
            $perPage,
            $page,
            [
                'path' => request()->url(),
                'pageName' => $pageName,
                'query' => request()->query(),
            ]
        );
    };

    $itemPerformancePage = $paginateInventoryCollection($itemPerformance, 'performance_page');
    $lowStockItemsPage = $paginateInventoryCollection($lowStockItems, 'low_stock_page');
    $nearExpiryItemsPage = $paginateInventoryCollection($nearExpiryItems, 'near_expiry_page');
    
    $categorySummary = $itemPerformance
        ->groupBy('report_category')
        ->map(function ($items, $category) {
            return (object) [
                'category' => $category,
                'count' => $items->count(),
                'starting_qty' => $items->sum('starting_stock'),
                'consumed_qty' => $items->sum('consumed'),
                'total_qty' => $items->sum('current_balance'),
            ];
        })
        ->values();

    // LOGS CODES
    \App\Models\ActivityLog::create([
        'user_id'     => auth()->id(),
        'user_name'   => auth()->user()->name,
        'action'      => 'Viewed Inventory Report',
        'description' => "Accessed Inventory Summary. System detected $outOfStock out-of-stock items.",
        'ip_address'  => request()->ip(),
        'user_agent'  => request()->userAgent(),
    ]);

    return view('admin.reports.inventory-summary', compact(
        'totalItems',
        'totalStock',
        'totalConsumed',
        'outOfStock',
        'lowStockItems',
        'lowStockCount',
        'nearExpiryItems',
        'itemPerformancePage',
        'lowStockItemsPage',
        'nearExpiryItemsPage',
        'categorySummary',
        'itemPerformance',
        'dateFrom',
        'dateTo'
    ));
}

// 7. AUDIT TRAIL CONTROLLER
    public function indexLogs(Request $request)
    {
        $currentRole = User::normalizeRole(optional(Auth::user())->user_role ?? '');
        if ($currentRole !== User::ROLE_SUPERADMIN) {
            abort(403, 'Unauthorized');
        }

        $query = ActivityLog::query();

        $search = trim((string) $request->input('q', ''));
        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('user_name', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('module', 'like', "%{$search}%")
                    ->orWhere('route_name', 'like', "%{$search}%")
                    ->orWhere('request_path', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%");
            });
        }

        $actorRole = trim((string) $request->input('actor_role', ''));
        if ($actorRole !== '') {
            $roleAliases = [
                'admin' => ['admin', 'student_assistant', 'studentassistant', 'assistant', 'nurse'],
                'superadmin' => ['superadmin', 'super_admin'],
                'student' => ['student'],
                'applicant' => ['applicant'],
                'faculty' => ['faculty'],
                'guest' => ['guest'],
            ];

            $normalizedActorRole = strtolower($actorRole);
            $query->whereIn('user_role', $roleAliases[$normalizedActorRole] ?? [$normalizedActorRole]);
        }

        $eventType = trim((string) $request->input('event_type', ''));
        if ($eventType !== '') {
            $query->where('event_type', strtolower($eventType));
        }

        $module = trim((string) $request->input('module', ''));
        if ($module !== '') {
            $query->where('module', $module);
        }

        $httpMethod = strtoupper(trim((string) $request->input('http_method', '')));
        if ($httpMethod !== '') {
            $query->where('http_method', $httpMethod);
        }

        $statusClass = trim((string) $request->input('status_class', ''));
        if ($statusClass === 'success') {
            $query->where(function ($builder) {
                $builder->whereNull('status_code')
                    ->orWhere('status_code', '<', 400);
            });
        } elseif ($statusClass === 'error') {
            $query->where('status_code', '>=', 400);
        }

        $dateFrom = trim((string) $request->input('date_from', ''));
        if ($dateFrom !== '') {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        $dateTo = trim((string) $request->input('date_to', ''));
        if ($dateTo !== '') {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        $perPageInput = (string) $request->input('per_page', '25');
        if (!in_array($perPageInput, ['25', '50', '100', 'all'], true)) {
            $perPageInput = '25';
        }
        $perPage = $perPageInput === 'all'
            ? max(1, (clone $query)->count())
            : (int) $perPageInput;

        $logs = (clone $query)
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();

        $totalEvents = (clone $query)->count();
        $todayEvents = (clone $query)->whereDate('created_at', Carbon::today())->count();
        $uniqueActors = (clone $query)
            ->whereNotNull('user_id')
            ->distinct('user_id')
            ->count('user_id');
        $failedEvents = (clone $query)->where('status_code', '>=', 400)->count();
        $emergencyEvents = (clone $query)
            ->where(function ($builder) {
                $builder->where('action', 'like', '%Emergency Login%')
                    ->orWhere('description', 'like', '%Emergency login%');
            })
            ->count();

        $roleBreakdown = (clone $query)
            ->selectRaw("COALESCE(NULLIF(user_role, ''), 'unknown') as role, COUNT(*) as total")
            ->groupBy('role')
            ->orderByDesc('total')
            ->get();

        $moduleBreakdown = (clone $query)
            ->selectRaw("COALESCE(NULLIF(module, ''), 'Uncategorized') as module_name, COUNT(*) as total")
            ->groupBy('module_name')
            ->orderByDesc('total')
            ->limit(6)
            ->get();

        $roleOptions = collect(['admin', 'superadmin', 'student', 'applicant', 'faculty', 'guest']);

        $eventTypeOptions = ActivityLog::query()
            ->whereNotNull('event_type')
            ->where('event_type', '!=', '')
            ->distinct()
            ->orderBy('event_type')
            ->pluck('event_type');

        $moduleOptions = ActivityLog::query()
            ->whereNotNull('module')
            ->where('module', '!=', '')
            ->distinct()
            ->orderBy('module')
            ->pluck('module');

        return view('admin.activity_logs', compact(
            'logs',
            'totalEvents',
            'todayEvents',
            'uniqueActors',
            'failedEvents',
            'emergencyEvents',
            'roleBreakdown',
            'moduleBreakdown',
            'roleOptions',
            'eventTypeOptions',
            'moduleOptions',
            'perPageInput'
        ));
    }

    public function apiHealthMonitor()
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user), 403);

        $healthStatus = \App\Services\ApiHealthMonitor::checkAllSystems();

        return response()->json($healthStatus);
    }

    public function apiErrorLogs(Request $request)
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user), 403);

        $hours = $request->query('hours', 24);
        $system = $request->query('system');
        $limit = $request->query('limit', 100);

        $query = \App\Models\ApiErrorLog::query()
            ->where('created_at', '>=', now()->subHours($hours))
            ->orderByDesc('created_at')
            ->limit($limit);

        if ($system) {
            $query->where('system_name', $system);
        }

        $errors = $query->get();
        $stats = \App\Models\ApiErrorLog::getErrorStats($hours);
        $affectedPuptasAccounts = $errors
            ->where('system_name', 'puptas')
            ->map(function ($error) {
                $payload = json_decode((string) $error->request_payload, true);

                return is_array($payload) ? ($payload['user_id'] ?? null) : null;
            })
            ->filter()
            ->unique()
            ->values();

        return response()->json([
            'errors' => $errors,
            'stats' => $stats,
            'puptas_summary' => [
                'failure_count' => $errors->where('system_name', 'puptas')->count(),
                'affected_account_count' => $affectedPuptasAccounts->count(),
                'affected_account_ids' => $affectedPuptasAccounts,
            ],
            'hours' => $hours,
            'system' => $system,
        ]);
    }

    public function apiSystemStatus(Request $request)
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user), 403);

        $externalAdminSystems = [];
        if (Schema::hasTable('integration_clients') && Schema::hasTable('personal_access_tokens')) {
            $externalAdminSystems = IntegrationClient::query()
                ->where('is_active', true)
                ->with('tokens')
                ->get()
                ->filter(fn ($client) => $client->tokens->contains(
                    fn ($token) => $token->can('external-admin:read') || $token->can('external-admin:update')
                ))
                ->pluck('system_key')
                ->values()
                ->all();
        }

        $systems = [
            'pupt' => [
                'name' => 'PUPT (Faculty)',
                'configured' => !!config('services.pupt_flss.faculty_profiles_url'),
                'endpoint' => config('services.pupt_flss.faculty_profiles_url'),
                'timeout' => config('services.pupt_flss.timeout'),
                'system_id' => config('services.pupt_flss.system_id'),
            ],
            'guisis' => [
                'name' => 'GuiSIS',
                'configured' => !!config('services.guisis.base_url'),
                'endpoint' => config('services.guisis.base_url'),
                'timeout' => config('services.guisis.timeout'),
                'client_id' => config('services.guisis.client_id'),
            ],
            'puptas' => [
                'name' => 'PUPTAS',
                'configured' => !!config('services.puptas.api_url'),
                'endpoint' => config('services.puptas.api_url'),
                'timeout' => config('services.puptas.timeout'),
                'client_id' => config('services.puptas.client_id'),
            ],
            'one_portal' => [
                'name' => 'One Portal (IdP)',
                'configured' => !!config('services.idp.url'),
                'endpoint' => config('services.idp.url'),
                'auth_method' => config('services.idp.token_auth_method'),
            ],
            'external_admin' => [
                'name' => 'External Admin APIs',
                'configured' => !empty($externalAdminSystems),
                'systems' => $externalAdminSystems,
                'header' => 'Authorization',
                'auth_mode' => 'sanctum-bearer-token',
                'system_header' => config('services.external_admin_profile.system_header'),
            ],
        ];

        return response()->json($systems);
    }

    public function integrationTokens()
    {
        $user = $this->currentAdminUser();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user), 403);
        $integrationClients = IntegrationClient::with('tokens')->get();
        $integrationRequestLogs = Schema::hasTable('integration_request_logs')
            ? DB::table('integration_request_logs')
                ->orderByDesc('created_at')
                ->limit(200)
                ->get()
            : collect();
        $apiErrorLogs = Schema::hasTable('api_error_logs')
            ? DB::table('api_error_logs')
                ->orderByDesc('created_at')
                ->limit(100)
                ->get()
            : collect();
        $recentActivity = $this->integrationActivityQuery()
            ->limit(8)
            ->get();

        return view('admin.integration-tokens', compact('integrationClients', 'integrationRequestLogs', 'apiErrorLogs', 'recentActivity'));
    }

    public function sendEmergencyPasswordResetOtp(Request $request, EmergencyTwoFactorService $twoFactor)
    {
        $user = $this->currentAdminUser();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user) && $this->isSuperadminAccount($user), 403);

        $email = strtolower(trim((string) config('services.emergency.email', '')));
        $lockedUntil = $twoFactor->emergencyPasswordResetLockedUntil($email);
        if ($lockedUntil !== null) {
            $message = 'You can request another verification code after the current OTP expires.';
            $this->logDeveloperSecurityAction($user, 'Emergency Password Reset OTP Blocked', $message, 429);

            return response()->json([
                'success' => false,
                'message' => $message,
                'retry_after' => $lockedUntil - now()->timestamp,
            ], 429);
        }

        $request->session()->forget('emergency_password_reset_otp_verified');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['success' => false, 'message' => 'The emergency recovery email is not configured.'], 422);
        }

        $result = $twoFactor->sendEmergencyPasswordResetOtp($email);
        if (!($result['sent'] ?? false)) {
            $status = ($result['reason'] ?? '') === 'cooldown' ? 429 : 503;
            $message = $status === 429
                ? 'Please wait before requesting another verification code.'
                : 'The verification code could not be sent. Check the mail service and try again.';
            $this->logDeveloperSecurityAction($user, 'Emergency Password Reset OTP Failed', 'Emergency password reset code delivery failed.', $status);

            return response()->json(['success' => false, 'message' => $message,
                'retry_after' => $status === 429 ? $twoFactor->emergencyPasswordResetResendRemaining($email) : 0], $status);
        }

        $this->logDeveloperSecurityAction($user, 'Emergency Password Reset OTP Sent', 'A one-time code was sent to the configured emergency recovery email.');

        return response()->json([
            'success' => true,
            'message' => 'Verification code sent. It expires in 5 minutes.',
            'recipient' => $result['recipient'],
            'retry_after' => $twoFactor->emergencyPasswordResetResendRemaining($email),
        ]);
    }

    public function cancelPrimaryEmergencyPasswordReset(Request $request, EmergencyTwoFactorService $twoFactor)
    {
        $user = $this->currentAdminUser();
        $email = strtolower(trim((string) config('services.emergency.email', '')));
        abort_unless($user instanceof User && $this->canAccessApiTesting($user) && $this->isSuperadminAccount($user)
            && $email !== '' && hash_equals($email, strtolower(trim((string) $user->email))), 403);

        $request->session()->forget('emergency_password_reset_otp_verified');
        $twoFactor->cancelEmergencyPasswordResetOtp($email);

        return response()->json(['success' => true]);
    }

    public function verifyEmergencyPasswordResetOtp(Request $request, EmergencyTwoFactorService $twoFactor)
    {
        $user = $this->currentAdminUser();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user) && $this->isSuperadminAccount($user), 403);

        $email = strtolower(trim((string) config('services.emergency.email', '')));
        $lockedUntil = $twoFactor->emergencyPasswordResetLockedUntil($email);
        if ($lockedUntil !== null) {
            return response()->json([
                'success' => false,
                'message' => 'The emergency password was recently reset. Wait until the current OTP expires before starting another reset.',
                'retry_after' => $lockedUntil - now()->timestamp,
            ], 429);
        }

        $validated = $request->validate([
            'code' => ['required', 'digits:6'],
            'method' => ['required', Rule::in(['email', 'totp'])],
        ]);
        $method = (string) $validated['method'];
        $otpExpiresAt = null;
        $valid = false;
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            if ($method === 'email') {
                $otpExpiresAt = $twoFactor->emergencyPasswordResetOtpExpiresAt($email);
                $valid = $otpExpiresAt !== null
                    && $twoFactor->verifyEmergencyPasswordResetOtp($email, (string) $validated['code']);
            } else {
                $otpExpiresAt = $twoFactor->verifyAuthenticatorForPasswordReset($email, (string) $validated['code']);
                $valid = $otpExpiresAt !== null;
            }
        }

        if (!$valid) {
            $this->logDeveloperSecurityAction($user, 'Emergency Password Reset OTP Rejected', 'An invalid or expired emergency password reset code was submitted.', 422);

            return response()->json([
                'success' => false,
                'message' => 'The verification code is invalid, expired, or already used.',
            ], 422);
        }

        $request->session()->put('emergency_password_reset_otp_verified', [
            'user_id' => $user->getKey(),
            'email' => $email,
            'method' => $method,
            'otp_expires_at' => $otpExpiresAt,
            'expires_at' => $method === 'email' ? $otpExpiresAt : now()->addMinutes(5)->timestamp,
        ]);
        $this->logDeveloperSecurityAction($user, 'Emergency Password Reset OTP Verified', $method === 'totp'
            ? 'Emergency authenticator verification succeeded.'
            : 'Emergency recovery email verification succeeded.');

        return response()->json(['success' => true, 'method' => $method, 'message' => 'Verification complete.']);
    }

    public function updateEmergencyCredentials(Request $request, EmergencyTwoFactorService $twoFactor)
    {
        $user = $this->currentAdminUser();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user) && $this->isSuperadminAccount($user), 403);

        $settings = $this->emergencyAccessSettings();
        $isConfigured = (bool) ($settings['configured'] ?? false);
        $action = (string) $request->input('emergency_action', 'reset');

        $rules = [
            'emergency_action' => ['nullable', Rule::in(['reset'])],
            'emergency_role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_SUPERADMIN, 'super_admin'])],
            'emergency_email' => ['required', 'email', 'max:255'],
            'new_emergency_password' => [$action === 'reset' || ! $isConfigured ? 'required' : 'nullable', 'confirmed', 'min:8', 'max:255', 'regex:/^(?=.*[A-Za-z])(?=.*\d)(?=.*[^A-Za-z0-9\s]).+$/'],
        ];

        $validated = $request->validate($rules, [
            'new_emergency_password.regex' => 'Emergency password must contain at least one letter, one number, and one symbol.',
        ]);

        $role = User::normalizeRole((string) $validated['emergency_role']);
        if (!in_array($role, [User::ROLE_ADMIN, User::ROLE_SUPERADMIN], true)) {
            $role = User::ROLE_ADMIN;
        }

        $newPassword = (string) ($validated['new_emergency_password'] ?? '');
        $otpVerification = $request->session()->get('emergency_password_reset_otp_verified', []);
        $configuredEmail = strtolower(trim((string) config('services.emergency.email', '')));
        $lockedUntil = $twoFactor->emergencyPasswordResetLockedUntil($configuredEmail);
        if ($action === 'reset' && $lockedUntil !== null) {
            return back()->withErrors([
                'new_emergency_password' => 'The emergency password was recently reset. Wait until the current OTP expires before starting another reset.',
            ]);
        }
        $otpVerified = is_array($otpVerification)
            && (int) ($otpVerification['user_id'] ?? 0) === (int) $user->getKey()
            && hash_equals($configuredEmail, (string) ($otpVerification['email'] ?? ''))
            && hash_equals($configuredEmail, strtolower(trim((string) $validated['emergency_email'])))
            && in_array(($otpVerification['method'] ?? ''), ['email', 'totp'], true)
            && (int) ($otpVerification['expires_at'] ?? 0) >= now()->timestamp;

        if ($action === 'reset' && !$otpVerified) {
            $this->logDeveloperSecurityAction($user, 'Emergency Credentials Update Failed', 'Emergency password reset was attempted without a valid OTP verification.', 422);

            return back()->withErrors([
                'new_emergency_password' => 'Verify the emergency recovery email with a one-time code before saving a new password.',
            ])->withInput();
        }

        if ($newPassword !== '' && $isConfigured && $this->emergencyPasswordMatches($newPassword)) {
            return back()->withErrors([
                'new_emergency_password' => 'New emergency password cannot match the current emergency password.',
            ])->withInput();
        }

        $environmentValues = [
            'EMERGENCY_ACCESS_ENABLED' => ($settings['enabled'] ?? false) ? 'true' : 'false',
            'EMERGENCY_ADMIN_EMAIL' => strtolower(trim((string) $validated['emergency_email'])),
            'EMERGENCY_ADMIN_ROLE' => $role,
            'EMERGENCY_ADMIN_ADDITIONAL_ACCOUNTS' => '',
        ];

        if ($newPassword !== '') {
            $environmentValues['EMERGENCY_ADMIN_PASSWORD'] = '';
            $environmentValues['EMERGENCY_ADMIN_PASSWORD_HASH'] = Hash::make($newPassword);
        }

        $this->writeEnvironmentValues($environmentValues);
        $this->clearConfigurationCacheAfterEnvironmentWrite();
        if ($action === 'reset') {
            $lockedUntil = (int) ($otpVerification['otp_expires_at'] ?? 0);
            $twoFactor->lockEmergencyPasswordResetUntil($configuredEmail, $lockedUntil);
            $request->session()->forget('emergency_password_reset_otp_verified');
        }

        $this->logDeveloperSecurityAction(
            $user,
            'Emergency Credentials Updated',
            sprintf('Emergency login credentials were updated. Access is enabled and role is %s.', $role),
            200
        );

        return back()->with('success', 'Emergency access credentials updated.');
    }

    public function resetPrimaryEmergencyPassword(Request $request)
    {
        $user = $this->currentAdminUser();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user) && $this->isSuperadminAccount($user), 403);
        $email = strtolower(trim((string) config('services.emergency.email', '')));
        abort_unless($email !== '' && hash_equals($email, strtolower(trim((string) $user->email))), 403);
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', 'max:255', \Illuminate\Validation\Rules\Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        if (!$this->emergencyPasswordMatches($validated['current_password'])) {
            return back()->withErrors(['current_password' => 'Current emergency password is incorrect.'])->with('primary_password_modal', true);
        }
        $verification = $request->session()->get('emergency_password_reset_otp_verified', []);
        if (!is_array($verification)
            || (int) ($verification['user_id'] ?? 0) !== (int) $user->getKey()
            || !hash_equals($email, (string) ($verification['email'] ?? ''))
            || !in_array(($verification['method'] ?? ''), ['email', 'totp'], true)
            || (int) ($verification['expires_at'] ?? 0) < now()->timestamp) {
            return back()->withErrors(['verification' => 'Verify your email or authenticator again before resetting the password.'])->with('primary_password_modal', true);
        }
        if ($this->emergencyPasswordMatches($validated['password'])) {
            return back()->withErrors(['password' => 'New password must differ from the current emergency password.'])->with('primary_password_modal', true);
        }

        $passwordHash = Hash::make($validated['password']);
        DB::transaction(function () use ($email, $passwordHash): void {
            User::query()->where('email', $email)->update(['password' => $passwordHash]);
            if (Schema::hasTable('emergency_accounts')) {
                EmergencyAccount::query()->where('email', $email)->update(['password_hash' => $passwordHash]);
            }
            $this->writeEnvironmentValues([
                'EMERGENCY_ADMIN_PASSWORD' => '',
                'EMERGENCY_ADMIN_PASSWORD_HASH' => $passwordHash,
            ]);
        });
        config(['services.emergency.password' => '', 'services.emergency.password_hash' => $passwordHash]);
        $this->clearConfigurationCacheAfterEnvironmentWrite();
        $request->session()->forget('emergency_password_reset_otp_verified');
        if ($request->hasSession() && $request->session()->get('emergency_login_source') === 'environment') {
            $request->session()->put('emergency_login_credential_fingerprint', hash('sha256', $passwordHash));
        }
        $this->logDeveloperSecurityAction($user, 'Emergency Primary Password Reset', 'The primary emergency account password was changed.', 200);

        return back()->with('success', 'Primary emergency password updated.');
    }

    public function updateMaintenancePolicy(Request $request)
    {
        $user = $this->currentAdminUser();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user) && $this->isSuperadminAccount($user), 403);
        abort_unless(Schema::hasTable('system_settings'), 503, 'System settings table is not available. Run migrations first.');

        $validated = $request->validate([
            'maintenance_mode_enabled' => ['nullable', 'boolean'],
            'maintenance_estimated_date' => ['nullable', 'date'],
            'maintenance_estimated_time' => ['nullable', 'date_format:H:i'],
        ]);

        $enabled = (bool) ($validated['maintenance_mode_enabled'] ?? false);
        $estimatedCompletion = null;
        if (! empty($validated['maintenance_estimated_date'])) {
            $estimatedCompletion = trim((string) $validated['maintenance_estimated_date'])
                . ' '
                . trim((string) ($validated['maintenance_estimated_time'] ?? '00:00'));
        }

        SystemSetting::putValue('maintenance_mode_enabled', $enabled ? '1' : '0');
        SystemSetting::putValue('maintenance_estimated_completion', $estimatedCompletion);
        SystemSetting::putValue('maintenance_last_updated', now()->toIso8601String());

        $this->logDeveloperSecurityAction(
            $user,
            'Maintenance Policy Updated',
            sprintf('Student maintenance mode was %s.', $enabled ? 'enabled' : 'disabled'),
            200
        );

        return back()->with('success', 'Student maintenance policy updated.');
    }

    public function generateIntegrationToken(Request $request)
    {
        $user = $this->currentAdminUser();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user), 403);
        $allowedAbilities = [
            'external-admin:read',
            'external-admin:update',
            'medical-status:read',
        ];

        $validated = $request->validate([
            'client_id' => 'required|exists:integration_clients,id',
            'token_name' => 'nullable|string|max:100',
            'rotate' => 'sometimes|boolean',
            'abilities' => 'nullable|array',
            'abilities.*' => 'string|in:' . implode(',', $allowedAbilities),
        ]);

        try {
            $rotate = (bool) ($validated['rotate'] ?? false);
            $tokenName = trim((string) ($validated['token_name'] ?? ''));
            if ($tokenName === '') {
                $tokenName = 'web-rotation-' . now()->format('Ymd-His');
            }

            $result = DB::transaction(function () use ($validated, $allowedAbilities, $rotate, $tokenName): array {
                $client = IntegrationClient::query()
                    ->whereKey($validated['client_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if (!$client->is_active) {
                    return ['error' => 'inactive'];
                }

                $previousToken = $rotate
                    ? $client->tokens()->orderByDesc('created_at')->first()
                    : null;

                if (!$rotate && $client->tokens()->exists()) {
                    return ['error' => 'already_exists'];
                }

                $abilities = $validated['abilities'] ?? ($previousToken?->abilities ?? $allowedAbilities);
                $newToken = $client->createToken($tokenName, $abilities);

                if ($rotate) {
                    $client->tokens()->where('id', '!=', $newToken->accessToken->getKey())->delete();
                }

                return [
                    'token' => $newToken,
                    'abilities' => $abilities,
                ];
            });

            if (($result['error'] ?? null) === 'inactive') {
                return response()->json([
                    'success' => false,
                    'message' => 'This integration client is inactive.',
                ], 422);
            }

            if (($result['error'] ?? null) === 'already_exists') {
                return response()->json([
                    'success' => false,
                    'message' => 'A token already exists. Use Rotate Token to replace it.',
                ], 409);
            }

            $newToken = $result['token'];
            $abilities = $result['abilities'];

            return response()->json([
                'success' => true,
                'message' => $rotate ? 'Token rotated successfully' : 'Token generated successfully',
                'token' => $newToken->plainTextToken,
                'token_id' => $newToken->accessToken->id,
                'abilities' => $abilities,
                'created_date' => optional($newToken->accessToken->created_at)->format('M d, Y'),
                'created_time' => optional($newToken->accessToken->created_at)->format('h:i A'),
            ])->header('Cache-Control', 'no-store, private')
                ->header('Pragma', 'no-cache');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to generate integration token.', [
                'client_id' => $validated['client_id'] ?? null,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to generate token. Please try again or contact the system administrator.',
            ], 500);
        }
    }

    public function revokeIntegrationToken(Request $request)
    {
        $user = $this->currentAdminUser();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user), 403);
        $validated = $request->validate([
            'client_id' => 'required|exists:integration_clients,id',
            'token_id' => 'nullable|integer',
        ]);

        try {
            $client = IntegrationClient::findOrFail($validated['client_id']);

            if (!empty($validated['token_id'])) {
                $deleted = $client->tokens()
                    ->whereKey((int) $validated['token_id'])
                    ->delete();

                if ($deleted === 0) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Token not found for this integration client.',
                    ], 404);
                }
            } else {
                $client->tokens()->delete();
            }

            return response()->json([
                'success' => true,
                'message' => 'Token revoked successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to revoke tokens: ' . $e->getMessage()
            ], 500);
        }
    }

    public function deleteIntegrationClient(Request $request, int $clientId)
    {
        $user = $this->currentAdminUser();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user), 403);
        $validated = $request->validate(['system_key' => 'required|string|max:255']);

        try {
            $result = DB::transaction(function () use ($clientId, $validated): string {
                // Match token generation's client lock so deletion cannot leave newly issued tokens behind.
                $client = IntegrationClient::query()->lockForUpdate()->find($clientId);
                if (!$client) {
                    return 'not_found';
                }
                if (!hash_equals((string) $client->system_key, $validated['system_key'])) {
                    return 'mismatch';
                }

                $client->tokens()->delete();
                if (Schema::hasTable('integration_request_logs')) {
                    // Keep historical system names, keys, and request results after removing the client.
                    DB::table('integration_request_logs')->where('integration_client_id', $client->id)
                        ->update(['integration_client_id' => null]);
                }
                $client->delete();

                return 'deleted';
            });

            if ($result === 'not_found') {
                return response()->json(['success' => false, 'message' => 'Integration client not found.'], 404);
            }
            if ($result === 'mismatch') {
                return response()->json(['success' => false, 'message' => 'The selected client does not match. Refresh the page and try again.'], 422);
            }

            \Illuminate\Support\Facades\Log::notice('Integration client deleted.', [
                'client_id' => $clientId, 'system_key' => $validated['system_key'], 'deleted_by_user_id' => $user->id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Integration client deleted and all of its generated tokens revoked.',
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json(['success' => false, 'message' => 'Unable to delete the integration client. Please try again.'], 500);
        }
    }

    public function createIntegrationClient(Request $request)
    {
        $user = $this->currentAdminUser();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user), 403);
        $validated = $request->validate([
            'system_key' => 'required|string|unique:integration_clients,system_key|regex:/^[a-z0-9_]+$/',
            'system_name' => 'required|string|max:255'
        ]);

        try {
            $client = IntegrationClient::create([
                'system_key' => strtolower($validated['system_key']),
                'system_name' => $validated['system_name'],
                'is_active' => true
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Integration client created successfully',
                'client' => [
                    'id' => $client->id,
                    'system_key' => $client->system_key,
                    'system_name' => $client->system_name,
                    'is_active' => (bool) $client->is_active,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create client: ' . $e->getMessage()
            ], 500);
        }
    }

    public function integrationTokensDocs()
    {
        $user = $this->currentAdminUser();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user), 403);

        return view('admin.integration-tokens-docs');
    }

    public function integrationTokensActivity()
    {
        $user = $this->currentAdminUser();
        abort_unless($user instanceof User && $this->canAccessApiTesting($user), 403);
        $activities = $this->integrationActivityQuery()
            ->paginate(50)
            ->withQueryString();

        return view('admin.integration-tokens-activity', compact('activities'));
    }

    private function integrationActivityQuery()
    {
        $sources = [];

        if (Schema::hasTable('personal_access_tokens') && Schema::hasTable('integration_clients')) {
            $sources[] = DB::table('personal_access_tokens as pat')
                ->join('integration_clients as ic', 'pat.tokenable_id', '=', 'ic.id')
                ->where('pat.tokenable_type', IntegrationClient::class)
                ->selectRaw("'token' as event_type")
                ->addSelect('pat.id as event_id', 'ic.system_key', 'ic.system_name')
                ->selectRaw("'Token generated' as title")
                ->addSelect('pat.name as details')
                ->selectRaw('NULL as http_method, NULL as endpoint, NULL as status_code, NULL as response_time_ms, NULL as ip_address, NULL as auth_method')
                ->addSelect('pat.created_at');
        }

        if (Schema::hasTable('integration_request_logs')) {
            $sources[] = DB::table('integration_request_logs as irl')
                ->selectRaw("CASE WHEN COALESCE(irl.status_code, 0) >= 400 THEN 'error' ELSE 'request' END as event_type")
                ->addSelect('irl.id as event_id', 'irl.system_key', 'irl.system_name')
                ->selectRaw("CASE WHEN irl.status_code IN (401, 403) THEN 'API access denied' WHEN COALESCE(irl.status_code, 0) >= 400 THEN 'API request failed' ELSE 'API request' END as title")
                ->addSelect('irl.error_message as details', 'irl.http_method', 'irl.endpoint', 'irl.status_code', 'irl.response_time_ms', 'irl.ip_address', 'irl.auth_method', 'irl.created_at');
        }

        if (Schema::hasTable('api_error_logs')) {
            $sources[] = DB::table('api_error_logs as ael')
                ->selectRaw("'error' as event_type")
                ->addSelect('ael.id as event_id')
                ->selectRaw('ael.system_name as system_key, ael.system_name')
                ->selectRaw("'External API error' as title")
                ->addSelect('ael.error_message as details')
                ->selectRaw('NULL as http_method')
                ->addSelect('ael.endpoint')
                ->selectRaw('ael.http_status as status_code')
                ->addSelect('ael.response_time_ms', 'ael.ip_address')
                ->selectRaw('ael.error_type as auth_method')
                ->addSelect('ael.created_at');
        }

        if (!$sources) {
            $sources[] = DB::table('integration_clients as ic')
                ->selectRaw("'token' as event_type, 0 as event_id, ic.system_key, ic.system_name, '' as title, '' as details, NULL as http_method, NULL as endpoint, NULL as status_code, NULL as response_time_ms, NULL as ip_address, NULL as auth_method, NULL as created_at")
                ->whereRaw('1 = 0');
        }

        $union = array_shift($sources);
        foreach ($sources as $source) {
            $union->unionAll($source);
        }

        return DB::query()
            ->fromSub($union, 'integration_activity')
            ->select('*')
            ->where('created_at', '>=', now()->subDays(8))
            ->orderByDesc('created_at')
            ->orderByDesc('event_id');
    }

}
