<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use App\Support\GlobalSearch;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChurchSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_church_search_matches_name_and_city_terms_together(): void
    {
        $target = Church::create([
            'name' => 'Berean Baptist Church',
            'address_city' => 'Zion',
            'address_state' => 'IL',
        ]);

        Church::create([
            'name' => 'Berean Baptist Church',
            'address_city' => 'Springfield',
            'address_state' => 'MO',
        ]);

        $this->assertSame(
            [$target->id],
            Church::query()->search('Berean Zion')->pluck('id')->all()
        );
    }

    public function test_church_search_matches_city_and_state_with_comma(): void
    {
        $target = Church::create([
            'name' => 'Grace Baptist Church',
            'address_city' => 'Zion',
            'address_state' => 'IL',
        ]);

        Church::create([
            'name' => 'Zion Baptist Church',
            'address_city' => 'Cincinnati',
            'address_state' => 'OH',
        ]);

        $this->assertSame(
            [$target->id],
            Church::query()->search('zion, il')->pluck('id')->all()
        );
    }

    public function test_church_search_matches_name_and_city_without_comma(): void
    {
        $target = Church::create([
            'name' => 'Northwest Bible Baptist Church',
            'address_city' => 'Elgin',
            'address_state' => 'IL',
        ]);

        Church::create([
            'name' => 'Northwest Baptist Church',
            'address_city' => 'Houston',
            'address_state' => 'TX',
        ]);

        $this->assertSame(
            [$target->id],
            Church::query()->search('Northwest elgin')->pluck('id')->all()
        );
    }

    public function test_church_search_text_refreshes_when_location_changes(): void
    {
        $church = Church::create([
            'name' => 'Faith Baptist Church',
            'address_city' => 'Akron',
            'address_state' => 'OH',
        ]);

        $this->assertSame([$church->id], Church::query()->search('Faith Akron')->pluck('id')->all());

        $church->update(['address_city' => 'Canton']);

        $this->assertSame([], Church::query()->search('Faith Akron')->pluck('id')->all());
        $this->assertSame([$church->id], Church::query()->search('Faith Canton')->pluck('id')->all());
    }

    public function test_church_options_wait_for_search_text_before_showing_results(): void
    {
        Church::create(['name' => 'First Baptist Church']);

        $this->actingAs($this->churchViewer())
            ->get(route('search.churches.options', [
                'q' => '',
                'empty_label' => 'Unknown / No Church',
            ]))
            ->assertOk()
            ->assertSee('Type at least 2 letters to search churches.')
            ->assertDontSee('First Baptist Church')
            ->assertDontSee('Unknown / No Church');
    }

    public function test_church_options_do_not_match_street_address_only(): void
    {
        Church::create([
            'name' => 'Parker Memorial Baptist Church',
            'pastor' => 'Jim Green',
            'address_street' => '1902 East Cavanaugh Road',
            'address_city' => 'Lansing',
            'address_state' => 'MI',
        ]);

        $matchingPastor = Church::create([
            'name' => 'Heritage Baptist Church',
            'pastor' => 'Samuel Cavanaugh',
            'address_city' => 'Akron',
            'address_state' => 'OH',
        ]);

        $this->actingAs($this->churchViewer())
            ->get(route('search.churches.options', ['q' => 'cavanaugh']))
            ->assertOk()
            ->assertSee($matchingPastor->display_name)
            ->assertDontSee('Parker Memorial Baptist Church');
    }

    public function test_church_options_only_show_empty_option_when_church_is_selected(): void
    {
        $selectedChurch = Church::create(['name' => 'Selected Baptist Church']);
        Church::create(['name' => 'Heritage Baptist Church']);
        $user = $this->churchViewer();

        $this->actingAs($user)
            ->get(route('search.churches.options', [
                'q' => 'heritage',
                'selected' => '',
                'empty_label' => 'Unknown / No Church',
            ]))
            ->assertOk()
            ->assertSee('Heritage Baptist Church')
            ->assertDontSee('Unknown / No Church');

        $this->actingAs($user)
            ->get(route('search.churches.options', [
                'q' => 'heritage',
                'selected' => $selectedChurch->id,
                'empty_label' => 'Unknown / No Church',
            ]))
            ->assertOk()
            ->assertSee('Heritage Baptist Church')
            ->assertSee('Unknown / No Church');
    }

    public function test_global_search_keeps_combined_church_matches(): void
    {
        $church = Church::create([
            'name' => 'Berean Baptist Church',
            'address_city' => 'Zion',
            'address_state' => 'IL',
        ]);

        $results = app(GlobalSearch::class)->search('Berean Zion', 0, 5);

        $this->assertTrue($results->contains(fn (array $result) => $result['type'] === 'church' && $result['id'] === $church->id));
    }

    public function test_global_search_does_not_expose_recruited_church_for_people(): void
    {
        $currentChurch = Church::create(['name' => 'Current Baptist Church']);
        $recruitedChurch = Church::create(['name' => 'Hidden Recruited Baptist Church']);
        $person = Person::create([
            'first_name' => 'Searchable',
            'last_name' => 'Recruit',
            'home_church_id' => $currentChurch->id,
        ]);
        $person->recruitingProfile()->create(['recruited_church_id' => $recruitedChurch->id]);

        $this->assertFalse(
            app(GlobalSearch::class)
                ->search('Hidden Recruited', 5, 0)
                ->contains(fn (array $result) => $result['type'] === 'person' && $result['id'] === $person->id)
        );

        $personResult = app(GlobalSearch::class)
            ->search('Searchable Recruit', 5, 0)
            ->first(fn (array $result) => $result['type'] === 'person' && $result['id'] === $person->id);

        $this->assertNotNull($personResult);
        $this->assertStringContainsString('Current Baptist Church', $personResult['subtitle']);
        $this->assertStringNotContainsString('Hidden Recruited Baptist Church', $personResult['subtitle']);
    }

    private function churchViewer(): User
    {
        return User::factory()->withPermissions(PermissionCatalog::CHURCHES_VIEW)->create();
    }
}
