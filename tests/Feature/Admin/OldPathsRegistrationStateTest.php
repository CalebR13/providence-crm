<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OldPathsRegistrationStateTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_state_requires_integration_management_permission(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('admin.settings.old-paths-registrations.index'))->assertForbidden();

        $role = Role::findOrCreate('system_admin');
        $admin = User::factory()->create();
        $admin->assignRole($role);

        $this->actingAs($admin)
            ->get(route('admin.settings.old-paths-registrations.index'))
            ->assertOk()
            ->assertSee('Current registration projections')
            ->assertSee('Message receipts');
    }
}
