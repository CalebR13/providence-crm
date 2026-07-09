<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecruitingSegmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_recruiting_segment_can_filter_prospects_with_no_church(): void
    {
        $church = Church::create(['name' => 'Grace Baptist Church']);
        $withChurch = $this->prospect('Hannah', 'Haschurch', $church);
        $noChurch = $this->prospect('Noah', 'Nochurched');

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['church_status' => 'none']))
            ->assertOk()
            ->assertSee($noChurch->full_name)
            ->assertDontSee($withChurch->full_name);
    }

    public function test_recruiting_segment_can_filter_prospects_with_any_church(): void
    {
        $church = Church::create(['name' => 'Anchor Baptist Church']);
        $withChurch = $this->prospect('Hazel', 'Churchhome', $church);
        $noChurch = $this->prospect('Nolan', 'Unchurched');

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['church_status' => 'has']))
            ->assertOk()
            ->assertSee($withChurch->full_name)
            ->assertDontSee($noChurch->full_name);
    }

    public function test_no_church_status_ignores_specific_church_ids(): void
    {
        $church = Church::create(['name' => 'Calvary Baptist Church']);
        $withChurch = $this->prospect('Harper', 'Specificchurch', $church);
        $noChurch = $this->prospect('Nathan', 'Nohomechurch');

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', [
                'church_status' => 'none',
                'home_church_ids' => [$church->id],
            ]))
            ->assertOk()
            ->assertSee($noChurch->full_name)
            ->assertDontSee($withChurch->full_name);
    }

    private function prospect(string $firstName, string $lastName, ?Church $church = null): Person
    {
        $person = Person::create([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'home_church_id' => $church?->id,
        ]);

        $person->recruitingProfile()->create(['engagement_stage' => 'aware']);

        return $person;
    }
}
