<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['campaign_id', 'key', 'name', 'position', 'reporting_category', 'is_terminal', 'is_active'])]
class CampaignStage extends Model
{
    protected function casts(): array
    {
        return ['is_terminal' => 'boolean', 'is_active' => 'boolean'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(CampaignMember::class, 'current_stage_id');
    }
}
