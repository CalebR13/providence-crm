<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MinistrySegmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_ministry_segment_can_filter_people_with_no_church(): void
    {
        $church = Church::create(['name' => 'Grace Baptist Church']);
        $withChurch = $this->ministryPerson('Hannah', 'Haschurch', $church);
        $noChurch = $this->ministryPerson('Noah', 'Nochurched');

        $this->actingAs(User::factory()->create())
            ->get(route('segments.ministry.index', ['church_status' => 'none']))
            ->assertOk()
            ->assertSee($noChurch->full_name)
            ->assertDontSee($withChurch->full_name);
    }

    public function test_ministry_segment_can_filter_people_with_any_church(): void
    {
        $church = Church::create(['name' => 'Anchor Baptist Church']);
        $withChurch = $this->ministryPerson('Hazel', 'Churchhome', $church);
        $noChurch = $this->ministryPerson('Nolan', 'Unchurched');

        $this->actingAs(User::factory()->create())
            ->get(route('segments.ministry.index', ['church_status' => 'has']))
            ->assertOk()
            ->assertSee($withChurch->full_name)
            ->assertDontSee($noChurch->full_name);
    }

    public function test_ministry_church_column_includes_the_senior_pastor(): void
    {
        $church = Church::create(['name' => 'Grace Baptist Church']);
        $pastor = Person::create([
            'first_name' => 'Samuel',
            'last_name' => 'Shepherd',
            'home_church_id' => $church->id,
        ]);
        $church->update(['senior_pastor_id' => $pastor->id]);
        $this->ministryPerson('Ministry', 'Contact', $church);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.ministry.index', ['columns' => ['name', 'home_church']]))
            ->assertOk()
            ->assertSee('class="text-slate-300">·</span>', false)
            ->assertSee('class="text-xs text-slate-500 hover:text-sky-700">'.$pastor->full_name.'</a>', false);
    }

    public function test_no_church_status_ignores_specific_ministry_church_ids(): void
    {
        $church = Church::create(['name' => 'Calvary Baptist Church']);
        $withChurch = $this->ministryPerson('Harper', 'Specificchurch', $church);
        $noChurch = $this->ministryPerson('Nathan', 'Nohomechurch');

        $this->actingAs(User::factory()->create())
            ->get(route('segments.ministry.index', [
                'church_status' => 'none',
                'home_church_ids' => [$church->id],
            ]))
            ->assertOk()
            ->assertSee($noChurch->full_name)
            ->assertDontSee($withChurch->full_name);
    }

    public function test_ministry_segment_can_filter_by_multiple_church_states(): void
    {
        $washingtonChurch = Church::create(['name' => 'Washington Ministry Church', 'address_state' => 'WA']);
        $oregonChurch = Church::create(['name' => 'Oregon Ministry Church', 'address_state' => 'OR']);
        $idahoChurch = Church::create(['name' => 'Idaho Ministry Church', 'address_state' => 'ID']);
        $washingtonPerson = $this->ministryPerson('Willa', 'Washington', $washingtonChurch);
        $oregonPerson = $this->ministryPerson('Opal', 'Oregon', $oregonChurch);
        $idahoPerson = $this->ministryPerson('Ida', 'Idaho', $idahoChurch);
        $idahoPerson->update(['address_state' => 'WA']);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('segments.ministry.index', ['states' => ['WA']]))
            ->assertOk()
            ->assertSee($washingtonPerson->full_name)
            ->assertDontSee($oregonPerson->full_name)
            ->assertDontSee($idahoPerson->full_name);

        $this->actingAs($user)
            ->get(route('segments.ministry.index', ['states' => ['WA', 'OR']]))
            ->assertOk()
            ->assertSee($washingtonPerson->full_name)
            ->assertSee($oregonPerson->full_name)
            ->assertDontSee($idahoPerson->full_name);
    }

    public function test_ministry_state_filter_only_offers_states_with_ministry_people(): void
    {
        $activeChurch = Church::create(['name' => 'Active State Church', 'address_state' => 'WA']);
        Church::create(['name' => 'No Ministry State Church', 'address_state' => 'NV']);
        $this->ministryPerson('Minnie', 'Stateoption', $activeChurch);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('segments.ministry.index', ['states' => ['WA']]))
            ->assertOk()
            ->assertSee('name="states[]"', false)
            ->assertSee('value="WA"', false)
            ->assertDontSee('value="NV"', false);

        $this->actingAs($user)
            ->get(route('segments.ministry.filters', ['states' => ['WA']]))
            ->assertOk()
            ->assertSee('name="states[]" value="WA" checked', false)
            ->assertDontSee('value="NV"', false);
    }

    public function test_ministry_church_options_only_show_churches_with_ministry_people(): void
    {
        $activeChurch = Church::create(['name' => 'Active Ministry Church']);
        $emptyChurch = Church::create(['name' => 'Empty Ministry Church']);
        $this->ministryPerson('Abel', 'Worker', $activeChurch);
        $this->ministryPerson('Baker', 'Pastor', $activeChurch);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.ministry.church-options', ['q' => 'Active']))
            ->assertOk()
            ->assertSee('Active Ministry Church')
            ->assertSee('2 ministry people')
            ->assertDontSee('value="'.$activeChurch->id.'" checked', false)
            ->assertDontSee('Empty Ministry Church');
    }

    public function test_ministry_church_options_wait_for_search_before_showing_results(): void
    {
        $church = Church::create(['name' => 'Deferred Ministry Church']);
        $this->ministryPerson('Deborah', 'Worker', $church);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.ministry.church-options'))
            ->assertOk()
            ->assertSee('Type at least 2 letters to search churches.')
            ->assertDontSee('Deferred Ministry Church');
    }

    public function test_selected_ministry_church_options_show_before_search(): void
    {
        $activeChurch = Church::create(['name' => 'Selected Ministry Church']);
        $this->ministryPerson('Selah', 'Worker', $activeChurch);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.ministry.church-options', ['home_church_ids' => [$activeChurch->id]]))
            ->assertOk()
            ->assertSee('Selected Ministry Church')
            ->assertSee('value="'.$activeChurch->id.'"', false)
            ->assertSee('checked', false);
    }

    public function test_legacy_missing_church_filter_maps_to_no_church_status(): void
    {
        $church = Church::create(['name' => 'Legacy Baptist Church']);
        $withChurch = $this->ministryPerson('Legacy', 'Haschurch', $church);
        $noChurch = $this->ministryPerson('Legacy', 'Nochurched');

        $this->actingAs(User::factory()->create())
            ->get(route('segments.ministry.index', ['missing_home_church' => 'yes']))
            ->assertOk()
            ->assertSee($noChurch->full_name)
            ->assertDontSee($withChurch->full_name);
    }

    private function ministryPerson(string $firstName, string $lastName, ?Church $church = null): Person
    {
        $person = Person::create([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'home_church_id' => $church?->id,
        ]);

        $person->ministryProfile()->create(['primary_role' => 'pastor']);

        return $person;
    }
}
