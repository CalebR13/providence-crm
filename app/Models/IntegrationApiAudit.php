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
        'scope',
        'occurrence_public_uuids',
        'resource_public_uuids',
        'message_id',
        'aggregate_id',
        'before_revision',
        'after_revision',
        'changes',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'occurrence_public_uuids' => 'array',
            'resource_public_uuids' => 'array',
        ];
    }
}
