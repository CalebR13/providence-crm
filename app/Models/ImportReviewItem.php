<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['import_run_id', 'type', 'source_key', 'source_id', 'status', 'proposed_action', 'selected_action', 'selected_person_id', 'selected_church_id', 'selected_user_id', 'source_payload', 'proposed_payload', 'candidate_payload', 'warnings', 'reviewed_by', 'reviewed_at', 'applied_at'])]
class ImportReviewItem extends Model
{
    public const TYPE_EVENTS_NWBBC_PERSON = 'events_nwbbc_person';

    public const TYPE_EVENTS_NWBBC_CHURCH = 'events_nwbbc_church';

    public const TYPE_CODA_PROSPECT = 'coda_prospect';

    protected function casts(): array
    {
        return [
            'source_payload' => 'array',
            'proposed_payload' => 'array',
            'candidate_payload' => 'array',
            'warnings' => 'array',
            'reviewed_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    public function importRun(): BelongsTo
    {
        return $this->belongsTo(ImportRun::class);
    }

    public function selectedPerson(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'selected_person_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function selectedChurch(): BelongsTo
    {
        return $this->belongsTo(Church::class, 'selected_church_id');
    }

    public function selectedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'selected_user_id');
    }
}
