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
            'slug' => 'college-recruiting',
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $person->tags()->attach($tag);

        $this->actingAs($admin)
            ->get(route('admin.settings.tags.index'))
            ->assertOk()
            ->assertSee('College Recruiting')
            ->assertSee('1 record');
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
            ])
            ->assertRedirect();

        $tag->refresh();

        $this->assertSame('New Display Name', $tag->name);
        $this->assertSame('old-display-name', $tag->slug);
    }

    public function test_system_admin_can_load_inline_tag_edit_row(): void
    {
        $admin = $this->systemAdmin();
        $tag = Tag::create([
            'name' => 'Editable Tag',
            'slug' => 'editable-tag',
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin)
            ->withHeader('HX-Request', 'true')
            ->get(route('admin.settings.tags.edit-row', $tag))
            ->assertOk()
            ->assertSee('name="name"', false)
            ->assertSee('Editable Tag')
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
            ])
            ->assertOk()
            ->assertSee('id="tag-row-'.$tag->id.'"', false)
            ->assertSee('New Htmx Name')
            ->assertDontSee('name="name"', false);

        $this->assertSame('New Htmx Name', $tag->fresh()->name);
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
