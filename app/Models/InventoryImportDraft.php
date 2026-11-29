<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class InventoryImportDraft extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'payload', 'version'];
    protected $attributes = ['version' => 1];

    protected $casts = ['payload' => 'array', 'version' => 'integer'];

    public function preview(): array
    {
        return $this->payload + ['draft_id' => $this->id, 'draft_version' => $this->version];
    }
}
