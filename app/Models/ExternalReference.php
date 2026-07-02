<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ExternalReference extends Model
{
    protected $fillable = ['referencable_type', 'referencable_id', 'source', 'external_id', 'external_url', 'metadata', 'last_synced_at'];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'last_synced_at' => 'datetime',
        ];
    }

    public function referencable(): MorphTo
    {
        return $this->morphTo();
    }
}
