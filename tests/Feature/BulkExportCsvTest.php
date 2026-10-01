<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BulkExportCsvTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_modal_offers_additional_columns_without_pipedrive_url(): void
    {
        $person = Person::create(['first_name' => 'Modal', 'last_name' => 'Tester']);
        $person->ministryProfile()->create(['primary_role' => 'pastor']);

        $this->actingAs($this->exporter())
            ->get(route('segments.ministry.index'))
            ->assertOk()
            ->assertSee('<template x-teleport="body">', false)
            ->assertSee('Choose export columns')
            ->assertSee('Full Name')
            ->assertSee('Full Name Reversed')
            ->assertSee('Personal Phone')
            ->assertSee('Church Phone')
            ->assertSee('Last Engagement')
            ->assertSee('Pipedrive ID')
            ->assertDontSee('Pipedrive URL');
    }

    public function test_ministry_export_defaults_to_visible_columns_without_id(): void
    {
        $person = Person::create([
            'first_name' => 'Default',
            'last_name' => 'Export',
            'email' => 'default@example.com',
        ]);
        $person->ministryProfile()->create(['primary_role' => 'pastor']);

        $csv = $this->actingAs($this->exporter())
            ->post(route('segments.ministry.bulk-export'), [
                'selection_mode' => 'explicit',
                'ids' => [$person->id],
            ])
            ->assertOk()
            ->streamedContent();

        $rows = $this->csvRows($csv);

        $this->assertSame(['Full Name', 'Church (City, State)', 'Ministry Role', 'Tags', 'Personal Phone', 'Email'], $rows[0]);
        $this->assertNotContains('ID', $rows[0]);
    }

    public function test_ministry_export_uses_selected_export_columns_and_ignores_invalid_columns(): void
    {
        $church = Church::create([
            'name' => 'Export Baptist Church',
            'address_city' => 'Export City',
            'address_state' => 'WI',
            'phone' => '5551234567',
        ]);
        $person = Person::create([
            'first_name' => 'Custom',
            'last_name' => 'Export',
            'mobile_phone' => '5559876543',
            'home_phone' => '5552223333',
            'preferred_phone_type' => 'mobile',
            'home_church_id' => $church->id,
            'last_engagement_at' => '2026-07-08 12:00:00',
        ]);
        $person->ministryProfile()->create(['primary_role' => 'pastor']);

        $csv = $this->actingAs($this->exporter())
            ->post(route('segments.ministry.bulk-export'), [
                'selection_mode' => 'explicit',
                'ids' => [$person->id],
                'export_columns' => ['id', 'name', 'full_name_reversed', 'church_name', 'phone', 'mobile_phone', 'home_phone', 'church_phone', 'last_engagement_at', 'pipedrive_url', 'not_real'],
            ])
            ->assertOk()
            ->streamedContent();

        $rows = $this->csvRows($csv);

        $this->assertSame(['ID', 'Full Name', 'Full Name Reversed', 'Church Name', 'Personal Phone', 'Mobile Phone', 'Home Phone', 'Church Phone', 'Last Engagement'], $rows[0]);
        $this->assertSame((string) $person->id, $rows[1][0]);
        $this->assertSame('Custom Export', $rows[1][1]);
        $this->assertSame('Export, Custom', $rows[1][2]);
        $this->assertSame('Export Baptist Church', $rows[1][3]);
        $this->assertSame('555-987-6543', $rows[1][4]);
        $this->assertSame('555-987-6543', $rows[1][5]);
        $this->assertSame('555-222-3333', $rows[1][6]);
        $this->assertSame('2026-07-08', $rows[1][8]);
        $this->assertStringNotContainsString('Pipedrive URL', $csv);
        $this->assertStringNotContainsString('not_real', $csv);
    }

    private function csvRows(string $csv): array
    {
        return collect(explode("\n", trim($csv)))
            ->map(fn (string $line) => str_getcsv($line))
            ->all();
    }

    private function exporter(): User
    {
        return User::factory()->withPermissions(PermissionCatalog::DATA_EXPORT)->create();
    }
}
