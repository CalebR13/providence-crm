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
        return view('admin.users.index', [
            'users' => User::query()->with('roles')->orderBy('name')->get(),
            'pendingInvitations' => UserInvitation::query()
                ->with('invitedBy')
                ->whereNull('accepted_at')
                ->latest()
                ->get(),
            'roles' => Role::query()->orderBy('name')->pluck('name'),
        ]);
    }

    public function invite(Request $request): RedirectResponse
    {
        $roleNames = Role::query()->pluck('name')->all();

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'string', Rule::in($roleNames)],
        ]);

        $token = UserInvitation::generateToken();

        UserInvitation::query()
            ->where('email', $validated['email'])
            ->whereNull('accepted_at')
            ->delete();

        UserInvitation::create([
            'name' => $validated['name'] ?? null,
            'email' => $validated['email'],
            'token_hash' => UserInvitation::hashToken($token),
            'roles' => array_values(array_unique($validated['roles'])),
            'invited_by' => $request->user()->id,
            'expires_at' => now()->addDays(14),
        ]);

        return back()->with('invite_url', route('invitations.accept', $token));
    }

    public function updateRoles(Request $request, User $user): RedirectResponse
    {
        $roleNames = Role::query()->pluck('name')->all();

        $validated = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'string', Rule::in($roleNames)],
        ]);

        if ($request->user()->is($user) && ! in_array('system_admin', $validated['roles'], true)) {
            return back()->withErrors(['roles' => 'You cannot remove your own system admin role.']);
        }

        $user->syncRoles($validated['roles']);

        return back()->with('status', 'User roles updated.');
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
