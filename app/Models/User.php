<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public function marClearanceIssuances(): HasMany
    {
        return $this->hasMany(MarClearanceIssuance::class);
    }

    public const ROLE_STUDENT = 'student';
    public const ROLE_ADMIN = 'admin';
    public const ROLE_SUPERADMIN = 'superadmin';
    public const ROLE_SUPER_ADMIN = self::ROLE_SUPERADMIN; // Backward-compatible alias.
    public const ROLE_STUDENT_ASSISTANT = self::ROLE_ADMIN; // Backward-compatible alias.

    public static function normalizeRole(?string $role): string
    {
        $normalizedRole = strtolower(trim((string) $role));

        return match ($normalizedRole) {
            'superadmin', 'super_admin' => self::ROLE_SUPERADMIN,
            'admin', 'student_assistant', 'studentassistant', 'assistant', 'nurse' => self::ROLE_ADMIN,
            default => $normalizedRole,
        };
    }

    public static function userTypeForIdpRole(?string $role): string
    {
        $role = str_replace(['-', ' '], '_', strtolower(trim((string) $role)));

        return match ($role) {
            'student', 'ojt', 'student_ojt' => 'Student',
            'applicant' => 'Applicant',
            'faculty' => 'Faculty',
            'admin', 'staff', 'employee', 'designee', 'admin_designee',
            'non_teaching', 'non_teaching_staff' => 'Admin',
            'guest' => 'Guest',
            'dependent', 'dependents' => 'Regular',
            default => 'Regular',
        };
    }

    public const CLINIC_ACCOUNT_TYPES = [
        'applicant' => 'Applicant',
        'student' => 'Student',
        'faculty' => 'Faculty',
        'non_teaching_staff' => 'Non-teaching Staff / Admins',
        'dependent' => 'Dependent',
        'guest' => 'Guest',
    ];

    public const STUDENT_TYPES = [
        'regular',
        'ladderized',
        'transferee',
        'returnee',
        'shiftee',
        'ojt',
    ];

    public const APPLICANT_TYPES = [
        'new',
        'transferee',
    ];

    public function hasExistingClinicHealthRecord(): bool
    {
        if ((bool) ($this->is_health_profile_completed ?? false)) {
            return true;
        }

        $hasStudentProfile = Schema::hasTable('health_profiles')
            && ($this->relationLoaded('healthProfile')
                ? $this->healthProfile !== null
                : $this->healthProfile()->exists());
        $hasEmployeeProfile = Schema::hasTable('health_profile_emp')
            && ($this->relationLoaded('employeeHealthProfile')
                ? $this->employeeHealthProfile !== null
                : $this->employeeHealthProfile()->exists());
        $hasDependentProfile = Schema::hasTable('dependents_profiles')
            && ($this->relationLoaded('dependentProfile')
                ? $this->dependentProfile !== null
                : $this->dependentProfile()->exists());

        $hasGuestProfile = Schema::hasTable('guest_profiles')
            && ($this->relationLoaded('guestProfile')
                ? $this->guestProfile !== null
                : $this->guestProfile()->exists());

        return $hasStudentProfile || $hasEmployeeProfile || $hasDependentProfile || $hasGuestProfile;
    }

    public function needsClinicAccountTypeSelection(): bool
    {
        if (self::normalizeRole($this->user_role) !== self::ROLE_STUDENT) {
            return false;
        }

        // Account selection belongs to the first setup only. Existing clinic
        // records must never be sent back through the selector.
        if ($this->hasExistingClinicHealthRecord()) {
            return false;
        }

        $accountType = $this->clinicAccountTypeKey();

        return $accountType === null
            || ($accountType === 'student' && !in_array($this->student_type, self::STUDENT_TYPES, true))
            || ($accountType === 'applicant' && !in_array($this->applicant_type, self::APPLICANT_TYPES, true));
    }

    public static function userTypeForClinicAccountType(string $type): ?string
    {
        return match ($type) {
            'applicant' => 'Applicant',
            'student' => 'Student',
            'faculty' => 'Faculty',
            'non_teaching_staff' => 'Admin',
            'dependent' => 'Dependent',
            'guest' => 'Guest',
            default => null,
        };
    }

    public function clinicAccountTypeKey(): ?string
    {
        $userType = strtolower(trim((string) $this->user_type));

        // An official student number plus a student IDP identity is the
        // authoritative marker for student health workflows. Local admin
        // permissions must not turn a Student Assistant into an employee.
        if ($this->hasOfficialStudentHealthIdentity()
            && ($this->isStudentIdentityRole() || $userType === 'faculty')) {
            return 'student';
        }

        $accountType = match ($userType) {
            'applicant' => 'applicant',
            'student', 'ojt', 'student / ojt' => 'student',
            'faculty' => 'faculty',
            'admin', 'staff', 'employee', 'non-teaching staff', 'non-teaching staff / admins' => 'non_teaching_staff',
            'dependent' => 'dependent',
            'guest' => 'guest',
            default => null,
        };

        if ($accountType !== null) return $accountType;

        // Legacy employee imports used employment status as user_type. Resolve
        // those only with an employee profile AND an authoritative staff marker.
        // A local admin permission/role alone must never reclassify a student.
        if (!in_array($userType, ['regular', 'permanent', 'contractual', 'temporary', 'casual', 'job order', 'part-time'], true)
            || $this->isStudentIdentityRole()) return null;
        $employee = $this->relationLoaded('employeeHealthProfile') ? $this->employeeHealthProfile
            : (Schema::hasTable('health_profile_emp') ? $this->employeeHealthProfile()->first() : null);
        if (!$employee || strtolower(trim((string) $employee->health_form_category)) === 'dependent') return null;

        $identityRole = str_replace(['-', ' '], '_', strtolower(trim((string) $this->idp_role)));
        if ($identityRole === 'faculty') return 'faculty';
        if (in_array($identityRole, ['admin', 'staff', 'employee', 'admin_designee', 'designee', 'non_teaching_staff'], true)) return 'non_teaching_staff';
        $hub = $this->relationLoaded('adminHubProfile') ? $this->adminHubProfile
            : (Schema::hasTable('admin_hub') ? $this->adminHubProfile()->first() : null);

        return in_array(strtolower(trim((string) $hub?->role)), ['admin_designee', 'designee'], true)
            ? 'non_teaching_staff' : null;
    }

    public function hasOfficialStudentHealthIdentity(): bool
    {
        if ($this->hasOfficialStudentNumber($this->student_number)) {
            return true;
        }

        $profileStudentNumber = $this->relationLoaded('healthProfile')
            ? $this->healthProfile?->student_number
            : (Schema::hasTable('health_profiles') ? $this->healthProfile()->value('student_number') : null);

        return $this->hasOfficialStudentNumber($profileStudentNumber);
    }

    private function isStudentIdentityRole(): bool
    {
        $idpRole = str_replace(['-', ' '], '_', strtolower(trim((string) $this->idp_role)));

        return in_array($idpRole, ['student', 'ojt', 'student_ojt'], true);
    }

    public function allowedClinicAccountTypes(): array
    {
        if ($this->hasPendingAdmissionReference()) {
            return ['applicant'];
        }

        $role = str_replace(['-', ' '], '_', strtolower(trim((string) $this->idp_role)));
        if ($role === 'guest') {
            return ['guest'];
        }

        $type = match ($role) {
            'applicant' => 'applicant',
            'student', 'ojt', 'student_ojt' => 'student',
            'faculty' => 'faculty',
            'admin', 'staff', 'employee', 'designee', 'admin_designee',
            'non_teaching', 'non_teaching_staff' => 'non_teaching_staff',
            'dependent', 'dependents' => 'dependent',
            'guest' => 'guest',
            default => null,
        };

        // IDP hints constrain form choices only, never local authorization.
        return $type !== null ? [$type] : array_keys(self::CLINIC_ACCOUNT_TYPES);
    }

    public function hasPendingAdmissionReference(): bool
    {
        $profile = $this->relationLoaded('healthProfile') ? $this->healthProfile : (
            \Illuminate\Support\Facades\Schema::hasTable('health_profiles') ? $this->healthProfile()->first() : null
        );
        if ($this->hasOfficialStudentNumber($this->student_number)
            || $this->hasOfficialStudentNumber($profile?->student_number)) {
            return false;
        }

        foreach ([$this->reference_number, $profile?->reference_number] as $reference) {
            $reference = strtoupper(trim((string) $reference));
            if ($reference !== ''
                && !preg_match('/^(CLN-|LOC-|TEST-LOCAL)/', $reference)
                && !preg_match('/^\d{4}-\d{5}-[A-Z]{2}-\d+$/', $reference)
                && $reference !== strtoupper(trim((string) $this->student_id))) {
                return true;
            }
        }

        return false;
    }

    public function clinicHealthFormAudience(): ?string
    {
        $accountType = $this->clinicAccountTypeKey();
        $isStudentIdentity = $accountType === 'student' && $this->isStudentIdentityRole();

        // A Student Assistant may use the student portal while retaining the
        // local admin role needed for clinic module permissions.
        if (self::normalizeRole($this->user_role) !== self::ROLE_STUDENT && !$isStudentIdentity) {
            return null;
        }

        if ($accountType === 'applicant' && $this->applicant_type === 'transferee') {
            return 'applicant';
        }

        if ($this->hasPendingAdmissionReference()) {
            return 'applicant';
        }

        if ($accountType === 'applicant') {
            $profile = $this->relationLoaded('healthProfile') ? $this->healthProfile : (
                \Illuminate\Support\Facades\Schema::hasTable('health_profiles') ? $this->healthProfile()->first() : null
            );
            if ($this->hasOfficialStudentNumber($this->student_number)
                || $this->hasOfficialStudentNumber($profile?->student_number)) {
                return 'student';
            }
        }

        return match ($accountType) {
            'faculty', 'non_teaching_staff' => 'employee',
            'student' => 'student',
            'applicant' => 'applicant',
            'dependent' => 'employee',
            'guest' => 'guest',
            default => 'unselected',
        };
    }

    private function hasOfficialStudentNumber(?string $value): bool
    {
        $studentNumber = strtoupper(trim((string) $value));

        return $studentNumber !== ''
            && !Str::startsWith($studentNumber, ['CLN-', 'LOC-', 'TEST-LOCAL'])
            && preg_match('/^\d{4}-\d{5}-[A-Z]{2}-\d+$/', $studentNumber) === 1;
    }

    public function clinicUserType(): ?string
    {
        $accountType = $this->clinicAccountTypeKey();

        return $accountType !== null ? self::userTypeForClinicAccountType($accountType) : null;
    }

    public function clinicHealthFormRoute(): ?string
    {
        if ($this->clinicHealthFormAudience() === 'applicant'
            && $this->clinicAccountTypeKey() === 'applicant'
            && $this->applicant_type === 'transferee') {
            return 'health.form.transferee';
        }

        return match ($this->clinicHealthFormAudience()) {
            'applicant' => 'health.form',
            'student' => 'health.form.student',
            'employee' => $this->clinicAccountTypeKey() === 'dependent' ? 'health.form.dependent' : 'health.form.employee',
            'guest' => 'health.form.guest',
            'dependent' => 'dependent.profile.form',
            default => null,
        };
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
     'first_name',
    'last_name',
    'suffix_name',
    'name',
    'student_id',
    'student_number',
    'employee_number',
    'reference_number',
    'DOB',
    'middle_name',
    'gender',
    'height',
    'weight',
    'email',
    'contact_no',
    'course',
    'year',
    'section',
    'barcode',
    'user_role',
    'idp_role',
    'user_type',
    'student_type',
    'applicant_type',
    'sis_reference_number',
    'status',
    'password',
    'is_health_profile_completed',
    'notification_read_map',
    'notification_email_enabled',
    'notification_system_enabled',
    'admin_appointment_email_alerts',
    'module_permissions',
    'allow_consultation_without_doctor',

];

    /**
     * The attributes that should be hidden for arrays.
     */
    protected $hidden = [
        'password',
        'remember_token',
        'profile_photo',
    ];

    /**
     * The attributes that should be cast to native types.
     */
    protected $casts = [
        'is_admin' => 'boolean',
        'ladderized_student_number_updated_at' => 'datetime',
        'profile_photo_updated_at' => 'datetime',
        'notification_read_map' => 'array',
        'notification_email_enabled' => 'boolean',
        'notification_system_enabled' => 'boolean',
        'admin_appointment_email_alerts' => 'boolean',
        'module_permissions' => 'array',
        'allow_consultation_without_doctor' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            $firstName = trim((string) ($user->first_name ?? ''));
            $middleName = trim((string) ($user->middle_name ?? ''));
            $lastName = trim((string) ($user->last_name ?? ''));
            $hasSuffixNameColumn = \Illuminate\Support\Facades\Schema::hasColumn('users', 'suffix_name');
            $suffixName = $hasSuffixNameColumn ? trim((string) ($user->suffix_name ?? '')) : '';
            $name = trim((string) ($user->name ?? ''));

            if ($firstName === '' && $name !== '') {
                $parts = preg_split('/\s+/', $name) ?: [];
                $firstName = $parts[0] ?? '';
                $lastName = count($parts) > 1 ? trim(implode(' ', array_slice($parts, 1))) : '';
            }

            if ($firstName === '') {
                $firstName = 'Applicant';
            }

            if ($lastName === '') {
                $lastName = 'User';
            }

            $name = trim(implode(' ', array_filter([
                $firstName,
                $middleName,
                $lastName,
                $suffixName,
            ])));

            $user->first_name = $firstName;
            $user->middle_name = $middleName !== '' ? $middleName : null;
            $user->last_name = $lastName;
            if ($hasSuffixNameColumn) {
                $user->suffix_name = $suffixName !== '' ? $suffixName : null;
            }
            $user->name = $name;

            if (trim((string) ($user->email ?? '')) === '') {
                $seed = trim((string) ($user->student_number ?? $user->student_id ?? Str::lower(Str::random(8))));
                $user->email = Str::slug($seed, '.') . '@idp.local';
            }
        });
    }

    /**
     * MAGIC ACCESSOR for $user->name
     * Returns the structured student name when name parts are available.
     */
    public function getNameAttribute($value)
    {
        if ($this->first_name) {
            return trim(implode(' ', array_filter([
                $this->first_name,
                $this->middle_name,
                $this->last_name,
                $this->suffix_name,
            ])));
        }
        return $value;
    }

    /**
     * RELATION: User has many appointments
     */
    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    public function adminProfile()
    {
        return $this->hasOne(Admin::class, 'user_id', 'id');
    }

    public function adminHubProfile()
    {
        return $this->hasOne(AdminHub::class, 'user_id', 'id');
    }

    /**
     * Scope users that remain visible to clinic records after an Admin Hub action.
     */
    public function scopeVisibleForAdminHubRecords($query)
    {
        if (!Schema::hasTable('admin_hub')
            || !Schema::hasColumn('admin_hub', 'status')
            || !Schema::hasColumn('users', 'status')) {
            return $query;
        }

        $statusColumn = $query->getModel()->qualifyColumn('status');

        return $query->where(function ($visibilityQuery) use ($statusColumn) {
            $visibilityQuery->whereNull($statusColumn)
                ->orWhere($statusColumn, 'active')
                ->orWhereDoesntHave('adminHubProfile', function ($adminHubQuery) {
                    $adminHubQuery->where('status', 'inactive');
                });
        });
    }

    public function isVisibleForAdminHubRecords(): bool
    {
        if (!Schema::hasTable('admin_hub')
            || !Schema::hasColumn('admin_hub', 'status')
            || !Schema::hasColumn('users', 'status')) {
            return true;
        }

        if (strtolower(trim((string) $this->status)) !== 'inactive') {
            return true;
        }

        return !$this->adminHubProfile()
            ->where('status', 'inactive')
            ->exists();
    }

    /**
     * SCOPE: Only students
     */
    public function scopeStudents($query)
    {
        return $query->where('is_admin', 0);
    }

    public function hasRole($roles): bool
    {
        $currentRole = self::normalizeRole($this->user_role);
        $roles = is_array($roles) ? $roles : [$roles];
        $roles = array_map(function ($role) {
            return self::normalizeRole((string) $role);
        }, $roles);

        return in_array($currentRole, $roles, true);
    }

    public function isAdminLike(): bool
    {
        return $this->hasRole(self::ROLE_SUPERADMIN);
    }

    public function isStudentAssistant(): bool
    {
        $rawRole = strtolower(trim((string) $this->user_role));
        $userType = strtolower(trim((string) ($this->user_type ?? '')));
        $idpRole = str_replace(['-', ' '], '_', strtolower(trim((string) ($this->idp_role ?? ''))));

        return in_array($rawRole, ['student_assistant', 'studentassistant', 'assistant'], true)
            || (
                self::normalizeRole($rawRole) === self::ROLE_ADMIN
                && (
                    in_array($userType, ['assistant', 'student assistant', 'student_assistant'], true)
                    || in_array($idpRole, ['student_assistant', 'studentassistant', 'assistant'], true)
                )
            );
    }

    public function canAccessPermission(string $permission): bool
    {
        return app(\App\Services\ModulePermissionService::class)->can($this, $permission);
    }

    public function canAccessAnyPermission(array $permissions): bool
    {
        return app(\App\Services\ModulePermissionService::class)->canAny($this, $permissions);
    }

    public function healthProfile()
    {
        return $this->hasOne(HealthProfile::class);
    }

    public function healthFormSubmissions(): HasMany
    {
        return $this->hasMany(HealthFormSubmission::class);
    }

    public function healthProfileStaff()
    {
        return $this->hasOne(HealthProfileStaff::class);
    }

    public function employeeHealthProfile()
    {
        return $this->hasOne(EmployeeHealthProfile::class, 'user_id');
    }

    public function dependentProfile()
    {
        return $this->hasOne(DependentsProfile::class, 'user_id');
    }

    public function guestProfile()
    {
        return $this->hasOne(GuestProfile::class, 'user_id');
    }

    public function linkedDependents()
    {
        return $this->hasMany(EmployeeHealthProfile::class, 'linked_employee_user_id');
    }
}
