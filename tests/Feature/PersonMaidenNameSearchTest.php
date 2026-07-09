<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\User;
use App\Support\GlobalSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PersonMaidenNameSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_person_search_matches_maiden_name_variants(): void
    {
        $person = Person::create([
            'first_name' => 'Jane',
            'last_name' => 'Jones',
            'maiden_name' => 'Smith',
        ]);
        Person::create([
            'first_name' => 'Sarah',
            'last_name' => 'Jones',
        ]);

        $this->assertSame([$person->id], Person::query()->searchNameContact('Smith')->pluck('id')->all());
        $this->assertSame([$person->id], Person::query()->searchNameContact('Jane Smith')->pluck('id')->all());
        $this->assertSame([$person->id], Person::query()->searchNameContact('Smith, Jane')->pluck('id')->all());
    }

    public function test_global_search_matches_and_labels_maiden_name(): void
    {
        $person = Person::create([
            'first_name' => 'Jane',
            'last_name' => 'Jones',
            'maiden_name' => 'Smith',
        ]);

        $result = app(GlobalSearch::class)
            ->search('Jane Smith', 5, 0)
            ->first(fn (array $result) => $result['type'] === 'person' && $result['id'] === $person->id);

        $this->assertNotNull($result);
        $this->assertSame('Jane Jones', $result['title']);
        $this->assertStringContainsString('Maiden name: Smith', $result['subtitle']);
        $this->assertSame('Matched on maiden full name', $result['match_context']);
    }

    public function test_person_options_match_and_show_maiden_name(): void
    {
        $person = Person::create([
            'first_name' => 'Jane',
            'last_name' => 'Jones',
            'maiden_name' => 'Smith',
        ]);
        Person::create([
            'first_name' => 'Sarah',
            'last_name' => 'Jones',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('search.people.options', ['q' => 'Smith']))
            ->assertOk()
            ->assertSee($person->full_name)
            ->assertSee('Maiden name: Smith')
            ->assertDontSee('Sarah Jones');
    }
}
