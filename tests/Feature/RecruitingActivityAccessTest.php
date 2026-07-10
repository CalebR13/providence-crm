<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Person;
use App\Models\SegmentScope;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecruitingActivityAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_index_and_show_hide_inaccessible_person_targets(): void
    {
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::MINISTRY]);

        $visiblePerson = Person::create(['first_name' => 'Visible', 'last_name' => 'Minister']);
        $visiblePerson->ministryProfile()->create(['primary_role' => 'pastor']);

        $hiddenPerson = Person::create(['first_name' => 'Hidden', 'last_name' => 'Student']);
        $hiddenPerson->academicProfile()->create(['student_status' => 'current_student']);

        $visibleActivity = Activity::create([
            'type' => 'meeting',
            'category' => 'visit',
            'title' => 'Visible meeting',
            'body' => 'Visible notes',
            'occurred_at' => now(),
            'created_by' => $user->id,
            'source' => 'manual',
        ]);
        $visibleActivity->targets()->create([
            'target_type' => Person::class,
            'target_id' => $visiblePerson->id,
            'role' => 'person',
        ]);

        $hiddenActivity = Activity::create([
            'type' => 'meeting',
            'category' => 'visit',
            'title' => 'Hidden meeting',
            'body' => 'Hidden notes',
            'occurred_at' => now(),
            'created_by' => $user->id,
            'source' => 'manual',
        ]);
        $hiddenActivity->targets()->create([
            'target_type' => Person::class,
            'target_id' => $hiddenPerson->id,
            'role' => 'person',
        ]);

        $this->actingAs($user)
            ->get(route('activities.index'))
            ->assertOk()
            ->assertSee('Visible meeting')
            ->assertSee('Visible Minister')
            ->assertDontSee('Hidden meeting')
            ->assertDontSee('Hidden Student')
            ->assertDontSee('Hidden notes');

        $this->actingAs($user)
            ->get(route('activities.show', $hiddenActivity))
            ->assertNotFound();
    }
}
