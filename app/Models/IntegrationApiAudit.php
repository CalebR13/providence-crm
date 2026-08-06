<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationApiAudit extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'integration_credential_id',
        'person_id',
        'person_public_uuid',
        'request_id',
        'action',
        'before_revision',
        'after_revision',
        'changes',
    ];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }
}
