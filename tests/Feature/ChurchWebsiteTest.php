<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChurchWebsiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_church_form_adds_https_to_a_domain(): void
    {
        $response = $this->actingAs($this->churchEditor())
            ->post(route('churches.store'), [
                'name' => 'Stony Lane Baptist Church',
                'website' => 'www.stonylane.org',
            ]);

        $church = Church::where('name', 'Stony Lane Baptist Church')->firstOrFail();

        $response->assertRedirect(route('churches.show', $church));
        $this->assertSame('https://www.stonylane.org', $church->website);
    }

    public function test_church_form_preserves_an_existing_http_protocol(): void
    {
        $response = $this->actingAs($this->churchEditor())
            ->post(route('churches.store'), [
                'name' => 'Stony Lane Baptist Church',
                'website' => 'http://www.stonylane.org',
            ]);

        $church = Church::where('name', 'Stony Lane Baptist Church')->firstOrFail();

        $response->assertRedirect(route('churches.show', $church));
        $this->assertSame('http://www.stonylane.org', $church->website);
    }

    public function test_church_form_rejects_an_invalid_website(): void
    {
        $this->actingAs($this->churchEditor())
            ->post(route('churches.store'), [
                'name' => 'Stony Lane Baptist Church',
                'website' => 'not a website',
            ])
            ->assertSessionHasErrors('website');
    }

    public function test_church_show_hides_the_protocol_from_the_website_label(): void
    {
        $church = Church::create([
            'name' => 'Stony Lane Baptist Church',
            'website' => 'https://www.stonylane.org',
        ]);

        $this->actingAs($this->churchViewer())
            ->get(route('churches.show', $church))
            ->assertSee('href="https://www.stonylane.org"', false)
            ->assertSee('>www.stonylane.org</a>', false);
    }

    public function test_public_uuid_url_redirects_to_the_canonical_church_record(): void
    {
        $church = Church::create(['name' => 'Stony Lane Baptist Church']);

        $this->actingAs($this->churchViewer())
            ->get(route('churches.show-by-public-uuid', $church->public_uuid))
            ->assertRedirect(route('churches.show', $church));
    }

    private function churchEditor(): User
    {
        return User::factory()->withPermissions(PermissionCatalog::CHURCHES_EDIT)->create();
    }

    private function churchViewer(): User
    {
        return User::factory()->withPermissions(PermissionCatalog::CHURCHES_VIEW)->create();
    }
}
