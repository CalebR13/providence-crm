<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'users' => User::query()->with('roles')->orderBy('name')->get(),
            'pendingInvitations' => $pendingInvitations,
            'roles' => Role::query()->where('name', '!=', 'user')->orderBy('name')->pluck('name'),
        ]);
    }

    public function invite(Request $request): RedirectResponse
    {
        $roleNames = Role::query()->pluck('name')->all();

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['required', 'string', Rule::in($roleNames)],
        ]);

        $roles = $this->withBaseUserRole($validated['roles'] ?? []);

        $token = UserInvitation::generateToken();

        UserInvitation::query()
            ->where('email', $validated['email'])
            ->whereNull('accepted_at')
            ->delete();

        UserInvitation::create([
            'name' => $validated['name'] ?? null,
            'email' => $validated['email'],
            'token' => $token,
            'token_hash' => UserInvitation::hashToken($token),
            'roles' => $roles,
            'invited_by' => $request->user()->id,
            'expires_at' => now()->addDays(14),
        ]);

        return back()->with('invite_url', route('invitations.accept', $token));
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

    public function destroyInvitation(UserInvitation $invitation): RedirectResponse
    {
        if ($invitation->accepted_at !== null) {
            return back()->withErrors(['invitation' => 'Accepted invitations cannot be revoked.']);
        }

        $invitation->delete();

        return back()->with('status', 'Invitation revoked.');
    }
}
