<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IntegrationCredential;
use App\Services\IntegrationCredentialIssuer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class IntegrationCredentialController extends Controller
{
    public function index(): View
    {
        return view('admin.settings.integration-credentials.index', [
            'credentials' => IntegrationCredential::query()->latest()->get(),
            'scopes' => config('integrations.maverick_academic_people.scopes', []),
        ]);
    }

    public function store(Request $request, IntegrationCredentialIssuer $issuer): RedirectResponse
    {
        $scopes = config('integrations.maverick_academic_people.scopes', []);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['required', 'string', Rule::in($scopes)],
            'expires_at' => ['nullable', 'date'],
        ]);

        $issued = $issuer->issue(
            $validated['name'],
            $validated['scopes'],
            $validated['expires_at'] ?? null,
        );

        return redirect()
            ->route('admin.settings.integration-credentials.index')
            ->with('issued_integration_token', $issued['token']);
    }
}
