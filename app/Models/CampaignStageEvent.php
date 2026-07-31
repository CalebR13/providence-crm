<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['campaign_member_id', 'from_stage_id', 'to_stage_id', 'occurred_at', 'created_by', 'source', 'source_reference', 'import_run_id', 'metadata'])]
class CampaignStageEvent extends Model
{
    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'metadata' => 'array'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(CampaignMember::class, 'campaign_member_id');
    }

    public function fromStage(): BelongsTo
    {
        return $this->belongsTo(CampaignStage::class, 'from_stage_id');
    }

    public function toStage(): BelongsTo
    {
        return $this->belongsTo(CampaignStage::class, 'to_stage_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
