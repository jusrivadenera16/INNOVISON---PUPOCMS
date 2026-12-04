<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Concerns\EncryptsHealthProfileFields;
use App\Models\Concerns\ExcludesInactiveUserRecords;

class EmployeeHealthProfile extends Model
{
    use SoftDeletes, ExcludesInactiveUserRecords, EncryptsHealthProfileFields;

    protected $table = 'health_profile_emp';

    protected $fillable = [
        'user_id',
        'employee_number',
        'id_number',
        'linked_employee_user_id',
        'health_form_category',
        'employee_photo',
        'first_name',
        'middle_name',
        'last_name',
        'suffix_name',
        'name',
        'home_address',
        'street',
        'barangay',
        'municipality',
        'province',
        'contact_no',
        'emergency_contact_person',
        'emergency_contact_relationship',
        'emergency_contact_no',
        'form_date',
        'office',
        'course_college',
        'school_year',
        'age',
        'sex',
        'civil_status',
        'birthday',
        'past_medical_history',
        'past_medical_history_others',
        'previous_hospitalization',
        'previous_hospitalization_details',
        'operation_surgery',
        'operation_surgery_details',
        'current_medications',
        'allergies',
        'family_history',
        'family_history_others',
        'cigarette_smoking',
        'alcohol_drinking',
        'traveled_abroad',
        'latest_travel_date',
        'latest_travel_destination',
        'has_disability',
        'disability_type',
        'student_photo',
        'health_declaration',
        'medical_certificate',
        'chest_xray_document',
        'pwd_id_proof',
        'vital_signs_distress_status',
        'height',
        'weight',
        'bmi',
        'bp',
        'hr',
        'rr',
        'temperature',
        'head_findings',
        'eyes_findings',
        'ears_findings',
        'throat_findings',
        'chest_lungs_findings',
        'chest_xray_result',
        'breast_findings',
        'heart_murmur',
        'heart_rhythm',
        'abdomen_findings',
        'genito_urinary_date_lmp',
        'extremities_findings',
        'vertebral_column_findings',
        'skin_findings',
        'scars_findings',
        'working_impression',
        'fit_status',
        'for_work_up',
        'referred_to',
        'referred_to_others',
        'follow_up_on',
        'physician_signature',
        'staff_signature',
        'uploaded_signature_path',
        'signature_type',
        'certified_at',
        'submission_status',
        'clearance_status',
        'pending_reason',
        'documents_valid',
        'verified_at',
        'approved_by_user_id',
        'resubmission_required_fields',
        'resubmission_requested_at',
        'pending_compliance_reminder_sent_at',
        'pending_compliance_reminder_count',
        'resubmitted_at',
        'staff_health_form_pdf_path',
        'draft_data',
        'privacy_consent_version',
        'privacy_consent_at',
    ];

    protected $casts = [
        'form_date' => 'date',
        'birthday' => 'date',
        'age' => 'integer',
        'past_medical_history' => 'array',
        'previous_hospitalization' => 'boolean',
        'operation_surgery' => 'boolean',
        'family_history' => 'array',
        'cigarette_smoking' => 'boolean',
        'alcohol_drinking' => 'boolean',
        'traveled_abroad' => 'boolean',
        'has_disability' => 'boolean',
        'head_findings' => 'array',
        'eyes_findings' => 'array',
        'ears_findings' => 'array',
        'throat_findings' => 'array',
        'chest_lungs_findings' => 'array',
        'skin_findings' => 'array',
        'referred_to' => 'array',
        'certified_at' => 'datetime',
        'documents_valid' => 'boolean',
        'verified_at' => 'datetime',
        'resubmission_required_fields' => 'array',
        'resubmission_requested_at' => 'datetime',
        'pending_compliance_reminder_sent_at' => 'datetime',
        'pending_compliance_reminder_count' => 'integer',
        'resubmitted_at' => 'datetime',
        'draft_data' => 'array',
        'privacy_consent_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function linkedEmployee()
    {
        return $this->belongsTo(User::class, 'linked_employee_user_id');
    }

    public function getStudentPhotoAttribute($value)
    {
        return $value ?: ($this->attributes['employee_photo'] ?? null);
    }

    public function setStudentPhotoAttribute($value): void
    {
        $this->attributes[\Schema::hasColumn($this->getTable(), 'employee_photo') ? 'employee_photo' : 'student_photo'] = $value;
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function correctionRequests()
    {
        return $this->hasMany(HealthProfileCorrectionRequest::class, 'employee_health_profile_id');
    }

    public function medicalAssessments()
    {
        return $this->hasMany(StudentMedicalAssessment::class, 'employee_health_profile_id')->latest();
    }

    public function healthFormSubmissions()
    {
        return $this->hasMany(HealthFormSubmission::class, 'employee_health_profile_id');
    }

    public function isAwaitingHealthFormReview(): bool
    {
        $latest = $this->healthFormSubmissions()->latest('id')->first(['status', 'submitted_at', 'approved_at']);

        if ($latest) {
            return $latest->submitted_at !== null
                && $latest->approved_at === null
                && in_array($latest->status, [
                    HealthFormSubmission::STATUS_SUBMITTED,
                    HealthFormSubmission::STATUS_NEEDS_CORRECTION,
                    'under_review',
                ], true);
        }

        // Legacy submissions may not have a version row yet.
        return !$this->verified_at
            && ($this->submission_status === 'submitted'
                || (in_array($this->clearance_status, ['Pending', 'For Verification', 'Pending Resubmission'], true)
                    && (filled($this->certified_at) || filled($this->student_photo)
                        || filled($this->health_declaration) || filled($this->staff_health_form_pdf_path))));
    }

    public function activeCorrectionRequest()
    {
        return $this->hasOne(HealthProfileCorrectionRequest::class, 'employee_health_profile_id')
            ->whereIn('status', [
                HealthProfileCorrectionRequest::STATUS_PENDING,
                HealthProfileCorrectionRequest::STATUS_UNDER_REVIEW,
            ])
            ->latestOfMany();
    }

    public function hasMedicalCondition(): bool
    {
        $arrays = [
            $this->past_medical_history,
            $this->family_history,
        ];

        foreach ($arrays as $value) {
            if (is_array($value) && count(array_filter($value)) > 0) {
                return true;
            }
        }

        return (bool) $this->previous_hospitalization
            || (bool) $this->operation_surgery
            || (bool) $this->cigarette_smoking
            || (bool) $this->alcohol_drinking
            || (bool) $this->traveled_abroad
            || (bool) $this->has_disability
            || trim((string) $this->past_medical_history_others) !== ''
            || trim((string) $this->family_history_others) !== ''
            || trim((string) $this->current_medications) !== ''
            || trim((string) $this->allergies) !== ''
            || trim((string) $this->disability_type) !== '';
    }
}

