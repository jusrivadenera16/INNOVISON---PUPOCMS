<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmergencyPasswordChangeRequest extends Model
{
    protected $fillable = ['emergency_account_id', 'status', 'approved_by', 'approved_at', 'expires_at', 'completed_at'];

    protected $casts = [
        'approved_at' => 'datetime',
        'expires_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(EmergencyAccount::class, 'emergency_account_id');
    }
}
