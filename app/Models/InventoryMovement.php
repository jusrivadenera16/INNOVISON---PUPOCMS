<?php

namespace App\Models;

use App\Casts\EncryptedHealthData;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryMovement extends Model
{
    use HasFactory;

    protected $fillable = [
        'item_id',
        'user_id',
        'type',
        'movement_date',
        'reason',
        'quantity',
        'stock_before',
        'stock_after',
        'unit',
        'batch_number',
        'supplier_source',
        'notes',
        'patient_type',
        'patient_name',
        'patient_identifier_type',
        'patient_identifier',
        'appointment_reference',
        'request_token',
    ];

    protected $casts = [
        'quantity' => 'decimal:6',
        'stock_before' => 'decimal:6',
        'stock_after' => 'decimal:6',
        'movement_date' => 'date',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        if (config('health_data_encryption.enabled')) {
            $this->mergeCasts([
                'patient_type' => EncryptedHealthData::class,
                'patient_name' => EncryptedHealthData::class,
                'patient_identifier_type' => EncryptedHealthData::class,
                'patient_identifier' => EncryptedHealthData::class,
                'appointment_reference' => EncryptedHealthData::class,
            ]);
        }
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
