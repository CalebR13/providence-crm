<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('people') || ! Schema::hasTable('recruiting_profiles')) {
            return;
        }

        $stageMap = [
            'Aware' => 'aware',
            'Engaged' => 'engaged',
            'Committed' => 'committed',
            'Not Interested' => 'not_interested',
            'Declined' => 'not_interested',
        ];

        DB::table('people')
            ->select([
                'id',
                'relationship_status',
                'interest_level',
                'hs_grad_year',
                'majors_of_interest',
                'origin',
                'recruited_church_id',
            ])
            ->orderBy('id')
            ->chunk(500, function ($people) use ($stageMap) {
                foreach ($people as $person) {
                    if (! $this->shouldBackfillRecruitingProfile($person)) {
                        continue;
                    }

                    $now = now();
                    $attributes = [
                        'engagement_stage' => $stageMap[$person->interest_level] ?? null,
                        'hs_grad_year' => $person->hs_grad_year,
                        'majors_of_interest' => $person->majors_of_interest,
                        'origin' => $person->origin,
                        'recruited_church_id' => $person->recruited_church_id,
                        'updated_at' => $now,
                    ];

                    $exists = DB::table('recruiting_profiles')
                        ->where('person_id', $person->id)
                        ->exists();

                    if ($exists) {
                        DB::table('recruiting_profiles')
                            ->where('person_id', $person->id)
                            ->update($attributes);

                        continue;
                    }

                    DB::table('recruiting_profiles')->insert(array_merge($attributes, [
                        'person_id' => $person->id,
                        'created_at' => $now,
                    ]));
                }
            });
    }

    public function down(): void
    {
        // No-op: this backfill creates durable profile data from existing people rows.
    }

    protected function shouldBackfillRecruitingProfile(object $person): bool
    {
        if (in_array($person->relationship_status, ['prospect', 'applicant', 'did_not_attend'], true)) {
            return true;
        }

        return filled($person->interest_level)
            || filled($person->hs_grad_year)
            || filled($person->origin)
            || filled($person->recruited_church_id)
            || $this->hasMajorsOfInterest($person->majors_of_interest);
    }

    protected function hasMajorsOfInterest(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        if (is_array($value)) {
            return collect($value)->filter()->isNotEmpty();
        }

        $decoded = json_decode((string) $value, true);

        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return collect($decoded)->filter()->isNotEmpty();
        }

        return filled($value);
    }
};
