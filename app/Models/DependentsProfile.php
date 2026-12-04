<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\EncryptsHealthProfileFields;
use App\Models\Concerns\ExcludesInactiveUserRecords;

class DependentsProfile extends Model
{
    use ExcludesInactiveUserRecords, EncryptsHealthProfileFields;

    protected $table = 'dependents_profiles';

    protected $fillable = [
        'user_id',
        'idp_user_id',
        'idp_role',
        'id_number',
        'first_name',
        'middle_name',
        'last_name',
        'suffix_name',
        'email',
        'birthday',
        'age',
        'sex',
        'civil_status',
        'street',
        'barangay',
        'municipality',
        'province',
        'home_address',
        'contact_no',
        'landline',
        'emergency_contact_name',
        'emergency_contact_relationship',
        'emergency_contact_no',
        'submitted_at',
        'privacy_consent_version',
        'privacy_consent_at',
    ];

    protected $casts = [
        'birthday' => 'date',
        'submitted_at' => 'datetime',
        'privacy_consent_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
