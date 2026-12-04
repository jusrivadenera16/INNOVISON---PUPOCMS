<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppointmentInventoryIssuance extends Model
{
    protected $fillable = [
        'appointment_id', 'item_id', 'issued_by', 'item_name', 'item_category',
        'quantity', 'unit', 'issued_on', 'request_token',
    ];

    protected $casts = ['quantity' => 'decimal:6', 'issued_on' => 'date'];
}
