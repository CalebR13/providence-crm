<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\UserWelcomeMail;
use App\Models\SegmentScope;
use App\Models\User;
use App\Models\UserInvitation;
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
    public function index(): View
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
            'users' => User::query()->with(['roles', 'segmentScopes', 'pendingInvitation'])->orderBy('name')->get(),
            'pendingInvitations' => $pendingInvitations,
            'roles' => $this->adminRoles(),
            'segmentScopes' => SegmentScope::options(),
        ]);
    }

    public function invite(Request $request): RedirectResponse|View
    {
        $roleNames = $this->adminRoles()->all();
        $scopeKeys = SegmentScope::keys();

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['required', 'string', Rule::in($roleNames)],
            'segment_scopes' => ['nullable', 'array'],
            'segment_scopes.*' => ['required', 'string', Rule::in($scopeKeys)],
            'send_welcome_email' => ['nullable', 'boolean'],
        ]);

        $roles = $this->withBaseUserRole($validated['roles'] ?? []);
        $segmentScopes = SegmentScope::normalizeKeys($validated['segment_scopes'] ?? []);
        $token = UserInvitation::generateToken();

        [$user, $invitation] = DB::transaction(function () use ($request, $validated, $roles, $segmentScopes, $token): array {
            $user = new User([
                'first_name' => trim($validated['first_name']),
                'last_name' => trim($validated['last_name']),
                'email' => $validated['email'],
                'password' => Hash::make(Str::random(64)),
            ]);
            $user->syncNameFromParts();
            $user->save();
            $user->syncRoles($roles);
            $user->syncSegmentScopes($segmentScopes);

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
                'segment_scopes' => $segmentScopes,
                'invited_by' => $request->user()->id,
                'expires_at' => now()->addDays(90),
            ]);

            return [$user->load(['roles', 'segmentScopes', 'pendingInvitation']), $invitation];
        });

        if ((bool) ($validated['send_welcome_email'] ?? false)) {
            $this->sendWelcomeEmail($request->user(), $invitation, $token);
        }

        if ($this->isHtmx($request)) {
            return view('admin.users._store-response', [
                'user' => $user,
                'roles' => $this->adminRoles(),
                'segmentScopes' => SegmentScope::options(),
                'inviteUrl' => route('invitations.accept', $token),
            ]);
        }

        return back()->with('invite_url', route('invitations.accept', $token));
    }

    public function drawerCreate(): View
    {
        return view('admin.users._drawer-create', [
            'user' => new User,
            'roles' => $this->adminRoles(),
            'segmentScopes' => SegmentScope::options(),
        ]);
    }

    public function drawerEdit(User $user): View
    {
        return view('admin.users._drawer-edit', [
            'user' => $user->load(['roles', 'segmentScopes', 'pendingInvitation']),
            'roles' => $this->adminRoles(),
            'segmentScopes' => SegmentScope::options(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse|View
    {
        $roleNames = $this->adminRoles()->all();
        $scopeKeys = SegmentScope::keys();

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            'mail_from_name' => ['nullable', 'string', 'max:255'],
            'mail_from_address' => ['nullable', 'string', 'lowercase', 'email', 'max:255'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['required', 'string', Rule::in($roleNames)],
            'segment_scopes' => ['nullable', 'array'],
            'segment_scopes.*' => ['required', 'string', Rule::in($scopeKeys)],
            'disabled' => ['nullable', 'boolean'],
        ]);

        $roles = $this->withBaseUserRole($validated['roles'] ?? []);
        $segmentScopes = SegmentScope::normalizeKeys($validated['segment_scopes'] ?? []);

        if ($request->user()->is($user) && ! in_array('system_admin', $roles, true)) {
            return back()->withErrors(['roles' => 'You cannot remove your own system admin role.']);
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
        $user->syncSegmentScopes($segmentScopes);

        $user->pendingInvitation?->forceFill([
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $roles,
            'segment_scopes' => $segmentScopes,
        ])->save();

        $user = $user->fresh(['roles', 'segmentScopes', 'pendingInvitation']);

        if ($this->isHtmx($request)) {
            return view('admin.users._update-response', [
                'user' => $user,
                'roles' => $this->adminRoles(),
                'segmentScopes' => SegmentScope::options(),
            ]);
        }

        return back()->with('status', 'User updated.');
    }

    public function resendWelcome(Request $request, User $user): RedirectResponse
    {
        $invitation = $user->pendingInvitation;
        $token = $invitation?->token;

        if (! $invitation || ! $invitation->isUsable() || ! $token) {
            $token = UserInvitation::generateToken();
            $roles = $this->withBaseUserRole($user->roles->pluck('name')->all());
            $segmentScopes = $user->segmentScopeKeys()->all();

            $invitation?->forceFill(['accepted_at' => now()])->save();

            $invitation = UserInvitation::create([
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'token' => $token,
                'token_hash' => UserInvitation::hashToken($token),
                'roles' => $roles,
                'segment_scopes' => $segmentScopes,
                'invited_by' => $request->user()->id,
                'expires_at' => now()->addDays(90),
            ]);
        }

        $this->sendWelcomeEmail($request->user(), $invitation, $token);

        return back()->with('status', 'Welcome email sent.');
    }

    public function updateRoles(Request $request, User $user): RedirectResponse
    {
        $roleNames = $this->adminRoles()->all();

        $validated = $request->validate([
            'roles' => ['nullable', 'array'],
            'roles.*' => ['required', 'string', Rule::in($roleNames)],
        ]);

        $roles = $this->withBaseUserRole($validated['roles'] ?? []);

        if ($request->user()->is($user) && ! in_array('system_admin', $roles, true)) {
            return back()->withErrors(['roles' => 'You cannot remove your own system admin role.']);
        }

        $user->syncRoles($roles);

        return back()->with('status', 'User roles updated.');
    }

    public function updateStatus(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->is($user)) {
            return back()->withErrors(['user' => 'You cannot disable your own account.']);
        }

        $validated = $request->validate([
            'disabled' => ['required', 'boolean'],
        ]);

        $user->forceFill([
            'disabled_at' => $validated['disabled'] ? now() : null,
        ])->save();

        return back()->with('status', $user->isDisabled() ? 'User disabled.' : 'User enabled.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->is($user)) {
            return back()->withErrors(['user' => 'You cannot delete your own account.']);
        }

        $user->delete();

        return back()->with('status', 'User deleted.');
    }

    protected function withBaseUserRole(array $roles): array
    {
        return array_values(array_unique(['user', ...$roles]));
    }

    protected function adminRoles()
    {
        return Role::query()->whereNotIn('name', ['user', 'recruiting'])->orderBy('name')->pluck('name');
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

    public function destroyInvitation(UserInvitation $invitation): RedirectResponse
    {
        if ($invitation->accepted_at !== null) {
            return back()->withErrors(['invitation' => 'Accepted invitations cannot be revoked.']);
        }

        $invitation->delete();

        return back()->with('status', 'Invitation revoked.');
    }
}
