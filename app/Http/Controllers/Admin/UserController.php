<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\UserWelcomeMail;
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
            'users' => User::query()->with(['roles', 'pendingInvitation'])->orderBy('name')->get(),
            'pendingInvitations' => $pendingInvitations,
            'roles' => Role::query()->where('name', '!=', 'user')->orderBy('name')->pluck('name'),
        ]);
    }

    public function invite(Request $request): RedirectResponse|View
    {
        $roleNames = Role::query()->pluck('name')->all();

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['required', 'string', Rule::in($roleNames)],
            'send_welcome_email' => ['nullable', 'boolean'],
        ]);

        $roles = $this->withBaseUserRole($validated['roles'] ?? []);
        $token = UserInvitation::generateToken();

        [$user, $invitation] = DB::transaction(function () use ($request, $validated, $roles, $token): array {
            $user = new User([
                'first_name' => trim($validated['first_name']),
                'last_name' => trim($validated['last_name']),
                'email' => $validated['email'],
                'password' => Hash::make(Str::random(64)),
            ]);
            $user->syncNameFromParts();
            $user->save();
            $user->syncRoles($roles);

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
                'invited_by' => $request->user()->id,
                'expires_at' => now()->addDays(90),
            ]);

            return [$user->load(['roles', 'pendingInvitation']), $invitation];
        });

        if ((bool) ($validated['send_welcome_email'] ?? false)) {
            $this->sendWelcomeEmail($request->user(), $invitation, $token);
        }

        if ($this->isHtmx($request)) {
            return view('admin.users._store-response', [
                'user' => $user,
                'roles' => $this->adminRoles(),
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
        ]);
    }

    public function drawerEdit(User $user): View
    {
        return view('admin.users._drawer-edit', [
            'user' => $user->load(['roles', 'pendingInvitation']),
            'roles' => $this->adminRoles(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse|View
    {
        $roleNames = Role::query()->pluck('name')->all();

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            'mail_from_name' => ['nullable', 'string', 'max:255'],
            'mail_from_address' => ['nullable', 'string', 'lowercase', 'email', 'max:255'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['required', 'string', Rule::in($roleNames)],
            'disabled' => ['nullable', 'boolean'],
        ]);

        $roles = $this->withBaseUserRole($validated['roles'] ?? []);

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

        $user->pendingInvitation?->forceFill([
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $roles,
        ])->save();

        $user = $user->fresh(['roles', 'pendingInvitation']);

        if ($this->isHtmx($request)) {
            return view('admin.users._update-response', [
                'user' => $user,
                'roles' => $this->adminRoles(),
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

            $invitation?->forceFill(['accepted_at' => now()])->save();

            $invitation = UserInvitation::create([
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'token' => $token,
                'token_hash' => UserInvitation::hashToken($token),
                'roles' => $roles,
                'invited_by' => $request->user()->id,
                'expires_at' => now()->addDays(90),
            ]);
        }

        $this->sendWelcomeEmail($request->user(), $invitation, $token);

        return back()->with('status', 'Welcome email sent.');
    }

    public function updateRoles(Request $request, User $user): RedirectResponse
    {
        $roleNames = Role::query()->pluck('name')->all();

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
        return Role::query()->where('name', '!=', 'user')->orderBy('name')->pluck('name');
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
