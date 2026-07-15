<?php

namespace Tests\Feature;

use App\Exceptions\SeniorPastorAssignmentException;
use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use App\Services\SeniorPastorAssignmentService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChurchSeniorPastorLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_assignment_requires_the_person_home_church_and_is_one_to_one(): void
    {
        $church = Church::create(['name' => 'Grace Baptist Church']);
        $otherChurch = Church::create(['name' => 'Other Baptist Church']);
        $person = Person::create([
            'first_name' => 'Andrew',
            'last_name' => 'Pastor',
            'home_church_id' => $church->id,
        ]);

        $service = app(SeniorPastorAssignmentService::class);
        $service->assign($church, $person);

        $this->assertTrue($church->refresh()->seniorPastor->is($person));
        $this->assertTrue($person->refresh()->seniorPastorChurch->is($church));
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $person->id,
            'church_id' => $church->id,
            'role' => 'pastor',
            'is_current' => true,
        ]);

        $this->expectException(SeniorPastorAssignmentException::class);
        $service->assign($otherChurch, $person);
    }

    public function test_database_rejects_a_home_church_mismatch_even_without_the_service(): void
    {
        $church = Church::create(['name' => 'Grace Baptist Church']);
        $otherChurch = Church::create(['name' => 'Other Baptist Church']);
        $person = Person::create([
            'first_name' => 'Andrew',
            'last_name' => 'Pastor',
            'home_church_id' => $otherChurch->id,
        ]);

        $church->senior_pastor_id = $person->id;

        $this->expectException(QueryException::class);
        $church->save();
    }

    public function test_replacing_a_senior_pastor_ends_the_previous_pastor_affiliation(): void
    {
        $church = Church::create(['name' => 'Grace Baptist Church']);
        $previousPastor = Person::create([
            'first_name' => 'Andrew',
            'last_name' => 'Pastor',
            'home_church_id' => $church->id,
        ]);
        $newPastor = Person::create([
            'first_name' => 'Jonathan',
            'last_name' => 'Pastor',
            'home_church_id' => $church->id,
        ]);
        $service = app(SeniorPastorAssignmentService::class);

        $service->assign($church, $previousPastor);
        $service->assign($church, $newPastor);

        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $previousPastor->id,
            'church_id' => $church->id,
            'role' => 'pastor',
            'is_current' => false,
            'ended_at' => now()->toDateString(),
        ]);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $newPastor->id,
            'church_id' => $church->id,
            'role' => 'pastor',
            'is_current' => true,
        ]);
    }

    public function test_backfill_links_exact_normalized_names_and_is_idempotent(): void
    {
        $church = Church::create([
            'name' => 'Grace Baptist Church',
            'pastor' => 'Rev. Andrew Pastor',
        ]);
        $person = Person::create([
            'first_name' => 'Andrew',
            'last_name' => 'Pastor',
            'home_church_id' => $church->id,
        ]);
        $person->ministryProfile()->create(['primary_role' => 'pastor']);
        $person->syncChurchAffiliationFromLegacy('pastor');

        $this->artisan('churches:backfill-senior-pastors', ['--dry-run' => true])
            ->assertSuccessful();

        $this->assertDatabaseHas('churches', [
            'id' => $church->id,
            'senior_pastor_id' => null,
            'pastor' => 'Rev. Andrew Pastor',
        ]);

        $this->artisan('churches:backfill-senior-pastors', ['--apply' => true])
            ->assertSuccessful();

        $this->assertDatabaseHas('churches', [
            'id' => $church->id,
            'senior_pastor_id' => $person->id,
            'pastor' => null,
        ]);

        $this->artisan('churches:backfill-senior-pastors', ['--apply' => true])
            ->assertSuccessful();

        $this->assertSame(1, Church::query()->where('senior_pastor_id', $person->id)->count());
    }

    public function test_church_views_link_to_the_current_person_record_and_search_uses_current_name(): void
    {
        $church = Church::create(['name' => 'Grace Baptist Church']);
        $person = Person::create([
            'first_name' => 'Andrew',
            'last_name' => 'Pastor',
            'home_church_id' => $church->id,
        ]);
        app(SeniorPastorAssignmentService::class)->assign($church, $person);
        $user = User::factory()->create();

        $this->assertSame([$church->id], Church::query()->search('Andrew Pastor')->pluck('id')->all());

        $this->actingAs($user)
            ->get(route('churches.show', $church))
            ->assertOk()
            ->assertSee('Andrew Pastor')
            ->assertSee(route('people.drawer', $person), false);

        $person->update(['first_name' => 'Jonathan']);

        $this->assertSame([], Church::query()->search('Andrew Pastor')->pluck('id')->all());
        $this->assertSame([$church->id], Church::query()->search('Jonathan Pastor')->pluck('id')->all());
    }

    public function test_home_church_transfer_clears_the_old_senior_pastor_assignment(): void
    {
        $oldChurch = Church::create(['name' => 'Old Baptist Church']);
        $newChurch = Church::create(['name' => 'New Baptist Church']);
        $person = Person::create([
            'first_name' => 'Andrew',
            'last_name' => 'Pastor',
            'home_church_id' => $oldChurch->id,
        ]);
        app(SeniorPastorAssignmentService::class)->assign($oldChurch, $person);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'church']), [
                'home_church_id' => $newChurch->id,
                'affiliation_change_mode' => 'correction',
            ])
            ->assertOk();

        $this->assertDatabaseHas('people', ['id' => $person->id, 'home_church_id' => $newChurch->id]);
        $this->assertDatabaseHas('churches', ['id' => $oldChurch->id, 'senior_pastor_id' => null]);
    }
}
