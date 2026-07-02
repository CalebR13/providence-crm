<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Church;
use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\ExternalReference;
use App\Models\Household;
use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase1ArchitectureTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_people_data_backfills_profile_relationship_reference_affiliation_and_note_rows(): void
    {
        $church = Church::create([
            'name' => 'Foundation Baptist Church',
            'address_city' => 'Knoxville',
            'address_state' => 'TN',
            'pipedrive_id' => 9001,
        ]);
        $spouse = Person::create([
            'first_name' => 'Mary',
            'last_name' => 'Example',
            'relationship_status' => 'never_attended',
        ]);
        $person = Person::create([
            'first_name' => 'John',
            'last_name' => 'Example',
            'home_church_id' => $church->id,
            'recruited_church_id' => $church->id,
            'spouse_id' => $spouse->id,
            'has_providence_profile' => true,
            'relationship_status' => 'prospect',
            'interest_level' => 'Engaged',
            'hs_grad_year' => 2027,
            'majors_of_interest' => ['Pastoral Theology'],
            'origin' => 'referral',
            'ministry_role' => 'pastor',
            'pipedrive_id' => 7001,
            'notes' => 'Legacy note body.',
        ]);

        $this->runPhase1Backfill();

        $person->refresh()->load(['recruitingProfile', 'ministryProfile', 'churchAffiliations', 'relationships', 'relatedRelationships', 'externalReferences']);

        $this->assertSame('engaged', $person->effectiveRecruitingEngagementStage());
        $this->assertSame(2027, $person->recruitingProfile->hs_grad_year);
        $this->assertSame(['Pastoral Theology'], $person->recruitingProfile->majors_of_interest);
        $this->assertSame('pastor', $person->ministryProfile->primary_role);
        $this->assertTrue($person->churchAffiliations->first()->church->is($church));
        $spouseRelationship = $person->relationships->first() ?? $person->relatedRelationships->first();
        $this->assertSame('spouse', $spouseRelationship->type);
        $this->assertSame('7001', $person->externalReferences->first()->external_id);
        $this->assertSame('Legacy note body.', $person->notes()->first()->body);

        $this->assertDatabaseHas('external_references', [
            'referencable_type' => Church::class,
            'referencable_id' => $church->id,
            'source' => 'pipedrive',
            'external_id' => '9001',
        ]);
    }

    public function test_academic_profile_backfill_splits_student_status(): void
    {
        $person = Person::create([
            'first_name' => 'Sarah',
            'last_name' => 'Student',
            'has_providence_profile' => true,
            'relationship_status' => 'alumni',
            'pbc_grad_year' => 2024,
            'major_studied' => 'Missions',
            'completion_status' => 'graduated',
        ]);

        $this->runPhase1Backfill();

        $person->refresh()->load(['academicProfile']);

        $this->assertSame('alumni', $person->academicProfile->student_status);
        $this->assertSame(2024, $person->academicProfile->pbc_grad_year);
        $this->assertSame('graduated', $person->academicProfile->completion_status);
        $this->assertSame('alumni', $person->effectiveStudentStatus());
    }

    public function test_foundation_models_support_households_activities_notes_events_and_visibility(): void
    {
        $church = Church::create(['name' => 'Events Baptist Church']);
        $person = Person::create([
            'first_name' => 'Hidden',
            'last_name' => 'Child',
            'relationship_status' => 'never_attended',
            'visibility' => 'hidden',
            'is_minor' => true,
            'searchable' => false,
        ]);
        $household = Household::create([
            'name' => 'Example Household',
            'church_id' => $church->id,
            'address_city' => 'Knoxville',
            'address_state' => 'TN',
        ]);
        $household->members()->create([
            'person_id' => $person->id,
            'role' => 'child',
            'is_primary_contact' => false,
        ]);

        $activity = Activity::create([
            'type' => 'mailout',
            'category' => 'communication',
            'title' => 'Postcard sent',
            'occurred_at' => now(),
            'source' => 'manual',
            'score_weight' => 5,
            'score_category' => 'engagement',
        ]);
        $activity->targets()->create(['target_type' => Person::class, 'target_id' => $person->id, 'role' => 'recipient']);
        $activity->targets()->create(['target_type' => Church::class, 'target_id' => $church->id, 'role' => 'church']);
        $activity->targets()->create(['target_type' => Household::class, 'target_id' => $household->id, 'role' => 'household']);

        $person->notes()->create(['body' => 'Authored note.', 'format' => 'plain']);

        $event = Event::create([
            'name' => 'Youth Conference',
            'type' => 'conference',
            'starts_at' => now(),
            'source' => 'events_nwbbc',
        ]);
        EventAttendance::create([
            'event_id' => $event->id,
            'person_id' => $person->id,
            'church_id' => $church->id,
            'status' => 'attended',
            'role' => 'attendee',
            'source' => 'manual',
        ]);
        ExternalReference::create([
            'referencable_type' => $event::class,
            'referencable_id' => $event->id,
            'source' => 'events_nwbbc',
            'external_id' => 'event-1',
        ]);

        $this->assertFalse($person->refresh()->searchable);
        $this->assertTrue($person->is_minor);
        $this->assertSame('hidden', $person->visibility);
        $this->assertTrue($person->households->first()->is($household));
        $this->assertCount(3, $activity->targets);
        $this->assertSame('Authored note.', $person->notes()->first()->body);
        $this->assertTrue($event->attendances->first()->person->is($person));
        $this->assertTrue($church->eventAttendances->first()->event->is($event));
    }

    private function runPhase1Backfill(): void
    {
        Person::query()->each(function (Person $person) {
            $person->syncFoundationFromLegacy();

            if (filled($person->notes)) {
                $person->notes()->create(['body' => $person->notes, 'format' => 'plain']);
            }
        });

        Church::query()->whereNotNull('pipedrive_id')->each(function (Church $church) {
            DB::table('external_references')->insertOrIgnore([
                'referencable_type' => Church::class,
                'referencable_id' => $church->id,
                'source' => 'pipedrive',
                'external_id' => (string) $church->pipedrive_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }
}
