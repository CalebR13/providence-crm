<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

class InvitationController extends Controller
{
    public function create(string $token): View
    {
        $invitation = $this->findInvitation($token);

        abort_unless($invitation?->isUsable(), 404);

        return view('auth.accept-invitation', [
            'invitation' => $invitation->load('user'),
            'token' => $token,
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->findInvitation($token);

        abort_unless($invitation?->isUsable(), 404);

        $rules = [
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ];

        if ($invitation->user_id === null) {
            $rules['name'] = ['required', 'string', 'max:255'];
        }

        $validated = $request->validate($rules);

        $user = DB::transaction(function () use ($invitation, $validated): User {
            $user = $invitation->user;

            if (! $user) {
                $nameParts = preg_split('/\s+/', trim($validated['name']), 2) ?: [];

                $user = User::create([
                    'name' => $validated['name'],
                    'first_name' => $nameParts[0] ?? $validated['name'],
                    'last_name' => $nameParts[1] ?? '',
                    'email' => $invitation->email,
                    'password' => Hash::make($validated['password']),
                ]);
            } else {
                $user->forceFill([
                    'password' => Hash::make($validated['password']),
                ])->save();
            }

            $user->syncRoles($invitation->roles ?? []);
            $user->syncPermissions($invitation->permissions ?? []);
            $user->syncSegmentAccess(
                $invitation->view_segment_scopes ?? [],
                $invitation->segment_scopes ?? [],
            );

            $invitation->forceFill(['accepted_at' => now()])->save();

            return $user;
        });

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }

    protected function findInvitation(string $token): ?UserInvitation
    {
        return UserInvitation::query()
            ->where('token_hash', UserInvitation::hashToken($token))
            ->first();
    }
}
