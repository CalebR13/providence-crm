<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use App\Services\PersonActivityProjection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_recruiting_segment_can_filter_profiles_with_missing_stage(): void
    {
        $missingStage = $this->prospect('Missing', 'Stage');
        $aware = $this->prospect('Aware', 'Stage');

        DB::table('recruiting_profiles')
            ->where('person_id', $missingStage->id)
            ->update(['engagement_stage' => null]);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['interest_levels' => ['__missing_stage']]))
            ->assertOk()
            ->assertSee('No Stage')
            ->assertSee('No stage')
            ->assertSee($missingStage->full_name)
            ->assertDontSee($aware->full_name);

        $this->actingAs(User::factory()->create())
            ->get(route('people.show', $missingStage))
            ->assertOk()
            ->assertSee('Stage')
            ->assertSee('No Stage');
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

    public function test_recruiting_segment_sorts_by_last_communication_date_with_nulls_by_direction(): void
    {
        $never = $this->prospect('Never', 'Contacted');
        $old = $this->prospect('Old', 'Communication');
        $recent = $this->prospect('Recent', 'Communication');
        $visitOnly = $this->prospect('Visit', 'Only');

        $this->activity($old, 'call', 'communication', now()->subDays(40));
        $this->activity($recent, 'text_sms', 'communication', now()->subDays(2));
        $this->activity($visitOnly, 'campus_visit', 'visit', now()->subDay());

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['sort' => 'last_communication', 'direction' => 'asc', 'columns' => ['name', 'last_communication']]))
            ->assertOk()
            ->assertSee('Last Comms')
            ->assertSee('Never')
            ->assertSee('Call')
            ->assertSee('Text Sms')
            ->assertSeeInOrder([
                $never->full_name,
                $visitOnly->full_name,
                $old->full_name,
                $recent->full_name,
            ]);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['sort' => 'last_communication', 'direction' => 'desc', 'columns' => ['name', 'last_communication']]))
            ->assertOk()
            ->assertSeeInOrder([
                $recent->full_name,
                $old->full_name,
                $never->full_name,
                $visitOnly->full_name,
            ]);
    }

    public function test_recruiting_segment_shows_recent_last_communication_relative_dates(): void
    {
        $today = $this->prospect('Today', 'Communication');
        $yesterday = $this->prospect('Yesterday', 'Communication');

        $this->activity($today, 'email', 'communication', now()->setTime(9, 0));
        $this->activity($yesterday, 'call', 'communication', now()->subDay()->setTime(9, 0));

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['columns' => ['name', 'last_communication']]))
            ->assertOk()
            ->assertSee('Today')
            ->assertSee('Yesterday');
    }

    public function test_recruiting_system_views_are_limited_to_all_and_my_prospects(): void
    {
        $user = User::factory()->create();

        $myProspectsUrl = route('recruiting.index', [
            'recruiter_ids' => [$user->id],
            'interest_levels' => ['Aware', 'Engaged', 'Committed', 'Applied'],
            'columns' => ['name', 'stage', 'recruiter', 'last_communication', 'age', 'hs_grad_year', 'home_church', 'origin', 'majors', 'phone', 'email'],
            'sort' => 'last_communication',
            'direction' => 'asc',
        ]);

        $response = $this->actingAs($user)
            ->get(route('recruiting.index'))
            ->assertOk()
            ->assertSee('All Prospects')
            ->assertSee('My Prospects')
            ->assertSee($myProspectsUrl);

        $systemViews = $this->sectionBetween($response->getContent(), 'System views', 'My views');

        $this->assertStringContainsString('All Prospects', $systemViews);
        $this->assertStringContainsString('My Prospects', $systemViews);
        $this->assertStringContainsString(e($myProspectsUrl), $systemViews);
        $this->assertStringNotContainsString('>Not Interested</a>', $systemViews);
        $this->assertStringNotContainsString('>Aware</a>', $systemViews);
        $this->assertStringNotContainsString('>Engaged</a>', $systemViews);
        $this->assertStringNotContainsString('>Committed</a>', $systemViews);
        $this->assertStringNotContainsString('>Applied</a>', $systemViews);
    }

    public function test_recruiting_default_columns_follow_requested_order(): void
    {
        $this->prospect('Column', 'Order');

        $response = $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index'))
            ->assertOk();

        $thead = $this->sectionBetween($response->getContent(), '<thead>', '</thead>');

        $this->assertStringOrder($thead, ['Name', 'Stage', 'Recruiter', 'Last Comms', 'Age', 'HS Grad', 'Church']);
        $this->assertStringNotContainsString('Profiles', $thead);
    }

    public function test_recruiting_church_column_includes_the_senior_pastor(): void
    {
        $church = Church::create(['name' => 'Grace Baptist Church']);
        $pastor = Person::create([
            'first_name' => 'Samuel',
            'last_name' => 'Shepherd',
            'home_church_id' => $church->id,
        ]);
        $church->update(['senior_pastor_id' => $pastor->id]);
        $this->prospect('Church', 'Prospect', $church);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['columns' => ['name', 'home_church']]))
            ->assertOk();

        $tbody = $this->sectionBetween($response->getContent(), '<tbody id="recruiting-rows">', '</tbody>');

        $this->assertStringContainsString($church->shortened_name, $tbody);
        $this->assertStringContainsString('class="text-slate-300">·</span>', $tbody);
        $this->assertStringContainsString('class="text-xs text-slate-500 hover:text-sky-700">'.$pastor->full_name.'</a>', $tbody);
    }

    public function test_recruiting_segment_can_show_academic_and_ministry_profile_pills(): void
    {
        $person = $this->prospect('Profile', 'Visible');
        $person->ministryProfile()->create(['primary_role' => 'pastor']);
        $person->academicProfile()->create(['student_status' => 'current_student', 'pbc_grad_year' => 2028]);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['columns' => ['name', 'profiles']]))
            ->assertOk()
            ->assertSee('Profiles');

        $tbody = $this->sectionBetween($response->getContent(), '<tbody id="recruiting-rows">', '</tbody>');

        $this->assertStringContainsString('Ministry', $tbody);
        $this->assertStringContainsString('Pastor', $tbody);
        $this->assertStringContainsString('Academic', $tbody);
        $this->assertStringContainsString('Enrolled', $tbody);
        $this->assertStringNotContainsString('Recruiting', $tbody);
    }

    public function test_recruiting_segment_sorts_by_academic_and_ministry_profiles(): void
    {
        $none = $this->prospect('No', 'Profiles');
        $ministry = $this->prospect('Ministry', 'Only');
        $both = $this->prospect('Both', 'Profiles');
        $academic = $this->prospect('Academic', 'Only');

        $ministry->ministryProfile()->create(['primary_role' => 'pastor']);
        $both->ministryProfile()->create(['primary_role' => 'missionary']);
        $both->academicProfile()->create(['student_status' => 'alumni', 'pbc_grad_year' => 2020]);
        $academic->academicProfile()->create(['student_status' => 'current_student', 'pbc_grad_year' => 2028]);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['sort' => 'profiles', 'direction' => 'asc', 'columns' => ['name', 'profiles']]))
            ->assertOk()
            ->assertSeeInOrder([
                $none->full_name,
                $ministry->full_name,
                $both->full_name,
                $academic->full_name,
            ]);
    }

    public function test_recruiting_segment_shows_last_engagement_projection(): void
    {
        $person = $this->prospect('Activity', 'Tooltip');
        $activityAt = now()->subYear();

        $this->activity($person, 'campus_visit', 'visit', $activityAt);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['columns' => ['name', 'last_engagement_at']]))
            ->assertOk()
            ->assertSee($activityAt->format('M j, Y'))
            ->assertDontSee(now()->format('M j, Y'));
    }

    public function test_recruiting_segment_sorts_by_last_engagement_projection(): void
    {
        $never = $this->prospect('Never', 'Activity');
        $old = $this->prospect('Old', 'Activity');
        $recent = $this->prospect('Recent', 'Activity');

        $this->activity($old, 'meeting', 'visit', now()->subDays(20));
        $this->activity($recent, 'call', 'communication', now()->subDay());

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['sort' => 'last_engagement_at', 'direction' => 'asc', 'columns' => ['name', 'last_engagement_at']]))
            ->assertOk()
            ->assertSeeInOrder([
                $never->full_name,
                $old->full_name,
                $recent->full_name,
            ]);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['sort' => 'last_engagement_at', 'direction' => 'desc', 'columns' => ['name', 'last_engagement_at']]))
            ->assertOk()
            ->assertSeeInOrder([
                $recent->full_name,
                $old->full_name,
                $never->full_name,
            ]);
    }

    public function test_recruiting_segment_filters_by_communication_status(): void
    {
        $never = $this->prospect('No', 'Comms');
        $stale = $this->prospect('Stale', 'Comms');
        $recent = $this->prospect('Fresh', 'Comms');
        $visitOnly = $this->prospect('Visitonly', 'Comms');

        $this->activity($stale, 'email', 'communication', now()->subDays(31));
        $this->activity($recent, 'call', 'communication', now()->subDays(3));
        $this->activity($visitOnly, 'meeting', 'visit', now()->subDays(40));

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['communication_status' => 'has']))
            ->assertOk()
            ->assertSee($stale->full_name)
            ->assertSee($recent->full_name)
            ->assertDontSee($never->full_name)
            ->assertDontSee($visitOnly->full_name);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['communication_status' => 'never']))
            ->assertOk()
            ->assertSee($never->full_name)
            ->assertSee($visitOnly->full_name)
            ->assertDontSee($stale->full_name)
            ->assertDontSee($recent->full_name);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['communication_status' => 'stale_30']))
            ->assertOk()
            ->assertSee($never->full_name)
            ->assertSee($stale->full_name)
            ->assertSee($visitOnly->full_name)
            ->assertDontSee($recent->full_name);
    }

    private function prospect(string $firstName, string $lastName, ?Church $church = null, array $profile = []): Person
    {
        $person = Person::create([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'home_church_id' => $church?->id,
        ]);

        $person->recruitingProfile()->create(array_merge(['engagement_stage' => 'aware'], $profile));

        return $person;
    }

    private function activity(Person $person, string $type, string $category, mixed $occurredAt): Activity
    {
        $activity = Activity::create([
            'type' => $type,
            'category' => $category,
            'title' => str($type)->replace('_', ' ')->title()->toString(),
            'occurred_at' => $occurredAt,
            'source' => 'manual',
        ]);

        $activity->targets()->create([
            'target_type' => Person::class,
            'target_id' => $person->id,
            'role' => 'person',
        ]);
        app(PersonActivityProjection::class)->touchForActivity($activity);

        return $activity;
    }

    private function sectionBetween(string $content, string $start, string $end): string
    {
        $startPosition = strpos($content, $start);
        $this->assertNotFalse($startPosition, 'Start marker was not found.');

        $endPosition = strpos($content, $end, $startPosition);
        $this->assertNotFalse($endPosition, 'End marker was not found.');

        return substr($content, $startPosition, $endPosition - $startPosition);
    }

    private function assertStringOrder(string $content, array $values): void
    {
        $lastPosition = -1;

        foreach ($values as $value) {
            $position = strpos($content, $value);

            $this->assertNotFalse($position, 'Expected to find '.$value.'.');
            $this->assertGreaterThan($lastPosition, $position, $value.' was not in the expected order.');

            $lastPosition = $position;
        }
    }
}
