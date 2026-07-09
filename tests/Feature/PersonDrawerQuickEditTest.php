<?php

namespace Tests\Feature;

use App\Models\Person;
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
            ->assertDontSee(route('people.drawer.edit', $person), false);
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
