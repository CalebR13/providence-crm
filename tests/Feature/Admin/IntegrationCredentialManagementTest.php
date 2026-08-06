<?php

namespace Tests\Feature\Admin;

use App\Models\IntegrationCredential;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class IntegrationCredentialManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_users_cannot_access_integration_credentials(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('admin.settings.integration-credentials.index'))
            ->assertForbidden();
    }

    public function test_system_admin_can_issue_a_credential_and_see_the_token_once(): void
    {
        $admin = $this->systemAdmin();

        $response = $this->actingAs($admin)->post(route('admin.settings.integration-credentials.store'), [
            'name' => 'Maverick local',
            'scopes' => config('integrations.maverick_academic_people.scopes'),
        ]);

        $response->assertRedirect(route('admin.settings.integration-credentials.index'));
        $token = $response->getSession()->get('issued_integration_token');

        $this->assertIsString($token);
        $this->assertStringStartsWith('brg_', $token);

        $credential = IntegrationCredential::query()->firstOrFail();
        $this->assertSame('Maverick local', $credential->name);
        $this->assertSame(hash('sha256', str($token)->afterLast('.')->toString()), $credential->getRawOriginal('token_hash'));
        $this->assertStringNotContainsString($token, json_encode($credential->getAttributes()));

        $this->actingAs($admin)
            ->get(route('admin.settings.integration-credentials.index'))
            ->assertOk()
            ->assertSee($token);

        $this->actingAs($admin)
            ->get(route('admin.settings.integration-credentials.index'))
            ->assertOk()
            ->assertDontSee($token);
    }

    public function test_credential_issue_requires_valid_scopes(): void
    {
        $admin = $this->systemAdmin();

        $this->actingAs($admin)
            ->from(route('admin.settings.integration-credentials.index'))
            ->post(route('admin.settings.integration-credentials.store'), [
                'name' => 'Invalid credential',
                'scopes' => ['not-a-real-scope'],
            ])
            ->assertRedirect(route('admin.settings.integration-credentials.index'))
            ->assertSessionHasErrors('scopes.0');

        $this->assertDatabaseCount('integration_credentials', 0);
    }

    private function systemAdmin(): User
    {
        $role = Role::findOrCreate('system_admin');
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
