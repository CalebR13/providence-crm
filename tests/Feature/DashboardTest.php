<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\User;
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
            'last_activity_date' => now()->subDays(45)->toDateString(),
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

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Recently added people')
            ->assertDontSee('Needs Attention');
    }

    protected function recruitingUser(array $attributes = []): User
    {
        Role::findOrCreate('recruiting');

        $user = User::factory()->create($attributes);
        $user->assignRole('recruiting');

        return $user;
    }
}
