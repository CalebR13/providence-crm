<?php

namespace Tests\Feature\Admin;

use App\Mail\UserWelcomeMail;
use App\Models\Campaign;
use App\Models\SegmentScope;
use App\Models\User;
use App\Models\UserInvitation;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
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

    public function test_system_admin_can_load_user_create_drawer_with_success_close_handler(): void
    {
        Role::findOrCreate('system_admin');
        Role::findOrCreate('user');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');

        $this->actingAs($admin)
            ->withHeader('HX-Request', 'true')
            ->get(route('admin.users.drawer.create'))
            ->assertOk()
            ->assertSee('Add User')
            ->assertSee('hx-target="#user-settings-rows"', false)
            ->assertSee('hx-on::after-request="if (event.detail.successful) window.crmDrawers?.closeRecordDrawer()"', false);
    }

    public function test_system_admin_can_load_user_edit_drawer(): void
    {
        Role::findOrCreate('system_admin');
        Role::findOrCreate('user');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($admin)
            ->withHeader('HX-Request', 'true')
            ->get(route('admin.users.drawer.edit', $user))
            ->assertOk()
            ->assertSee('Edit User')
            ->assertSee('Additional Permissions')
            ->assertSee('Segment Access');
    }

    public function test_htmx_user_create_returns_new_row_and_closes_drawer(): void
    {
        Role::findOrCreate('system_admin');
        Role::findOrCreate('user');
        SegmentScope::firstOrCreate(['key' => SegmentScope::RECRUITING], ['label' => 'Recruiting']);

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');

        $response = $this->actingAs($admin)
            ->withHeader('HX-Request', 'true')
            ->post(route('admin.users.invitations.store'), [
                'first_name' => 'Htmx',
                'last_name' => 'User',
                'email' => 'htmx-user@example.com',
                'segment_scopes' => [SegmentScope::RECRUITING],
            ]);

        $user = User::where('email', 'htmx-user@example.com')->firstOrFail();

        $response->assertOk()
            ->assertSee('id="user-row-'.$user->id.'"', false)
            ->assertSee('id="user-invite-link-panel" hx-swap-oob="innerHTML"', false)
            ->assertSee('id="record-drawer" hx-swap-oob="innerHTML"', false)
            ->assertSee('Htmx User');
    }

    public function test_system_admin_can_create_user_and_setup_link(): void
    {
        Role::findOrCreate('system_admin');
        Role::findOrCreate('user');
        SegmentScope::firstOrCreate(['key' => SegmentScope::RECRUITING], ['label' => 'Recruiting']);

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');

        $response = $this->actingAs($admin)->post(route('admin.users.invitations.store'), [
            'first_name' => 'Invited',
            'last_name' => 'User',
            'email' => 'invited@example.com',
            'segment_scopes' => [SegmentScope::RECRUITING],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('invite_url');
        $this->assertDatabaseHas('users', [
            'first_name' => 'Invited',
            'last_name' => 'User',
            'name' => 'Invited User',
            'email' => 'invited@example.com',
        ]);
        $this->assertDatabaseHas('user_invitations', [
            'email' => 'invited@example.com',
            'accepted_at' => null,
        ]);
        $invitation = UserInvitation::where('email', 'invited@example.com')->first();
        $user = User::where('email', 'invited@example.com')->first();

        $this->assertSame(['user'], $invitation->roles);
        $this->assertSame([SegmentScope::RECRUITING], $invitation->segment_scopes);
        $this->assertTrue($user->hasAllRoles(['user']));
        $this->assertFalse($user->hasRole('recruiting'));
        $this->assertTrue($user->hasSegmentScope(SegmentScope::RECRUITING));
        $this->assertTrue(UserInvitation::where('email', 'invited@example.com')->first()->expires_at->isSameDay(now()->addDays(90)));
    }

    public function test_system_admin_can_assign_separate_view_and_edit_segment_access(): void
    {
        Role::findOrCreate('system_admin');
        Role::findOrCreate('user');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');

        $this->actingAs($admin)->post(route('admin.users.invitations.store'), [
            'first_name' => 'Scoped',
            'last_name' => 'User',
            'email' => 'scoped@example.com',
            'segment_access' => [
                SegmentScope::RECRUITING => 'view',
                SegmentScope::ACADEMIC => 'edit',
                SegmentScope::MINISTRY => 'none',
            ],
        ])->assertRedirect();

        $user = User::where('email', 'scoped@example.com')->firstOrFail();
        $invitation = $user->pendingInvitation;

        $this->assertTrue($user->canViewSegment(SegmentScope::RECRUITING));
        $this->assertFalse($user->canEditSegment(SegmentScope::RECRUITING));
        $this->assertTrue($user->canEditSegment(SegmentScope::ACADEMIC));
        $this->assertFalse($user->canViewSegment(SegmentScope::MINISTRY));
        $this->assertSame([SegmentScope::RECRUITING], $invitation->view_segment_scopes);
        $this->assertSame([SegmentScope::ACADEMIC], $invitation->segment_scopes);
    }

    public function test_system_admin_can_assign_role_presets_and_direct_permissions(): void
    {
        $admin = User::factory()->withRole('system_admin')->create();

        $this->actingAs($admin)->post(route('admin.users.invitations.store'), [
            'first_name' => 'Data',
            'last_name' => 'Editor',
            'email' => 'data-editor@example.com',
            'roles' => ['people_editor'],
            'permissions' => [PermissionCatalog::PEOPLE_DELETE],
        ])->assertRedirect();

        $user = User::where('email', 'data-editor@example.com')->firstOrFail();
        $invitation = $user->pendingInvitation;

        $this->assertTrue($user->hasRole('people_editor'));
        $this->assertTrue($user->hasPermissionTo(PermissionCatalog::PEOPLE_EDIT));
        $this->assertTrue($user->hasDirectPermission(PermissionCatalog::PEOPLE_DELETE));
        $this->assertSame([PermissionCatalog::PEOPLE_DELETE], $invitation->permissions);
    }

    public function test_user_manager_cannot_grant_authority_they_do_not_have(): void
    {
        $manager = User::factory()->withRole('user_manager')->create();

        $this->actingAs($manager)->get(route('admin.users.index'))->assertOk();

        $this->actingAs($manager)->post(route('admin.users.invitations.store'), [
            'first_name' => 'Escalated',
            'last_name' => 'User',
            'email' => 'escalated@example.com',
            'roles' => ['system_admin'],
            'permissions' => [PermissionCatalog::PEOPLE_DELETE],
        ])->assertSessionHasErrors(['roles.0', 'permissions.0']);

        $this->assertDatabaseMissing('users', ['email' => 'escalated@example.com']);
    }

    public function test_user_manager_cannot_manage_a_user_with_greater_effective_authority(): void
    {
        $manager = User::factory()->withoutSegmentAccess()->withRole('user')->withRole('user_manager')->create();
        $target = User::factory()->withoutSegmentAccess()->withRole('user')->withPermissions(PermissionCatalog::PEOPLE_DELETE)->create();

        $this->actingAs($manager)
            ->get(route('admin.users.drawer.edit', $target))
            ->assertForbidden();

        $this->actingAs($manager)
            ->patch(route('admin.users.status.update', $target), ['disabled' => true])
            ->assertForbidden();

        $this->assertNull($target->fresh()->disabled_at);
    }

    public function test_user_manager_cannot_manage_users_outside_their_segment_or_campaign_authority(): void
    {
        $manager = User::factory()->withoutSegmentAccess()->withRole('user')->withRole('user_manager')->create();
        $segmentTarget = User::factory()->withSegmentEdit(SegmentScope::ACADEMIC)->withRole('user')->create();
        $campaignTarget = User::factory()->withoutSegmentAccess()->withRole('user')->create();
        $campaign = Campaign::create(['name' => 'Restricted Campaign', 'slug' => 'restricted-campaign', 'status' => 'active']);
        $campaign->callers()->attach($campaignTarget, ['added_by' => $manager->id]);

        $this->actingAs($manager)
            ->get(route('admin.users.drawer.edit', $segmentTarget))
            ->assertForbidden();

        $this->actingAs($manager)
            ->get(route('admin.users.drawer.edit', $campaignTarget))
            ->assertForbidden();
    }

    public function test_user_manager_cannot_revoke_an_invitation_with_greater_authority(): void
    {
        $manager = User::factory()->withoutSegmentAccess()->withRole('user')->withRole('user_manager')->create();
        $invitation = UserInvitation::create([
            'email' => 'privileged@example.com',
            'token_hash' => UserInvitation::hashToken(UserInvitation::generateToken()),
            'roles' => ['user'],
            'permissions' => [PermissionCatalog::PEOPLE_DELETE],
            'invited_by' => $manager->id,
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($manager)
            ->delete(route('admin.users.invitations.destroy', $invitation))
            ->assertForbidden();

        $this->assertDatabaseHas('user_invitations', ['id' => $invitation->id]);
    }

    public function test_segment_access_sync_removes_view_and_edit_overlap(): void
    {
        $user = User::factory()->create();

        $user->syncSegmentAccess(
            [SegmentScope::RECRUITING, SegmentScope::ACADEMIC],
            [SegmentScope::ACADEMIC],
        );

        $this->assertSame([SegmentScope::ACADEMIC], $user->editableSegmentScopeKeys());
        $this->assertEqualsCanonicalizing(
            [SegmentScope::RECRUITING, SegmentScope::ACADEMIC],
            $user->viewableSegmentScopeKeys(),
        );
        $this->assertSame([SegmentScope::RECRUITING], $user->viewSegmentScopeKeys()->all());
        $this->assertTrue($user->canAccessSegment(SegmentScope::RECRUITING));
    }

    public function test_new_user_requires_first_and_last_name(): void
    {
        Role::findOrCreate('system_admin');
        Role::findOrCreate('user');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');

        $this->actingAs($admin)->post(route('admin.users.invitations.store'), [
            'email' => 'invited@example.com',
        ])->assertSessionHasErrors(['first_name', 'last_name']);

        $this->assertDatabaseMissing('users', [
            'email' => 'invited@example.com',
        ]);
    }

    public function test_welcome_email_is_optional_when_creating_user(): void
    {
        Mail::fake();
        Role::findOrCreate('system_admin');
        Role::findOrCreate('user');

        $admin = User::factory()->create([
            'mail_from_name' => 'CRM Admin',
            'mail_from_address' => 'admin@example.com',
        ]);
        $admin->assignRole('system_admin');

        $this->actingAs($admin)->post(route('admin.users.invitations.store'), [
            'first_name' => 'Invited',
            'last_name' => 'User',
            'email' => 'invited@example.com',
            'send_welcome_email' => '1',
        ])->assertRedirect();

        Mail::assertSent(UserWelcomeMail::class, fn (UserWelcomeMail $mail) => $mail->hasTo('invited@example.com')
            && $mail->fromAddress === 'admin@example.com'
            && $mail->fromName === 'CRM Admin');

        Mail::fake();

        $this->actingAs($admin)->post(route('admin.users.invitations.store'), [
            'first_name' => 'Manual',
            'last_name' => 'Share',
            'email' => 'manual@example.com',
        ])->assertRedirect();

        Mail::assertNothingSent();
    }

    public function test_system_admin_can_resend_welcome_email(): void
    {
        Mail::fake();
        Role::findOrCreate('system_admin');
        Role::findOrCreate('user');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $user = User::factory()->create([
            'email' => 'pending@example.com',
        ]);
        $user->assignRole('user');

        UserInvitation::create([
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'token' => UserInvitation::generateToken(),
            'token_hash' => UserInvitation::hashToken(UserInvitation::generateToken()),
            'roles' => ['user'],
            'invited_by' => $admin->id,
            'expires_at' => now()->subDay(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.users.welcome-email.store', $user))
            ->assertRedirect();

        Mail::assertSent(UserWelcomeMail::class, fn (UserWelcomeMail $mail) => $mail->hasTo('pending@example.com'));
        $this->assertTrue($user->fresh('pendingInvitation')->pendingInvitation->expires_at->isFuture());
    }

    public function test_system_admin_can_fully_update_user_from_drawer(): void
    {
        Role::findOrCreate('system_admin');
        Role::findOrCreate('user');
        SegmentScope::firstOrCreate(['key' => SegmentScope::RECRUITING], ['label' => 'Recruiting']);

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $user = User::factory()->create();

        $this->actingAs($admin)->patch(route('admin.users.update', $user), [
            'first_name' => 'Updated',
            'last_name' => 'Person',
            'email' => 'updated@example.com',
            'mail_from_name' => 'Updated Sender',
            'mail_from_address' => 'sender@example.com',
            'segment_scopes' => [SegmentScope::RECRUITING],
            'disabled' => '1',
        ])->assertRedirect();

        $user->refresh();
        $this->assertSame('Updated Person', $user->name);
        $this->assertSame('sender@example.com', $user->mail_from_address);
        $this->assertNotNull($user->disabled_at);
        $this->assertTrue($user->hasAllRoles(['user']));
        $this->assertFalse($user->hasRole('recruiting'));
        $this->assertTrue($user->hasSegmentScope(SegmentScope::RECRUITING));
    }

    public function test_editing_system_admin_without_segment_fields_preserves_explicit_assignments(): void
    {
        Role::findOrCreate('system_admin');
        Role::findOrCreate('user');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $user = User::factory()->create();
        $user->assignRole('system_admin');
        $user->syncSegmentAccess([SegmentScope::RECRUITING], [SegmentScope::ACADEMIC]);

        $this->actingAs($admin)->patch(route('admin.users.update', $user), [
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'roles' => ['system_admin'],
        ])->assertRedirect();

        $user->refresh();
        $this->assertSame([SegmentScope::ACADEMIC], $user->segmentScopeKeys()->all());
        $this->assertSame([SegmentScope::RECRUITING], $user->viewSegmentScopeKeys()->all());
    }

    public function test_invited_user_can_set_password_for_existing_account(): void
    {
        Role::findOrCreate('user');

        $admin = User::factory()->create();
        $user = User::factory()->create([
            'email' => 'invited@example.com',
            'password' => Hash::make('old-password'),
        ]);
        $token = UserInvitation::generateToken();
        UserInvitation::create([
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'token' => $token,
            'token_hash' => UserInvitation::hashToken($token),
            'roles' => ['user'],
            'invited_by' => $admin->id,
            'expires_at' => now()->addDays(90),
        ]);

        $this->post(route('invitations.store', $token), [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
        $this->assertNotNull(UserInvitation::where('email', 'invited@example.com')->first()->accepted_at);
    }

    public function test_system_admin_can_update_multiple_user_roles(): void
    {
        Role::findOrCreate('system_admin');
        Role::findOrCreate('recruiter');
        Role::findOrCreate('user');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $user = User::factory()->create();

        $this->actingAs($admin)->patch(route('admin.users.roles.update', $user), [
            'roles' => ['system_admin', 'recruiter'],
        ])->assertRedirect();

        $this->assertTrue($user->fresh()->hasAllRoles(['user', 'system_admin', 'recruiter']));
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
