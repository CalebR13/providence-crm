<?php

namespace Tests\Feature\Admin;

use App\Models\Activity;
use App\Models\ActivityType;
use App\Models\Person;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ActivityTypeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_user_cannot_access_activity_type_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('admin.settings.activity-types.index'))
            ->assertForbidden();
    }

    public function test_system_admin_can_view_activity_types_with_record_counts(): void
    {
        $admin = $this->systemAdmin();
        $activityType = ActivityType::create([
            'name' => 'Prayer Call',
            'slug' => 'prayer_call',
            'description' => 'Phone call to pray with a pastor.',
            'category' => 'communication',
            'status' => ActivityType::STATUS_ACTIVE,
        ]);

        $this->activity(['type' => $activityType->slug, 'category' => $activityType->category]);

        $this->actingAs($admin)
            ->get(route('admin.settings.activity-types.index'))
            ->assertOk()
            ->assertSee('Prayer Call')
            ->assertSee('Phone call to pray with a pastor.')
            ->assertSee('1 record');
    }

    public function test_activity_type_settings_default_to_active_types(): void
    {
        $admin = $this->systemAdmin();
        ActivityType::create([
            'name' => 'Visible Type',
            'slug' => 'visible_type',
            'category' => 'activity',
            'status' => ActivityType::STATUS_ACTIVE,
        ]);
        ActivityType::create([
            'name' => 'Inactive Type',
            'slug' => 'inactive_type',
            'category' => 'activity',
            'status' => ActivityType::STATUS_INACTIVE,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.settings.activity-types.index'))
            ->assertOk()
            ->assertSee('Visible Type')
            ->assertDontSee('Inactive Type')
            ->assertSee('value="active"', false)
            ->assertSee('aria-pressed="true"', false);
    }

    public function test_activity_type_settings_groups_types_by_category(): void
    {
        $admin = $this->systemAdmin();
        ActivityType::create([
            'name' => 'Comms Type',
            'slug' => 'comms_type',
            'category' => 'communication',
            'status' => ActivityType::STATUS_ACTIVE,
        ]);
        ActivityType::create([
            'name' => 'Visit Type',
            'slug' => 'visit_type',
            'category' => 'visit',
            'status' => ActivityType::STATUS_ACTIVE,
        ]);
        ActivityType::create([
            'name' => 'Outreach Type',
            'slug' => 'outreach_type',
            'category' => 'outreach',
            'status' => ActivityType::STATUS_ACTIVE,
        ]);
        ActivityType::create([
            'name' => 'Generic Type',
            'slug' => 'generic_type',
            'category' => 'activity',
            'status' => ActivityType::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.settings.activity-types.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'Communication',
                'Comms Type',
                'Visit',
                'Visit Type',
                'Outreach',
                'Outreach Type',
                'Generic Type',
            ]);
    }

    public function test_system_admin_can_create_activity_type(): void
    {
        $admin = $this->systemAdmin();

        $this->actingAs($admin)
            ->post(route('admin.settings.activity-types.store'), [
                'name' => 'Coffee Meeting',
                'slug' => 'coffee_meeting',
                'description' => 'Informal recruiting meeting.',
                'category' => 'visit',
                'status' => ActivityType::STATUS_ACTIVE,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('activity_types', [
            'name' => 'Coffee Meeting',
            'slug' => 'coffee_meeting',
            'description' => 'Informal recruiting meeting.',
            'category' => 'visit',
            'status' => ActivityType::STATUS_ACTIVE,
        ]);
    }

    public function test_system_admin_can_update_activity_type_without_changing_slug(): void
    {
        $admin = $this->systemAdmin();
        $activityType = ActivityType::create([
            'name' => 'Old Name',
            'slug' => 'fixed_slug',
            'category' => 'activity',
            'status' => ActivityType::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.settings.activity-types.update', $activityType), [
                'name' => 'New Name',
                'description' => 'Updated description.',
                'category' => 'outreach',
                'status' => ActivityType::STATUS_INACTIVE,
            ])
            ->assertRedirect();

        $activityType->refresh();

        $this->assertSame('New Name', $activityType->name);
        $this->assertSame('Updated description.', $activityType->description);
        $this->assertSame('outreach', $activityType->category);
        $this->assertSame(ActivityType::STATUS_INACTIVE, $activityType->status);
        $this->assertSame('fixed_slug', $activityType->slug);
    }

    public function test_system_admin_can_mark_activity_type_inactive_and_active(): void
    {
        $admin = $this->systemAdmin();
        $activityType = ActivityType::create([
            'name' => 'Legacy Outreach',
            'slug' => 'legacy_outreach',
            'category' => 'outreach',
            'status' => ActivityType::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.settings.activity-types.status.update', $activityType), [
                'status' => ActivityType::STATUS_INACTIVE,
            ])
            ->assertRedirect();

        $this->assertSame(ActivityType::STATUS_INACTIVE, $activityType->fresh()->status);

        $this->actingAs($admin)
            ->patch(route('admin.settings.activity-types.status.update', $activityType), [
                'status' => ActivityType::STATUS_ACTIVE,
            ])
            ->assertRedirect();

        $this->assertSame(ActivityType::STATUS_ACTIVE, $activityType->fresh()->status);
    }

    public function test_htmx_activity_type_update_returns_refreshed_row(): void
    {
        $admin = $this->systemAdmin();
        $activityType = ActivityType::create([
            'name' => 'Old Htmx Type',
            'slug' => 'old_htmx_type',
            'category' => 'activity',
            'status' => ActivityType::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin)
            ->withHeader('HX-Request', 'true')
            ->patch(route('admin.settings.activity-types.update', $activityType), [
                'name' => 'New Htmx Type',
                'description' => 'New htmx description.',
                'category' => 'communication',
                'status' => ActivityType::STATUS_INACTIVE,
            ])
            ->assertOk()
            ->assertSee('id="activity-type-row-'.$activityType->id.'"', false)
            ->assertSee('id="record-drawer" hx-swap-oob="innerHTML"', false)
            ->assertSee('New Htmx Type')
            ->assertSee('New htmx description.')
            ->assertDontSee('name="name"', false);
    }

    public function test_system_admin_can_delete_unused_activity_types_only(): void
    {
        $admin = $this->systemAdmin();
        $usedType = ActivityType::create([
            'name' => 'Used Type',
            'slug' => 'used_type',
            'category' => 'activity',
            'status' => ActivityType::STATUS_ACTIVE,
        ]);
        $unusedType = ActivityType::create([
            'name' => 'Unused Type',
            'slug' => 'unused_type',
            'category' => 'activity',
            'status' => ActivityType::STATUS_ACTIVE,
        ]);

        $this->activity(['type' => $usedType->slug]);

        $this->actingAs($admin)
            ->delete(route('admin.settings.activity-types.destroy', $usedType))
            ->assertSessionHasErrors('activity_type');

        $this->assertDatabaseHas('activity_types', ['id' => $usedType->id]);

        $this->actingAs($admin)
            ->delete(route('admin.settings.activity-types.destroy', $unusedType))
            ->assertRedirect();

        $this->assertDatabaseMissing('activity_types', ['id' => $unusedType->id]);
    }

    public function test_activity_create_form_hides_inactive_activity_types(): void
    {
        $user = User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create();
        ActivityType::create([
            'name' => 'Visible Activity Type',
            'slug' => 'visible_activity_type',
            'category' => 'activity',
            'status' => ActivityType::STATUS_ACTIVE,
        ]);
        ActivityType::create([
            'name' => 'Hidden Activity Type',
            'slug' => 'hidden_activity_type',
            'category' => 'activity',
            'status' => ActivityType::STATUS_INACTIVE,
        ]);

        $this->actingAs($user)
            ->get(route('activities.create'))
            ->assertOk()
            ->assertSee('Visible Activity Type')
            ->assertDontSee('Hidden Activity Type');
    }

    public function test_activity_category_comes_from_configured_activity_type(): void
    {
        $user = User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create();
        $person = Person::create([
            'first_name' => 'Configured',
            'last_name' => 'Prospect',
            'profile_selection' => 'none',
        ]);
        ActivityType::create([
            'name' => 'Custom Visit',
            'slug' => 'custom_visit',
            'category' => 'visit',
            'status' => ActivityType::STATUS_ACTIVE,
        ]);

        $this->actingAs($user)
            ->post(route('activities.store'), [
                'person_id' => $person->id,
                'title' => 'Configured Type Activity',
                'type' => 'custom_visit',
                'occurred_at' => now()->format('Y-m-d H:i:s'),
                'body' => null,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('activities', [
            'title' => 'Configured Type Activity',
            'type' => 'custom_visit',
            'category' => 'visit',
        ]);
    }

    private function systemAdmin(): User
    {
        Role::findOrCreate('system_admin');

        $admin = User::factory()->withPermissions(PermissionCatalog::ACTIVITY_TYPES_MANAGE)->create();
        $admin->assignRole('system_admin');

        return $admin;
    }

    private function activity(array $attributes = []): Activity
    {
        return Activity::create(array_merge([
            'title' => 'Test Activity',
            'type' => 'activity',
            'category' => 'activity',
            'occurred_at' => now(),
            'source' => 'manual',
            'decays' => false,
        ], $attributes));
    }
}
