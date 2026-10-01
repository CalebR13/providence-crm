<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\UserWelcomeMail;
use App\Models\CampaignCaller;
use App\Models\SegmentScope;
use App\Models\User;
use App\Models\UserInvitation;
use App\Support\PermissionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $pendingInvitations = UserInvitation::query()
            ->with('invitedBy')
            ->whereNull('accepted_at')
            ->latest()
            ->get();

        $pendingInvitations->each(function (UserInvitation $invitation): void {
            if ($invitation->token !== null) {
                return;
            }

            $token = UserInvitation::generateToken();

            $invitation->forceFill([
                'token' => $token,
                'token_hash' => UserInvitation::hashToken($token),
            ])->save();
        });

        return view('admin.users.index', [
            'users' => User::query()->with(['roles.permissions', 'permissions', 'segmentScopes', 'viewSegmentScopes', 'pendingInvitation'])->orderBy('name')->get(),
            'pendingInvitations' => $pendingInvitations,
            'roles' => $this->adminRoles($request->user()),
            'roleDefinitions' => PermissionCatalog::roles(),
            'permissionDefinitions' => $this->permissionDefinitions($request->user()),
            'segmentScopes' => SegmentScope::options(),
        ]);
    }

    public function invite(Request $request): RedirectResponse|View
    {
        $roleNames = $this->adminRoles($request->user())->all();
        $permissionNames = $this->assignablePermissionNames($request->user());
        $scopeKeys = SegmentScope::keys();

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['required', 'string', Rule::in($roleNames)],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['required', 'string', Rule::in($permissionNames)],
            'segment_scopes' => ['nullable', 'array'],
            'segment_scopes.*' => ['required', 'string', Rule::in($scopeKeys)],
            'view_segment_scopes' => ['nullable', 'array'],
            'view_segment_scopes.*' => ['required', 'string', Rule::in($scopeKeys)],
            'edit_segment_scopes' => ['nullable', 'array'],
            'edit_segment_scopes.*' => ['required', 'string', Rule::in($scopeKeys)],
            'segment_access' => ['nullable', 'array'],
            'segment_access.*' => ['required', 'string', Rule::in(['none', 'view', 'edit'])],
            'send_welcome_email' => ['nullable', 'boolean'],
        ]);

        $roles = $this->withBaseUserRole($validated['roles'] ?? []);
        $permissions = array_values(array_unique($validated['permissions'] ?? []));
        [$viewSegmentScopes, $editSegmentScopes] = $this->segmentAccess($validated);
        $this->authorizeSegmentAssignments($request->user(), $viewSegmentScopes, $editSegmentScopes);
        $token = UserInvitation::generateToken();

        [$user, $invitation] = DB::transaction(function () use ($request, $validated, $roles, $permissions, $viewSegmentScopes, $editSegmentScopes, $token): array {
            $user = new User([
                'first_name' => trim($validated['first_name']),
                'last_name' => trim($validated['last_name']),
                'email' => $validated['email'],
                'password' => Hash::make(Str::random(64)),
            ]);
            $user->syncNameFromParts();
            $user->save();
            $user->syncRoles($roles);
            $user->syncPermissions($permissions);
            $user->syncSegmentAccess($viewSegmentScopes, $editSegmentScopes);

            UserInvitation::query()
                ->where('email', $validated['email'])
                ->whereNull('accepted_at')
                ->delete();

            $invitation = UserInvitation::create([
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'token' => $token,
                'token_hash' => UserInvitation::hashToken($token),
                'roles' => $roles,
                'permissions' => $permissions,
                'segment_scopes' => $editSegmentScopes,
                'view_segment_scopes' => $viewSegmentScopes,
                'invited_by' => $request->user()->id,
                'expires_at' => now()->addDays(90),
            ]);

            return [$user->load(['roles.permissions', 'permissions', 'segmentScopes', 'viewSegmentScopes', 'pendingInvitation']), $invitation];
        });

        if ((bool) ($validated['send_welcome_email'] ?? false)) {
            $this->sendWelcomeEmail($request->user(), $invitation, $token);
        }

        if ($this->isHtmx($request)) {
            return view('admin.users._store-response', [
                'user' => $user,
                'roles' => $this->adminRoles($request->user()),
                'roleDefinitions' => PermissionCatalog::roles(),
                'permissionDefinitions' => $this->permissionDefinitions($request->user()),
                'segmentScopes' => SegmentScope::options(),
                'inviteUrl' => route('invitations.accept', $token),
            ]);
        }

        return back()->with('invite_url', route('invitations.accept', $token));
    }

    public function drawerCreate(Request $request): View
    {
        return view('admin.users._drawer-create', [
            'user' => new User,
            'roles' => $this->adminRoles($request->user()),
            'roleDefinitions' => PermissionCatalog::roles(),
            'permissionDefinitions' => $this->permissionDefinitions($request->user()),
            'segmentScopes' => SegmentScope::options(),
        ]);
    }

    public function drawerEdit(Request $request, User $user): View
    {
        $this->authorizeTargetManagement($request->user(), $user);

        return view('admin.users._drawer-edit', [
            'user' => $user->load(['roles.permissions', 'permissions', 'segmentScopes', 'viewSegmentScopes', 'pendingInvitation']),
            'roles' => $this->adminRoles($request->user()),
            'roleDefinitions' => PermissionCatalog::roles(),
            'permissionDefinitions' => $this->permissionDefinitions($request->user()),
            'segmentScopes' => SegmentScope::options(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse|View
    {
        $this->authorizeTargetManagement($request->user(), $user);
        $roleNames = $this->adminRoles($request->user())->all();
        $permissionNames = $this->assignablePermissionNames($request->user());
        $scopeKeys = SegmentScope::keys();

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            'mail_from_name' => ['nullable', 'string', 'max:255'],
            'mail_from_address' => ['nullable', 'string', 'lowercase', 'email', 'max:255'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['required', 'string', Rule::in($roleNames)],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['required', 'string', Rule::in($permissionNames)],
            'segment_scopes' => ['nullable', 'array'],
            'segment_scopes.*' => ['required', 'string', Rule::in($scopeKeys)],
            'view_segment_scopes' => ['nullable', 'array'],
            'view_segment_scopes.*' => ['required', 'string', Rule::in($scopeKeys)],
            'edit_segment_scopes' => ['nullable', 'array'],
            'edit_segment_scopes.*' => ['required', 'string', Rule::in($scopeKeys)],
            'segment_access' => ['nullable', 'array'],
            'segment_access.*' => ['required', 'string', Rule::in(['none', 'view', 'edit'])],
            'disabled' => ['nullable', 'boolean'],
        ]);

        $roles = $this->withBaseUserRole($validated['roles'] ?? []);
        $permissions = array_values(array_unique($validated['permissions'] ?? []));
        $hasSegmentAccess = $request->hasAny(['segment_access', 'segment_scopes', 'view_segment_scopes', 'edit_segment_scopes']);
        [$viewSegmentScopes, $editSegmentScopes] = $this->segmentAccess($validated);
        $this->authorizeSegmentAssignments($request->user(), $viewSegmentScopes, $editSegmentScopes);

        if ($request->user()->is($user) && ! in_array('system_admin', $roles, true)) {
            return back()->withErrors(['roles' => 'You cannot remove your own system admin role.']);
        }

        if ($user->isSystemAdmin() && ! in_array('system_admin', $roles, true) && $this->isLastActiveSystemAdministrator($user)) {
            return back()->withErrors(['roles' => 'The last active system administrator cannot be demoted.']);
        }

        if ($request->user()->is($user) && (bool) ($validated['disabled'] ?? false)) {
            return back()->withErrors(['user' => 'You cannot disable your own account.']);
        }

        $user->fill([
            'first_name' => trim($validated['first_name']),
            'last_name' => trim($validated['last_name']),
            'email' => $validated['email'],
            'mail_from_name' => filled($validated['mail_from_name'] ?? null) ? trim($validated['mail_from_name']) : null,
            'mail_from_address' => filled($validated['mail_from_address'] ?? null) ? $validated['mail_from_address'] : null,
            'disabled_at' => (bool) ($validated['disabled'] ?? false) ? ($user->disabled_at ?? now()) : null,
        ]);
        $user->syncNameFromParts();
        $user->save();
        $user->syncRoles($roles);
        $user->syncPermissions($permissions);
        if ($hasSegmentAccess) {
            $user->syncSegmentAccess($viewSegmentScopes, $editSegmentScopes);
        } else {
            $viewSegmentScopes = $user->viewSegmentScopeKeys()->all();
            $editSegmentScopes = $user->segmentScopeKeys()->all();
        }

        $user->pendingInvitation?->forceFill([
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $roles,
            'permissions' => $permissions,
            'segment_scopes' => $editSegmentScopes,
            'view_segment_scopes' => $viewSegmentScopes,
        ])->save();

        $user = $user->fresh(['roles.permissions', 'permissions', 'segmentScopes', 'viewSegmentScopes', 'pendingInvitation']);

        if ($this->isHtmx($request)) {
            return view('admin.users._update-response', [
                'user' => $user,
                'roles' => $this->adminRoles($request->user()),
                'roleDefinitions' => PermissionCatalog::roles(),
                'permissionDefinitions' => $this->permissionDefinitions($request->user()),
                'segmentScopes' => SegmentScope::options(),
            ]);
        }

        return back()->with('status', 'User updated.');
    }

    public function resendWelcome(Request $request, User $user): RedirectResponse
    {
        $this->authorizeTargetManagement($request->user(), $user);
        $invitation = $user->pendingInvitation;
        $token = $invitation?->token;

        if (! $invitation || ! $invitation->isUsable() || ! $token) {
            $token = UserInvitation::generateToken();
            $roles = $this->withBaseUserRole($user->roles->pluck('name')->all());
            $permissions = $user->getDirectPermissions()->pluck('name')->all();
            $editSegmentScopes = $user->segmentScopeKeys()->all();
            $viewSegmentScopes = $user->viewSegmentScopeKeys()->all();

            $invitation?->forceFill(['accepted_at' => now()])->save();

            $invitation = UserInvitation::create([
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'token' => $token,
                'token_hash' => UserInvitation::hashToken($token),
                'roles' => $roles,
                'permissions' => $permissions,
                'segment_scopes' => $editSegmentScopes,
                'view_segment_scopes' => $viewSegmentScopes,
                'invited_by' => $request->user()->id,
                'expires_at' => now()->addDays(90),
            ]);
        }

        $this->sendWelcomeEmail($request->user(), $invitation, $token);

        return back()->with('status', 'Welcome email sent.');
    }

    public function updateRoles(Request $request, User $user): RedirectResponse
    {
        $this->authorizeTargetManagement($request->user(), $user);
        $roleNames = $this->adminRoles($request->user())->all();

        $validated = $request->validate([
            'roles' => ['nullable', 'array'],
            'roles.*' => ['required', 'string', Rule::in($roleNames)],
        ]);

        $roles = $this->withBaseUserRole($validated['roles'] ?? []);

        if ($request->user()->is($user) && ! in_array('system_admin', $roles, true)) {
            return back()->withErrors(['roles' => 'You cannot remove your own system admin role.']);
        }

        if ($user->isSystemAdmin() && ! in_array('system_admin', $roles, true) && $this->isLastActiveSystemAdministrator($user)) {
            return back()->withErrors(['roles' => 'The last active system administrator cannot be demoted.']);
        }

        $user->syncRoles($roles);

        return back()->with('status', 'User roles updated.');
    }

    public function updateStatus(Request $request, User $user): RedirectResponse
    {
        $this->authorizeTargetManagement($request->user(), $user);
        if ($request->user()->is($user)) {
            return back()->withErrors(['user' => 'You cannot disable your own account.']);
        }

        $validated = $request->validate([
            'disabled' => ['required', 'boolean'],
        ]);

        if ($validated['disabled'] && $this->isLastActiveSystemAdministrator($user)) {
            return back()->withErrors(['user' => 'The last active system administrator cannot be disabled.']);
        }

        $user->forceFill([
            'disabled_at' => $validated['disabled'] ? now() : null,
        ])->save();

        return back()->with('status', $user->isDisabled() ? 'User disabled.' : 'User enabled.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorizeTargetManagement($request->user(), $user);
        if ($request->user()->is($user)) {
            return back()->withErrors(['user' => 'You cannot delete your own account.']);
        }

        if ($this->isLastActiveSystemAdministrator($user)) {
            return back()->withErrors(['user' => 'The last active system administrator cannot be deleted.']);
        }

        $user->delete();

        return back()->with('status', 'User deleted.');
    }

    protected function withBaseUserRole(array $roles): array
    {
        return array_values(array_unique(['user', ...$roles]));
    }

    protected function segmentAccess(array $validated): array
    {
        if (array_key_exists('segment_access', $validated)) {
            $viewScopes = [];
            $editScopes = [];

            foreach ($validated['segment_access'] ?? [] as $scope => $level) {
                if ($level === 'view') {
                    $viewScopes[] = $scope;
                } elseif ($level === 'edit') {
                    $editScopes[] = $scope;
                }
            }

            return [SegmentScope::normalizeKeys($viewScopes), SegmentScope::normalizeKeys($editScopes)];
        }

        return [
            SegmentScope::normalizeKeys($validated['view_segment_scopes'] ?? []),
            SegmentScope::normalizeKeys($validated['edit_segment_scopes'] ?? $validated['segment_scopes'] ?? []),
        ];
    }

    protected function adminRoles(User $actor)
    {
        $roles = Role::query()->with('permissions')->whereNotIn('name', ['user', 'recruiting'])->orderBy('name')->get();

        if ($actor->isSystemAdmin()) {
            return $roles->pluck('name');
        }

        $allowedPermissions = $actor->getAllPermissions()->pluck('name');

        return $roles
            ->reject(fn (Role $role) => $role->name === 'system_admin' || $role->permissions->pluck('name')->diff($allowedPermissions)->isNotEmpty())
            ->pluck('name');
    }

    protected function assignablePermissionNames(User $actor): array
    {
        return $actor->isSystemAdmin()
            ? PermissionCatalog::all()
            : $actor->getAllPermissions()->pluck('name')->intersect(PermissionCatalog::all())->values()->all();
    }

    protected function permissionDefinitions(User $actor): array
    {
        $allowed = $this->assignablePermissionNames($actor);

        return collect(PermissionCatalog::definitions())->map(
            fn (array $permissions) => collect($permissions)->only($allowed)->all(),
        )->filter()->all();
    }

    protected function authorizeTargetManagement(User $actor, User $target): void
    {
        if ($actor->isSystemAdmin()) {
            return;
        }

        $actorPermissions = $actor->getAllPermissions()->pluck('name')->all();

        abort_if($target->getAllPermissions()->pluck('name')->diff($actorPermissions)->isNotEmpty(), 403);
        abort_if(array_diff($target->viewableSegmentScopeKeys(), $actor->viewableSegmentScopeKeys()) !== [], 403);
        abort_if(array_diff($target->editableSegmentScopeKeys(), $actor->editableSegmentScopeKeys()) !== [], 403);
        abort_if(
            CampaignCaller::query()->where('user_id', $target->id)->exists()
                && ! $actor->canEditSegment(SegmentScope::CAMPAIGNS),
            403,
        );
    }

    protected function authorizeInvitationManagement(User $actor, UserInvitation $invitation): void
    {
        if ($actor->isSystemAdmin()) {
            return;
        }

        $rolePermissions = Role::query()
            ->with('permissions')
            ->whereIn('name', $invitation->roles ?? [])
            ->get()
            ->flatMap->permissions
            ->pluck('name');
        $invitationPermissions = $rolePermissions
            ->merge($invitation->permissions ?? [])
            ->unique();

        abort_if($invitationPermissions->diff($actor->getAllPermissions()->pluck('name'))->isNotEmpty(), 403);
        $this->authorizeSegmentAssignments(
            $actor,
            SegmentScope::normalizeKeys($invitation->view_segment_scopes ?? []),
            SegmentScope::normalizeKeys($invitation->segment_scopes ?? []),
        );

        if ($invitation->user) {
            $this->authorizeTargetManagement($actor, $invitation->user);
        }
    }

    protected function authorizeSegmentAssignments(User $actor, array $viewScopes, array $editScopes): void
    {
        if ($actor->isSystemAdmin()) {
            return;
        }

        abort_if(array_diff($viewScopes, $actor->viewableSegmentScopeKeys()) !== [], 403);
        abort_if(array_diff($editScopes, $actor->editableSegmentScopeKeys()) !== [], 403);
    }

    protected function isLastActiveSystemAdministrator(User $user): bool
    {
        return $user->isSystemAdmin()
            && User::query()->whereNull('disabled_at')->whereHas('roles', fn ($query) => $query->where('name', 'system_admin'))->count() <= 1;
    }

    protected function sendWelcomeEmail(User $sender, UserInvitation $invitation, string $token): void
    {
        Mail::to($invitation->email)->send(new UserWelcomeMail(
            invitation: $invitation,
            inviteUrl: route('invitations.accept', $token),
            fromAddress: $sender->mailFromAddress(),
            fromName: $sender->mailFromName(),
        ));
    }

    protected function isHtmx(Request $request): bool
    {
        return $request->headers->get('HX-Request') === 'true';
    }

    public function destroyInvitation(Request $request, UserInvitation $invitation): RedirectResponse
    {
        $this->authorizeInvitationManagement($request->user(), $invitation);

        if ($invitation->accepted_at !== null) {
            return back()->withErrors(['invitation' => 'Accepted invitations cannot be revoked.']);
        }

        $invitation->delete();

        return back()->with('status', 'Invitation revoked.');
    }
}
