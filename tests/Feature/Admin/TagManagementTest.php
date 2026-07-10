<?php

namespace Tests\Feature\Admin;

use App\Models\Person;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TagManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_user_cannot_access_tag_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('admin.settings.tags.index'))
            ->assertForbidden();
    }

    public function test_system_admin_can_view_tags_with_record_counts(): void
    {
        $admin = $this->systemAdmin();
        $person = $this->person();
        $tag = Tag::create([
            'name' => 'College Recruiting',
            'description' => 'Used for college recruiting follow-up.',
            'slug' => 'college-recruiting',
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $person->tags()->attach($tag);

        $this->actingAs($admin)
            ->get(route('admin.settings.tags.index'))
            ->assertOk()
            ->assertSee('College Recruiting')
            ->assertSee('Used for college recruiting follow-up.')
            ->assertSee('1 record');
    }

    public function test_tag_settings_default_to_active_tags(): void
    {
        $admin = $this->systemAdmin();
        Tag::create([
            'name' => 'Visible Tag',
            'slug' => 'visible-tag',
            'status' => Tag::STATUS_ACTIVE,
        ]);
        Tag::create([
            'name' => 'Inactive Tag',
            'slug' => 'inactive-tag',
            'status' => Tag::STATUS_INACTIVE,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.settings.tags.index'))
            ->assertOk()
            ->assertSee('Visible Tag')
            ->assertDontSee('Inactive Tag')
            ->assertSee('value="active"', false)
            ->assertSee('aria-pressed="true"', false)
            ->assertDontSee('Clear');
    }

    public function test_tag_settings_can_explicitly_show_all_statuses(): void
    {
        $admin = $this->systemAdmin();
        Tag::create([
            'name' => 'Visible Tag',
            'slug' => 'visible-tag',
            'status' => Tag::STATUS_ACTIVE,
        ]);
        Tag::create([
            'name' => 'Inactive Tag',
            'slug' => 'inactive-tag',
            'status' => Tag::STATUS_INACTIVE,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.settings.tags.index', ['status' => '']))
            ->assertOk()
            ->assertSee('Visible Tag')
            ->assertSee('Inactive Tag')
            ->assertSee('Clear');
    }

    public function test_tag_settings_show_clear_when_search_filter_is_active(): void
    {
        $admin = $this->systemAdmin();
        Tag::create([
            'name' => 'Searchable Tag',
            'slug' => 'searchable-tag',
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.settings.tags.index', ['search' => 'Searchable']))
            ->assertOk()
            ->assertSee('Searchable Tag')
            ->assertSee('Clear');
    }

    public function test_system_admin_can_create_tag(): void
    {
        $admin = $this->systemAdmin();

        $this->actingAs($admin)
            ->post(route('admin.settings.tags.store'), [
                'name' => 'Camp Follow Up',
                'description' => 'Used for camp follow-up lists.',
                'type' => Tag::SCOPE_RECRUITING,
                'status' => Tag::STATUS_ACTIVE,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('tags', [
            'name' => 'Camp Follow Up',
            'slug' => 'camp-follow-up',
            'description' => 'Used for camp follow-up lists.',
            'type' => Tag::SCOPE_RECRUITING,
            'status' => Tag::STATUS_ACTIVE,
        ]);
    }

    public function test_system_admin_can_load_tag_create_drawer(): void
    {
        $admin = $this->systemAdmin();

        $this->actingAs($admin)
            ->withHeader('HX-Request', 'true')
            ->get(route('admin.settings.tags.drawer.create'))
            ->assertOk()
            ->assertSee('Add Tag')
            ->assertSee('name="name"', false)
            ->assertSee('name="slug"', false)
            ->assertSee('name="description"', false)
            ->assertSee('name="type"', false)
            ->assertSee('name="status"', false)
            ->assertSee('Cancel');
    }

    public function test_htmx_tag_create_returns_new_row_and_closes_drawer(): void
    {
        $admin = $this->systemAdmin();

        $response = $this->actingAs($admin)
            ->withHeader('HX-Request', 'true')
            ->post(route('admin.settings.tags.store'), [
                'name' => 'Htmx Created Tag',
                'slug' => 'htmx-created-tag',
                'description' => 'Created from the drawer.',
                'type' => Tag::SCOPE_PERSON,
                'status' => Tag::STATUS_ACTIVE,
            ]);

        $tag = Tag::where('slug', 'htmx-created-tag')->firstOrFail();

        $response->assertOk()
            ->assertSee('id="tag-row-'.$tag->id.'"', false)
            ->assertSee('id="record-drawer" hx-swap-oob="innerHTML"', false)
            ->assertSee('Htmx Created Tag')
            ->assertSee('Created from the drawer.')
            ->assertSee('View People');
    }

    public function test_tag_rows_link_active_tags_to_people_filter(): void
    {
        $admin = $this->systemAdmin();
        $activeTag = Tag::create([
            'name' => 'Active People Link',
            'slug' => 'active-people-link',
            'status' => Tag::STATUS_ACTIVE,
        ]);
        $inactiveTag = Tag::create([
            'name' => 'Inactive People Link',
            'slug' => 'inactive-people-link',
            'status' => Tag::STATUS_INACTIVE,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.settings.tags.index', ['status' => '']))
            ->assertOk()
            ->assertSee(route('people.index', ['tag_ids' => [$activeTag->id]]), false)
            ->assertDontSee(route('people.index', ['tag_ids' => [$inactiveTag->id]]), false)
            ->assertSee('Filters only use active tags in their matching scope.');
    }

    public function test_system_admin_can_search_tags_by_description(): void
    {
        $admin = $this->systemAdmin();
        Tag::create([
            'name' => 'Alpha Tag',
            'description' => 'Used for scholarship prospects.',
            'slug' => 'alpha-tag',
            'status' => Tag::STATUS_ACTIVE,
        ]);
        Tag::create([
            'name' => 'Beta Tag',
            'description' => 'Used for event guests.',
            'slug' => 'beta-tag',
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.settings.tags.index', ['search' => 'scholarship']))
            ->assertOk()
            ->assertSee('Alpha Tag')
            ->assertDontSee('Beta Tag');
    }

    public function test_system_admin_can_sort_tags_by_records(): void
    {
        $admin = $this->systemAdmin();
        $busyTag = Tag::create([
            'name' => 'Busy Tag',
            'slug' => 'busy-tag',
            'status' => Tag::STATUS_ACTIVE,
        ]);
        $quietTag = Tag::create([
            'name' => 'Quiet Tag',
            'slug' => 'quiet-tag',
            'status' => Tag::STATUS_ACTIVE,
        ]);
        $emptyTag = Tag::create([
            'name' => 'Empty Tag',
            'slug' => 'empty-tag',
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $this->person(['first_name' => 'One'])->tags()->attach($busyTag);
        $this->person(['first_name' => 'Two'])->tags()->attach($busyTag);
        $this->person(['first_name' => 'Three'])->tags()->attach($quietTag);

        $this->actingAs($admin)
            ->get(route('admin.settings.tags.index', ['sort' => 'records', 'direction' => 'desc']))
            ->assertOk()
            ->assertSeeInOrder(['Busy Tag', 'Quiet Tag', 'Empty Tag']);
    }

    public function test_system_admin_can_sort_tags_by_updated_date(): void
    {
        $admin = $this->systemAdmin();
        $olderTag = Tag::create([
            'name' => 'Older Tag',
            'slug' => 'older-tag',
            'status' => Tag::STATUS_ACTIVE,
        ]);
        $newerTag = Tag::create([
            'name' => 'Newer Tag',
            'slug' => 'newer-tag',
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $olderTag->timestamps = false;
        $olderTag->forceFill(['updated_at' => now()->subDays(2)])->save();
        $newerTag->timestamps = false;
        $newerTag->forceFill(['updated_at' => now()])->save();

        $this->actingAs($admin)
            ->get(route('admin.settings.tags.index', ['sort' => 'updated', 'direction' => 'desc']))
            ->assertOk()
            ->assertSeeInOrder(['Newer Tag', 'Older Tag']);
    }

    public function test_system_admin_can_mark_tag_inactive_and_active(): void
    {
        $admin = $this->systemAdmin();
        $tag = Tag::create([
            'name' => 'Legacy Import',
            'slug' => 'legacy-import',
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.settings.tags.status.update', $tag), [
                'status' => Tag::STATUS_INACTIVE,
            ])
            ->assertRedirect();

        $this->assertSame(Tag::STATUS_INACTIVE, $tag->fresh()->status);

        $this->actingAs($admin)
            ->patch(route('admin.settings.tags.status.update', $tag), [
                'status' => Tag::STATUS_ACTIVE,
            ])
            ->assertRedirect();

        $this->assertSame(Tag::STATUS_ACTIVE, $tag->fresh()->status);
    }

    public function test_system_admin_can_rename_tag_without_changing_slug(): void
    {
        $admin = $this->systemAdmin();
        $tag = Tag::create([
            'name' => 'Old Display Name',
            'slug' => 'old-display-name',
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.settings.tags.update', $tag), [
                'name' => 'New Display Name',
                'description' => 'Explains the renamed tag.',
                'type' => Tag::SCOPE_PERSON,
            ])
            ->assertRedirect();

        $tag->refresh();

        $this->assertSame('New Display Name', $tag->name);
        $this->assertSame('Explains the renamed tag.', $tag->description);
        $this->assertSame('old-display-name', $tag->slug);
    }

    public function test_system_admin_can_load_tag_edit_drawer(): void
    {
        $admin = $this->systemAdmin();
        $tag = Tag::create([
            'name' => 'Editable Tag',
            'description' => 'Editable description.',
            'slug' => 'editable-tag',
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin)
            ->withHeader('HX-Request', 'true')
            ->get(route('admin.settings.tags.drawer.edit', $tag))
            ->assertOk()
            ->assertSee('Edit Tag')
            ->assertSee('name="name"', false)
            ->assertSee('name="description"', false)
            ->assertSee('name="status"', false)
            ->assertSee('Editable Tag')
            ->assertSee('Editable description.')
            ->assertSee('Cancel');
    }

    public function test_htmx_tag_rename_returns_refreshed_row(): void
    {
        $admin = $this->systemAdmin();
        $tag = Tag::create([
            'name' => 'Old Htmx Name',
            'slug' => 'old-htmx-name',
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin)
            ->withHeader('HX-Request', 'true')
            ->patch(route('admin.settings.tags.update', $tag), [
                'name' => 'New Htmx Name',
                'description' => 'New htmx description.',
                'type' => Tag::SCOPE_PERSON,
                'status' => Tag::STATUS_INACTIVE,
                'close_drawer' => true,
            ])
            ->assertOk()
            ->assertSee('id="tag-row-'.$tag->id.'"', false)
            ->assertSee('id="record-drawer" hx-swap-oob="innerHTML"', false)
            ->assertSee('New Htmx Name')
            ->assertSee('New htmx description.')
            ->assertDontSee('name="name"', false);

        $tag->refresh();

        $this->assertSame('New Htmx Name', $tag->name);
        $this->assertSame('New htmx description.', $tag->description);
        $this->assertSame(Tag::STATUS_INACTIVE, $tag->status);
    }

    public function test_htmx_status_update_returns_refreshed_row(): void
    {
        $admin = $this->systemAdmin();
        $tag = Tag::create([
            'name' => 'Status Htmx Tag',
            'slug' => 'status-htmx-tag',
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin)
            ->withHeader('HX-Request', 'true')
            ->patch(route('admin.settings.tags.status.update', $tag), [
                'status' => Tag::STATUS_INACTIVE,
            ])
            ->assertOk()
            ->assertSee('id="tag-row-'.$tag->id.'"', false)
            ->assertSee('Inactive')
            ->assertSee('Activate');

        $this->assertSame(Tag::STATUS_INACTIVE, $tag->fresh()->status);
    }

    public function test_system_admin_can_delete_unused_tags_only(): void
    {
        $admin = $this->systemAdmin();
        $usedTag = Tag::create([
            'name' => 'Used Tag',
            'slug' => 'used-tag',
            'status' => Tag::STATUS_ACTIVE,
        ]);
        $unusedTag = Tag::create([
            'name' => 'Unused Tag',
            'slug' => 'unused-tag',
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $this->person()->tags()->attach($usedTag);

        $this->actingAs($admin)
            ->delete(route('admin.settings.tags.destroy', $usedTag))
            ->assertSessionHasErrors('tag');

        $this->assertDatabaseHas('tags', ['id' => $usedTag->id]);

        $this->actingAs($admin)
            ->delete(route('admin.settings.tags.destroy', $unusedTag))
            ->assertRedirect();

        $this->assertDatabaseMissing('tags', ['id' => $unusedTag->id]);
    }

    public function test_people_index_hides_inactive_tags(): void
    {
        $user = User::factory()->create();
        $person = $this->person();
        $activeTag = Tag::create([
            'name' => 'Visible Tag',
            'slug' => 'visible-tag',
            'status' => Tag::STATUS_ACTIVE,
        ]);
        $inactiveTag = Tag::create([
            'name' => 'Hidden Historical Tag',
            'slug' => 'hidden-historical-tag',
            'status' => Tag::STATUS_INACTIVE,
        ]);

        $person->tags()->attach([$activeTag->id, $inactiveTag->id]);

        $this->actingAs($user)
            ->get(route('people.index'))
            ->assertOk()
            ->assertSee('Visible Tag')
            ->assertDontSee('Hidden Historical Tag');
    }

    public function test_person_drawer_keeps_inactive_tags_available(): void
    {
        $user = User::factory()->create();
        $person = $this->person();
        $inactiveTag = Tag::create([
            'name' => 'Hidden Historical Tag',
            'slug' => 'hidden-historical-tag',
            'status' => Tag::STATUS_INACTIVE,
        ]);

        $person->tags()->attach($inactiveTag);

        $this->actingAs($user)
            ->get(route('people.drawer', $person))
            ->assertOk()
            ->assertSee('Show inactive tags')
            ->assertSee('Hidden Historical Tag');
    }

    private function systemAdmin(): User
    {
        Role::findOrCreate('system_admin');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');

        return $admin;
    }

    private function person(array $attributes = []): Person
    {
        return Person::create(array_merge([
            'first_name' => 'Test',
            'last_name' => 'Person',
        ], $attributes));
    }
}
