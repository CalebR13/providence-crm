<?php

use App\Models\Church;
use App\Models\Person;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        Person::query()->orderBy('id')->each(function (Person $person) use ($now) {
            if ($person->has_providence_profile) {
                DB::table('providence_profiles')->insertOrIgnore([
                    'person_id' => $person->id,
                    'status' => $this->providenceStatus($person->relationship_status),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if ($this->hasProspectFacts($person)) {
                DB::table('prospect_profiles')->insertOrIgnore([
                    'person_id' => $person->id,
                    'engagement_stage' => $this->prospectStage($person->interest_level),
                    'hs_grad_year' => $person->hs_grad_year,
                    'majors_of_interest' => $this->jsonValue($person->majors_of_interest),
                    'origin' => $person->origin,
                    'recruited_church_id' => $person->recruited_church_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if ($this->hasStudentFacts($person)) {
                DB::table('student_profiles')->insertOrIgnore([
                    'person_id' => $person->id,
                    'student_status' => $this->studentStatus($person->relationship_status),
                    'pbc_grad_year' => $person->pbc_grad_year,
                    'major_studied' => $person->major_studied,
                    'completion_status' => $person->completion_status,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if ($person->ministry_role) {
                DB::table('ministry_profiles')->insertOrIgnore([
                    'person_id' => $person->id,
                    'primary_role' => $person->ministry_role,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if ($person->home_church_id) {
                DB::table('church_affiliations')->insertOrIgnore([
                    'person_id' => $person->id,
                    'church_id' => $person->home_church_id,
                    'role' => $person->ministry_role ?: 'member',
                    'title' => $person->ministry_role ? $this->titleFromRole($person->ministry_role) : null,
                    'is_current' => true,
                    'is_primary' => true,
                    'source' => 'legacy_people',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if ($person->spouse_id && $person->spouse_id !== $person->id) {
                DB::table('person_relationships')->insertOrIgnore([
                    'person_id' => min($person->id, $person->spouse_id),
                    'related_person_id' => max($person->id, $person->spouse_id),
                    'category' => 'family',
                    'type' => 'spouse',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if ($person->pipedrive_id) {
                DB::table('external_references')->insertOrIgnore([
                    'referencable_type' => Person::class,
                    'referencable_id' => $person->id,
                    'source' => 'pipedrive',
                    'external_id' => (string) $person->pipedrive_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if (filled($person->notes)) {
                DB::table('notes')->insert([
                    'notable_type' => Person::class,
                    'notable_id' => $person->id,
                    'body' => $person->notes,
                    'format' => 'plain',
                    'created_at' => $person->created_at ?: $now,
                    'updated_at' => $person->updated_at ?: $now,
                ]);
            }
        });

        Church::query()->whereNotNull('pipedrive_id')->orderBy('id')->each(function (Church $church) use ($now) {
            DB::table('external_references')->insertOrIgnore([
                'referencable_type' => Church::class,
                'referencable_id' => $church->id,
                'source' => 'pipedrive',
                'external_id' => (string) $church->pipedrive_id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        DB::table('notes')->where('notable_type', Person::class)->delete();
        DB::table('external_references')->whereIn('referencable_type', [Person::class, Church::class])->delete();
        DB::table('person_relationships')->where('type', 'spouse')->delete();
        DB::table('church_affiliations')->where('source', 'legacy_people')->delete();
        DB::table('ministry_profiles')->delete();
        DB::table('student_profiles')->delete();
        DB::table('prospect_profiles')->delete();
        DB::table('providence_profiles')->delete();
    }

    private function hasProspectFacts(Person $person): bool
    {
        return in_array($person->relationship_status, ['prospect', 'applicant', 'did_not_attend'], true)
            || filled($person->interest_level)
            || filled($person->hs_grad_year)
            || filled($person->origin)
            || filled($person->recruited_church_id)
            || collect($person->majors_of_interest)->filter()->isNotEmpty();
    }

    private function hasStudentFacts(Person $person): bool
    {
        return in_array($person->relationship_status, ['current_student', 'alumni', 'former_student'], true)
            || filled($person->pbc_grad_year)
            || filled($person->major_studied)
            || filled($person->completion_status);
    }

    private function providenceStatus(?string $relationshipStatus): string
    {
        return match ($relationshipStatus) {
            'never_attended' => 'inactive',
            default => 'active',
        };
    }

    private function prospectStage(?string $interestLevel): ?string
    {
        return match ($interestLevel) {
            'Aware' => 'aware',
            'Engaged' => 'engaged',
            'Committed' => 'committed',
            'Not Interested' => 'not_interested',
            'Declined' => 'not_interested',
            default => null,
        };
    }

    private function studentStatus(?string $relationshipStatus): ?string
    {
        return match ($relationshipStatus) {
            'current_student' => 'current_student',
            'alumni' => 'alumni',
            'former_student' => 'former_student',
            default => null,
        };
    }

    private function jsonValue(mixed $value): ?string
    {
        if ($value === null || $value === []) {
            return null;
        }

        return is_string($value) ? $value : json_encode($value);
    }

    private function titleFromRole(string $role): string
    {
        return str($role)->replace('_', ' ')->title()->toString();
    }
};
