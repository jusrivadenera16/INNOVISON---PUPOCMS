<?php

// app/Models/Consultation.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Concerns\ExcludesInactiveUserRecords;

class Consultation extends Model
{
    use SoftDeletes, ExcludesInactiveUserRecords;

    protected $fillable = [
    'user_id', 'attending_staff_id', 'attending_staff_name', 'name', 'consultation_date',
    'time_in', 'time_out', 'user_type', 'user_role', 'consultation_source', 'service',
    'medical_condition_id', 'height', 'weight', 'temperature', 'blood_pressure', 'pulse_rate',
    'respiratory_rate', 'covid_status', 'covid_positive_date', 'reason_for_visit', 'certificate_type', 'certificate_details', 'referral_type', 'referral_details', 'laboratory_imaging_type', 'laboratory_imaging_request', 'medicine', 'item_id',
    'medicine_quantity', 'medicine_unit', 'comments'
];

    protected $casts = [
        'consultation_date' => 'date',
        'covid_positive_date' => 'date',
        'medicine_quantity' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attendingStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attending_staff_id');
    }

    public function medicineItem(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function medicines(): HasMany
    {
        return $this->hasMany(ConsultationMedicine::class);
    }

    public function supplies(): HasMany
    {
        return $this->hasMany(ConsultationSupply::class);
    }

    public function evaluation(): HasOne
    {
        return $this->hasOne(ConsultationEvaluation::class);
    }

    public function medicalCondition(): BelongsTo
    {
        return $this->belongsTo(MedicalConditions::class, 'medical_condition_id');
    }
}
