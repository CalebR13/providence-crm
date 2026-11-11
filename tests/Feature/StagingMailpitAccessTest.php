<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StagingMailpitAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_routes_do_not_exist_outside_staging(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('staging.mailpit.check'))->assertNotFound();
        $this->actingAs($admin)->get(route('staging.mailpit'))->assertNotFound();
    }

    public function test_check_allows_only_signed_in_active_admins(): void
    {
        $this->onStaging();

        $this->get(route('staging.mailpit.check'))->assertStatus(401);

        $this->actingAs(User::factory()->create())
            ->get(route('staging.mailpit.check'))
            ->assertForbidden();

        $disabled = $this->admin();
        $disabled->forceFill(['disabled_at' => now()])->save();
        $this->actingAs($disabled)->get(route('staging.mailpit.check'))->assertStatus(401);

        $this->actingAs($this->admin())
            ->get(route('staging.mailpit.check'))
            ->assertNoContent();
    }

    public function test_open_sends_guests_to_login_and_admins_to_mailpit(): void
    {
        $this->onStaging();

        $this->get(route('staging.mailpit'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())->get(route('staging.mailpit'))->assertForbidden();

        $this->actingAs($this->admin())->get(route('staging.mailpit'))->assertRedirect('/mailpit/');
    }

    private function onStaging(): void
    {
        $this->app['env'] = 'staging';
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(PermissionCatalog::USERS_MANAGE);

        return $user;
    }
}
