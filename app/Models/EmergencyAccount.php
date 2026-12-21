<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmergencyAccount extends Model
{
    protected $fillable = ['email', 'password_hash', 'role', 'email_verified_at', 'created_by'];

    protected $hidden = ['password_hash'];

    protected $casts = ['email_verified_at' => 'datetime'];

    public function passwordChangeRequests(): HasMany
    {
        return $this->hasMany(EmergencyPasswordChangeRequest::class);
    }
}
