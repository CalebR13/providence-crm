<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['campaign_member_id', 'suppressed', 'reason', 'occurred_at', 'created_by', 'source', 'source_reference', 'import_run_id', 'metadata'])]
class CampaignSuppressionEvent extends Model
{
    protected function casts(): array
    {
        return ['suppressed' => 'boolean', 'occurred_at' => 'datetime', 'metadata' => 'array'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(CampaignMember::class, 'campaign_member_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
