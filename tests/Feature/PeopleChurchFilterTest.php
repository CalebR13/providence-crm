<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PeopleChurchFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_church_options_wait_for_search_before_showing_results(): void
    {
        $church = Church::create(['name' => 'Deferred People Church']);
        $this->person('Della', 'Deferred', $church);

        $this->actingAs(User::factory()->create())
            ->get(route('people.church-options'))
            ->assertOk()
            ->assertSee('Type at least 2 letters to search churches.')
            ->assertDontSee('Deferred People Church');
    }

    public function test_people_church_options_search_churches_with_people(): void
    {
        $activeChurch = Church::create(['name' => 'Active People Church']);
        $emptyChurch = Church::create(['name' => 'Empty People Church']);
        $this->person('Abel', 'Worker', $activeChurch);
        $this->person('Baker', 'Worker', $activeChurch);

        $this->actingAs(User::factory()->create())
            ->get(route('people.church-options', ['q' => 'People']))
            ->assertOk()
            ->assertSee('Active People Church')
            ->assertSee('2 people')
            ->assertDontSee('value="'.$activeChurch->id.'" checked', false)
            ->assertDontSee('Empty People Church');
    }

    public function test_selected_people_church_options_show_before_search(): void
    {
        $church = Church::create(['name' => 'Selected People Church']);
        $this->person('Selah', 'Selected', $church);

        $this->actingAs(User::factory()->create())
            ->get(route('people.church-options', ['home_church_ids' => [$church->id]]))
            ->assertOk()
            ->assertSee('Selected People Church')
            ->assertSee('value="'.$church->id.'"', false)
            ->assertSee('checked', false);
    }

    public function test_people_can_filter_by_no_church_status(): void
    {
        $church = Church::create(['name' => 'Assigned People Church']);
        $withChurch = $this->person('Hannah', 'Haschurch', $church);
        $noChurch = $this->person('Noah', 'Nochurched');

        $this->actingAs(User::factory()->create())
            ->get(route('people.index', ['church_status' => 'none']))
            ->assertOk()
            ->assertSee($noChurch->full_name)
            ->assertDontSee($withChurch->full_name);
    }

    public function test_people_can_filter_by_has_church_status(): void
    {
        $church = Church::create(['name' => 'Assigned People Church']);
        $withChurch = $this->person('Hazel', 'Haschurch', $church);
        $noChurch = $this->person('Nolan', 'Nochurched');

        $this->actingAs(User::factory()->create())
            ->get(route('people.index', ['church_status' => 'has']))
            ->assertOk()
            ->assertSee($withChurch->full_name)
            ->assertDontSee($noChurch->full_name);
    }

    public function test_people_church_column_includes_the_senior_pastor(): void
    {
        $church = Church::create(['name' => 'Grace Baptist Church']);
        $pastor = $this->person('Samuel', 'Shepherd', $church);
        $church->update(['senior_pastor_id' => $pastor->id]);
        $this->person('Church', 'Member', $church);

        $this->actingAs(User::factory()->create())
            ->get(route('people.index', ['columns' => ['name', 'home_church']]))
            ->assertOk()
            ->assertSee('class="text-slate-300">·</span>', false)
            ->assertSee('class="text-xs text-slate-500 hover:text-sky-700">'.$pastor->full_name.'</a>', false);
    }

    public function test_no_church_status_ignores_specific_people_church_ids(): void
    {
        $church = Church::create(['name' => 'Specific People Church']);
        $withChurch = $this->person('Harper', 'Specificchurch', $church);
        $noChurch = $this->person('Nathan', 'Nohomechurch');

        $this->actingAs(User::factory()->create())
            ->get(route('people.index', [
                'church_status' => 'none',
                'home_church_ids' => [$church->id],
            ]))
            ->assertOk()
            ->assertSee($noChurch->full_name)
            ->assertDontSee($withChurch->full_name);
    }

    private function person(string $firstName, string $lastName, ?Church $church = null): Person
    {
        return Person::create([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'home_church_id' => $church?->id,
        ]);
    }
}
