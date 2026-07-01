<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_user_management(): void
    {
        $this->get(route('admin.users.index'))->assertRedirect(route('login'));
    }

    public function test_regular_user_cannot_access_user_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('admin.users.index'))
            ->assertForbidden();
    }

    public function test_system_admin_can_generate_invitation_link(): void
    {
        Role::create(['name' => 'system_admin']);
        Role::create(['name' => 'user']);

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');

        $response = $this->actingAs($admin)->post(route('admin.users.invitations.store'), [
            'name' => 'Invited User',
            'email' => 'invited@example.com',
            'roles' => ['user'],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('invite_url');
        $this->assertDatabaseHas('user_invitations', [
            'email' => 'invited@example.com',
            'accepted_at' => null,
        ]);
    }

    public function test_system_admin_can_update_multiple_user_roles(): void
    {
        Role::create(['name' => 'system_admin']);
        Role::create(['name' => 'user']);

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $user = User::factory()->create();

        $this->actingAs($admin)->patch(route('admin.users.roles.update', $user), [
            'roles' => ['user', 'system_admin'],
        ])->assertRedirect();

        $this->assertTrue($user->fresh()->hasAllRoles(['user', 'system_admin']));
    }

    public function test_system_admin_routes_are_required_for_import_and_data_quality(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('import.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.data-quality.index'))->assertForbidden();
    }

    public function test_system_admin_can_revoke_pending_invitation(): void
    {
        Role::create(['name' => 'system_admin']);

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $invitation = UserInvitation::create([
            'email' => 'pending@example.com',
            'token_hash' => UserInvitation::hashToken(UserInvitation::generateToken()),
            'roles' => ['user'],
            'invited_by' => $admin->id,
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.users.invitations.destroy', $invitation))
            ->assertRedirect();

        $this->assertDatabaseMissing('user_invitations', [
            'id' => $invitation->id,
        ]);
    }
}
