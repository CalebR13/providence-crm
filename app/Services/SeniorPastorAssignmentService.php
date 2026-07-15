<?php

namespace App\Services;

use App\Exceptions\SeniorPastorAssignmentException;
use App\Models\Church;
use App\Models\ChurchAffiliation;
use App\Models\Person;
use Illuminate\Support\Facades\DB;

class SeniorPastorAssignmentService
{
    public function assign(Church $church, ?Person $person, bool $ensureAffiliation = true, string $source = 'manual'): Church
    {
        return DB::transaction(function () use ($church, $person, $ensureAffiliation, $source): Church {
            $church = Church::query()->lockForUpdate()->findOrFail($church->id);

            if (! $person) {
                $church->forceFill(['senior_pastor_id' => null])->save();

                return $church->refresh();
            }

            $person = Person::query()->lockForUpdate()->findOrFail($person->id);

            $this->assertHomeChurch($church, $person);

            $assignedElsewhere = Church::query()
                ->lockForUpdate()
                ->where('senior_pastor_id', $person->id)
                ->whereKeyNot($church->id)
                ->exists();

            if ($assignedElsewhere) {
                throw SeniorPastorAssignmentException::alreadyAssigned();
            }

            $previousPersonId = (int) ($church->senior_pastor_id ?? 0);

            if ($previousPersonId > 0 && $previousPersonId !== (int) $person->id) {
                $this->endCurrentPastorAffiliation($previousPersonId, $church);
            }

            $church->forceFill([
                'senior_pastor_id' => $person->id,
                // The imported text is review-only once a durable link exists.
                'pastor' => null,
            ])->save();

            if ($ensureAffiliation) {
                $this->ensureCompatibleAffiliation($person, $church, $source);
            }

            return $church->refresh()->load('seniorPastor');
        });
    }

    public function clear(Church $church): Church
    {
        return DB::transaction(function () use ($church): Church {
            $church = Church::query()->lockForUpdate()->findOrFail($church->id);
            $church->forceFill(['senior_pastor_id' => null])->save();

            return $church->refresh();
        });
    }

    /**
     * Clear a person's current designation before changing their home church.
     * Callers should wrap this and the person update in their transaction.
     */
    public function clearForPerson(Person $person): void
    {
        $church = Church::query()
            ->lockForUpdate()
            ->where('senior_pastor_id', $person->id)
            ->first();

        if ($church) {
            $this->endCurrentPastorAffiliation($person->id, $church);
            $church->forceFill(['senior_pastor_id' => null])->save();
        }
    }

    public function transferHomeChurch(Person $person, ?int $newChurchId, ?callable $afterUpdate = null): Person
    {
        return DB::transaction(function () use ($person, $newChurchId, $afterUpdate): Person {
            $person = Person::query()->lockForUpdate()->findOrFail($person->id);
            $newChurchId = $newChurchId ? (int) $newChurchId : null;

            if ((int) ($person->home_church_id ?? 0) !== (int) ($newChurchId ?? 0)) {
                $this->clearForPerson($person);
                $person->forceFill(['home_church_id' => $newChurchId])->save();
            }

            if ($afterUpdate) {
                $afterUpdate($person);
            }

            return $person->refresh();
        });
    }

    protected function assertHomeChurch(Church $church, Person $person): void
    {
        if ((int) $person->home_church_id !== (int) $church->id) {
            throw SeniorPastorAssignmentException::homeChurchMismatch();
        }
    }

    protected function ensureCompatibleAffiliation(Person $person, Church $church, string $source): void
    {
        $hasCurrentPastorAffiliation = $person->churchAffiliations()
            ->where('church_id', $church->id)
            ->where('role', 'pastor')
            ->where('is_current', true)
            ->exists();

        if (! $hasCurrentPastorAffiliation) {
            $person->churchAffiliations()->create([
                'church_id' => $church->id,
                'role' => 'pastor',
                'title' => 'Pastor',
                'is_current' => true,
                'is_primary' => ! $person->churchAffiliations()
                    ->where('church_id', $church->id)
                    ->where('is_current', true)
                    ->where('is_primary', true)
                    ->exists(),
                'source' => $source === 'manual' ? 'senior_pastor_assignment' : $source,
            ]);
        }

        $profile = $person->ministryProfile()->first();

        if (! $profile) {
            $person->ministryProfile()->create(['primary_role' => 'pastor']);
        }
    }

    protected function endCurrentPastorAffiliation(int $personId, Church $church): void
    {
        ChurchAffiliation::query()
            ->where('person_id', $personId)
            ->where('church_id', $church->id)
            ->where('role', 'pastor')
            ->where('is_current', true)
            ->update([
                'ended_at' => now()->toDateString(),
                'ended_at_precision' => 'day',
                'is_current' => false,
                'is_primary' => false,
            ]);
    }
}
