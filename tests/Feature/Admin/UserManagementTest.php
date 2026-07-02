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
        Role::findOrCreate('system_admin');
        Role::findOrCreate('user');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');

        $response = $this->actingAs($admin)->post(route('admin.users.invitations.store'), [
            'name' => 'Invited User',
            'email' => 'invited@example.com',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('invite_url');
        $this->assertDatabaseHas('user_invitations', [
            'email' => 'invited@example.com',
            'accepted_at' => null,
        ]);
        $this->assertSame(['user'], UserInvitation::where('email', 'invited@example.com')->first()->roles);
    }

    public function test_system_admin_can_update_multiple_user_roles(): void
    {
        Role::findOrCreate('system_admin');
        Role::findOrCreate('user');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $user = User::factory()->create();

        $this->actingAs($admin)->patch(route('admin.users.roles.update', $user), [
            'roles' => ['system_admin'],
        ])->assertRedirect();

        $this->assertTrue($user->fresh()->hasAllRoles(['user', 'system_admin']));
    }

    public function test_system_admin_cannot_remove_own_system_admin_role(): void
    {
        Role::findOrCreate('system_admin');
        Role::findOrCreate('user');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');

        $this->actingAs($admin)->patch(route('admin.users.roles.update', $admin), [
            'roles' => [],
        ])->assertSessionHasErrors('roles');

        $this->assertTrue($admin->fresh()->hasRole('system_admin'));
    }

    public function test_system_admin_routes_are_required_for_import_and_data_quality(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('import.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.data-quality.index'))->assertForbidden();
    }

    public function test_system_admin_can_revoke_pending_invitation(): void
    {
        Role::findOrCreate('system_admin');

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

    public function test_open_invitations_show_acceptance_link(): void
    {
        Role::findOrCreate('system_admin');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $token = UserInvitation::generateToken();

        UserInvitation::create([
            'email' => 'pending@example.com',
            'token' => $token,
            'token_hash' => UserInvitation::hashToken($token),
            'roles' => ['user'],
            'invited_by' => $admin->id,
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee(route('invitations.accept', $token));
    }

    public function test_system_admin_can_disable_and_enable_user(): void
    {
        Role::findOrCreate('system_admin');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $user = User::factory()->create();

        $this->actingAs($admin)->patch(route('admin.users.status.update', $user), [
            'disabled' => true,
        ])->assertRedirect();

        $this->assertNotNull($user->fresh()->disabled_at);

        $this->actingAs($admin)->patch(route('admin.users.status.update', $user), [
            'disabled' => false,
        ])->assertRedirect();

        $this->assertNull($user->fresh()->disabled_at);
    }

    public function test_disabled_user_cannot_log_in(): void
    {
        $user = User::factory()->create([
            'email' => 'disabled@example.com',
            'disabled_at' => now(),
        ]);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_system_admin_can_delete_another_user(): void
    {
        Role::findOrCreate('system_admin');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $user = User::factory()->create();

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $user))
            ->assertRedirect();

        $this->assertDatabaseMissing('users', [
            'id' => $user->id,
        ]);
    }

    public function test_user_cannot_delete_own_account_from_user_management(): void
    {
        Role::findOrCreate('system_admin');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $admin))
            ->assertSessionHasErrors('user');

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
        ]);
    }
}
