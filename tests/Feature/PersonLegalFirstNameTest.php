<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\User;
use App\Services\PersonDuplicateFinder;
use App\Support\PermissionCatalog;
use App\Support\GlobalSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PersonLegalFirstNameTest extends TestCase
{
    use RefreshDatabase;

    public function test_legal_first_name_is_kept_only_when_it_differs(): void
    {
        $person = Person::create(['first_name' => 'Max', 'last_name' => 'Prodehl', 'legal_first_name' => ' Raymond ']);

        $this->assertSame('Raymond', $person->fresh()->legal_first_name);
        $this->assertSame('Max Prodehl', $person->full_name);
        $this->assertSame('Raymond Prodehl', $person->legal_full_name);

        $person->update(['legal_first_name' => 'MAX']);
        $this->assertNull($person->fresh()->legal_first_name);
        $this->assertSame('Max Prodehl', $person->fresh()->legal_full_name);
    }

    public function test_staff_edit_the_legal_first_name_on_the_profile(): void
    {
        $person = Person::create(['first_name' => 'Max', 'last_name' => 'Prodehl']);

        $this->actingAs(User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create())
            ->patch(route('people.profile.fields.update', [$person, 'legal_first_name']), [
                'legal_first_name' => 'Raymond',
            ])
            ->assertOk()
            ->assertSee('Raymond');

        $this->assertSame('Raymond', $person->fresh()->legal_first_name);
    }

    public function test_search_matches_and_labels_the_legal_name(): void
    {
        $person = Person::create(['first_name' => 'Max', 'last_name' => 'Prodehl', 'legal_first_name' => 'Raymond']);
        Person::create(['first_name' => 'Ruth', 'last_name' => 'Prodehl']);

        $this->assertSame([$person->id], Person::query()->searchNameContact('Raymond')->pluck('id')->all());
        $this->assertSame([$person->id], Person::query()->searchNameContact('Raymond Prodehl')->pluck('id')->all());

        $result = app(GlobalSearch::class)
            ->search('Raymond Prodehl', 5, 0)
            ->first(fn (array $result) => $result['type'] === 'person' && $result['id'] === $person->id);

        $this->assertNotNull($result);
        $this->assertSame('Max Prodehl', $result['title']);
        $this->assertStringContainsString('Legal name: Raymond Prodehl', $result['subtitle']);
    }

    public function test_duplicate_probe_matches_either_first_name(): void
    {
        $person = Person::create([
            'first_name' => 'Max',
            'last_name' => 'Prodehl',
            'legal_first_name' => 'Raymond',
            'email' => 'max@example.test',
        ]);

        $probe = (new Person)->forceFill(['first_name' => 'Raymond', 'last_name' => 'Prodehl', 'email' => 'max@example.test']);
        $candidates = app(PersonDuplicateFinder::class)->candidatesFor($probe, 5);

        $this->assertSame([$person->id], $candidates->pluck('person.id')->all());
        $this->assertContains('name', collect($candidates->first()['signals'])->pluck('type')->all());
    }
}
