<?php

namespace Tests\Feature\Auth;

use App\Models\SegmentScope;
use App\Models\User;
use App\Models\UserInvitation;
use App\Support\PermissionCatalog;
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

    public function test_accepting_invitation_preserves_view_and_edit_segment_access(): void
    {
        Role::findOrCreate('user');

        $token = UserInvitation::generateToken();
        UserInvitation::create([
            'name' => 'Scoped User',
            'email' => 'scoped@example.com',
            'token_hash' => UserInvitation::hashToken($token),
            'roles' => ['user'],
            'view_segment_scopes' => [SegmentScope::RECRUITING, SegmentScope::ACADEMIC],
            'segment_scopes' => [SegmentScope::ACADEMIC],
            'invited_by' => User::factory()->create()->id,
            'expires_at' => now()->addDay(),
        ]);

        $this->post(route('invitations.store', $token), [
            'name' => 'Scoped User',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'scoped@example.com')->firstOrFail();
        $this->assertTrue($user->canViewSegment(SegmentScope::RECRUITING));
        $this->assertFalse($user->canEditSegment(SegmentScope::RECRUITING));
        $this->assertTrue($user->canEditSegment(SegmentScope::ACADEMIC));
        $this->assertSame([SegmentScope::RECRUITING], $user->viewSegmentScopeKeys()->all());
    }

    public function test_accepting_invitation_preserves_direct_permissions(): void
    {
        $inviter = User::factory()->create();
        $user = User::factory()->create(['email' => 'permission-invite@example.com']);
        $token = UserInvitation::generateToken();
        UserInvitation::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'name' => $user->name,
            'token' => $token,
            'token_hash' => UserInvitation::hashToken($token),
            'roles' => ['user'],
            'permissions' => [PermissionCatalog::PEOPLE_EDIT],
            'invited_by' => $inviter->id,
            'expires_at' => now()->addDay(),
        ]);

        $this->post(route('invitations.store', $token), [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertTrue($user->fresh()->hasDirectPermission(PermissionCatalog::PEOPLE_EDIT));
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
