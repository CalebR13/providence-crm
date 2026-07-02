<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_is_not_available(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(404);
    }

    public function test_new_users_can_accept_invitations(): void
    {
        Role::findOrCreate('user');

        $token = UserInvitation::generateToken();
        UserInvitation::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'token_hash' => UserInvitation::hashToken($token),
            'roles' => ['user'],
            'invited_by' => User::factory()->create()->id,
            'expires_at' => now()->addDay(),
        ]);

        $response = $this->post(route('invitations.store', $token), [
            'name' => 'Test User',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs(User::where('email', 'test@example.com')->first());
        $this->assertTrue(User::where('email', 'test@example.com')->first()->hasRole('user'));
    }

    public function test_failed_invitation_role_assignment_does_not_create_partial_user(): void
    {
        $this->withoutExceptionHandling();
        Role::where('name', 'missing-role')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $token = UserInvitation::generateToken();
        UserInvitation::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'token_hash' => UserInvitation::hashToken($token),
            'roles' => ['missing-role'],
            'invited_by' => User::factory()->create()->id,
            'expires_at' => now()->addDay(),
        ]);

        try {
            $this->post(route('invitations.store', $token), [
                'name' => 'Test User',
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $this->fail('Missing invitation role did not throw an exception.');
        } catch (RoleDoesNotExist) {
            $this->assertDatabaseMissing('users', [
                'email' => 'test@example.com',
            ]);
        }
    }

    public function test_expired_invitations_cannot_be_accepted(): void
    {
        $token = UserInvitation::generateToken();
        UserInvitation::create([
            'email' => 'test@example.com',
            'token_hash' => UserInvitation::hashToken($token),
            'roles' => ['user'],
            'invited_by' => User::factory()->create()->id,
            'expires_at' => now()->subDay(),
        ]);

        $response = $this->get(route('invitations.accept', $token));

        $response->assertStatus(404);
    }
}
