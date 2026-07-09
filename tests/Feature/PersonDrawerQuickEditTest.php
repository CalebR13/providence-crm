<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Person;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PersonDrawerQuickEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_person_drawer_uses_inline_field_edits_instead_of_full_edit_button(): void
    {
        $user = User::factory()->create();
        $person = Person::create([
            'first_name' => 'Inline',
            'last_name' => 'Editor',
            'relationship_status' => 'never_attended',
            'email' => 'inline@example.com',
        ]);

        $this->actingAs($user)
            ->get(route('people.drawer', $person))
            ->assertOk()
            ->assertSee(route('people.drawer.fields.edit', [$person, 'email']), false)
            ->assertSee(route('people.drawer.fields.edit', [$person, 'church']), false)
            ->assertDontSee(route('people.drawer.edit', $person), false);
    }

    public function test_person_drawer_surfaces_active_tags_in_header(): void
    {
        $user = User::factory()->create();
        $person = Person::create([
            'first_name' => 'Tagged',
            'last_name' => 'Header',
        ]);
        $tag = Tag::create([
            'name' => 'Ministry Mailout',
            'slug' => 'ministry-mailout',
            'type' => 'person',
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $person->tags()->attach($tag);

        $this->actingAs($user)
            ->get(route('people.drawer', $person))
            ->assertOk()
            ->assertSee('Ministry Mailout')
            ->assertDontSee('Additional Tags');
    }

    public function test_person_drawer_field_edit_returns_compact_editor(): void
    {
        $user = User::factory()->create();
        $person = Person::create([
            'first_name' => 'Inline',
            'last_name' => 'Editor',
            'relationship_status' => 'never_attended',
            'email' => 'old@example.com',
        ]);

        $this->actingAs($user)
            ->get(route('people.drawer.fields.edit', [$person, 'email']))
            ->assertOk()
            ->assertSee('quick-email')
            ->assertSee('old@example.com')
            ->assertSee(route('people.drawer.fields.update', [$person, 'email']), false);
    }

    public function test_person_drawer_field_update_updates_only_requested_field(): void
    {
        $user = User::factory()->create();
        $person = Person::create([
            'first_name' => 'Inline',
            'last_name' => 'Editor',
            'relationship_status' => 'never_attended',
            'email' => 'old@example.com',
            'phone' => '5035551212',
        ]);

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'email']), [
                'email' => 'new@example.com',
            ])
            ->assertOk()
            ->assertSee('new@example.com')
            ->assertDontSee('quick-email');

        $person->refresh();

        $this->assertSame('new@example.com', $person->email);
        $this->assertSame('5035551212', $person->phone);
    }

    public function test_person_drawer_church_field_update_changes_primary_church_inline(): void
    {
        $user = User::factory()->create();
        $oldChurch = Church::create(['name' => 'Old Baptist Church']);
        $newChurch = Church::create([
            'name' => 'New Baptist Church',
            'address_city' => 'Salem',
            'address_state' => 'OR',
        ]);
        $person = Person::create([
            'first_name' => 'Inline',
            'last_name' => 'Church',
            'home_church_id' => $oldChurch->id,
        ]);
        $person->ministryProfile()->create(['primary_role' => 'pastor']);

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'church']), [
                'home_church_id' => $newChurch->id,
            ])
            ->assertOk()
            ->assertSee('New Baptist Church')
            ->assertSee('Salem, OR')
            ->assertDontSee('Old Baptist Church');

        $person->refresh();

        $this->assertSame($newChurch->id, $person->home_church_id);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $person->id,
            'church_id' => $newChurch->id,
            'is_primary' => true,
            'is_current' => true,
        ]);
    }

    public function test_person_drawer_field_validation_stays_inline(): void
    {
        $user = User::factory()->create();
        $person = Person::create([
            'first_name' => 'Inline',
            'last_name' => 'Editor',
            'relationship_status' => 'never_attended',
            'email' => 'old@example.com',
        ]);

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'email']), [
                'email' => 'not-an-email',
            ])
            ->assertStatus(422)
            ->assertSee('quick-email')
            ->assertSee('The email field must be a valid email address.');

        $this->assertSame('old@example.com', $person->refresh()->email);
    }
}
