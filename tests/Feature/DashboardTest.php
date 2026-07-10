<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Person;
use App\Models\SegmentScope;
use App\Models\User;
use App\Services\PersonActivityProjection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_recruiting_role_sees_recruiting_dashboard(): void
    {
        $recruiter = $this->recruitingUser(['name' => 'Ruth Recruiter']);

        $assigned = Person::create([
            'first_name' => 'Assigned',
            'last_name' => 'Prospect',
            'last_contacted_at' => now()->subDays(45),
        ]);
        $assigned->recruitingProfile()->create([
            'engagement_stage' => 'committed',
            'recruiter_id' => $recruiter->id,
        ]);

        $unassigned = Person::create(['first_name' => 'Unassigned', 'last_name' => 'Prospect']);
        $unassigned->recruitingProfile()->create(['engagement_stage' => 'aware']);

        $inactive = Person::create(['first_name' => 'Inactive', 'last_name' => 'Prospect']);
        $inactive->recruitingProfile()->create([
            'engagement_stage' => 'engaged',
            'recruiter_id' => $recruiter->id,
            'inactive_at' => now(),
            'inactive_reason' => 'no_response',
        ]);

        $assignedToMeUrl = route('recruiting.index', ['recruiter_ids' => [$recruiter->id]]);

        $this->actingAs($recruiter)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Recruiting Desk')
            ->assertSee('Needs Attention')
            ->assertSee('Assigned Prospect')
            ->assertSee('Unassigned Prospect')
            ->assertDontSee('Inactive Prospect')
            ->assertSee($assignedToMeUrl, false);
    }

    public function test_non_recruiting_user_keeps_general_dashboard(): void
    {
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::MINISTRY]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Recently added people')
            ->assertDontSee('Needs Attention');
    }

    public function test_recruiting_dashboard_quiet_uses_communication_activity(): void
    {
        $recruiter = $this->recruitingUser();

        $neverContacted = $this->assignedRecruit($recruiter, [
            'first_name' => 'Never',
            'last_name' => 'Contacted',
        ]);
        $this->activityFor($neverContacted, 'note', 'general', now());

        $staleCommunication = $this->assignedRecruit($recruiter, [
            'first_name' => 'Stale',
            'last_name' => 'Communication',
        ]);
        $this->activityFor($staleCommunication, 'email', 'communication', now()->subDays(45));

        $freshCommunication = $this->assignedRecruit($recruiter, [
            'first_name' => 'Fresh',
            'last_name' => 'Communication',
        ]);
        $this->activityFor($freshCommunication, 'email', 'communication', now()->subDays(5));

        $this->actingAs($recruiter)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats) => $stats['quiet_mine'] === 2 && $stats['attention_quiet'] === 2)
            ->assertViewHas('attentionRecruits', fn ($recruits) => $recruits->pluck('id')->doesntContain($freshCommunication->id))
            ->assertSee('communication_status=stale_30', false)
            ->assertSee('sort=last_communication', false)
            ->assertSee('direction=asc', false)
            ->assertSee('Never contacted')
            ->assertSee('Quiet since');
    }

    protected function recruitingUser(array $attributes = []): User
    {
        Role::findOrCreate('recruiting');

        $user = User::factory()->create($attributes);
        $user->assignRole('recruiting');

        return $user;
    }

    protected function assignedRecruit(User $recruiter, array $attributes = []): Person
    {
        $person = Person::create(array_merge([
            'first_name' => 'Assigned',
            'last_name' => 'Recruit',
            'email' => fake()->unique()->safeEmail(),
            'phone' => '555-0100',
        ], $attributes));

        $person->recruitingProfile()->create([
            'engagement_stage' => 'aware',
            'recruiter_id' => $recruiter->id,
        ]);

        return $person;
    }

    protected function activityFor(Person $person, string $type, string $category, mixed $occurredAt): Activity
    {
        $activity = Activity::create([
            'type' => $type,
            'category' => $category,
            'title' => str($type)->replace('_', ' ')->title(),
            'occurred_at' => $occurredAt,
        ]);

        $activity->targets()->create([
            'target_type' => Person::class,
            'target_id' => $person->id,
            'role' => 'person',
        ]);
        app(PersonActivityProjection::class)->touchForActivity($activity);

        return $activity;
    }
}
