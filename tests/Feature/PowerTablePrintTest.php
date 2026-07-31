<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PowerTablePrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_print_view_includes_title_filters_count_and_landscape_orientation_for_wide_tables(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->get(route('people.index', [
                'search' => 'Ada',
                'columns' => ['name', 'profiles', 'tags', 'home_church', 'email', 'phone'],
            ]));

        $response->assertOk()
            ->assertSee('People')
            ->assertSee('Dense contact directory for filtering, scanning, and follow-up.')
            ->assertSee('Filters:')
            ->assertSee('Search: Ada')
            ->assertSee('shown of')
            ->assertSee('data-crm-print-orientation="landscape"', false);
    }

    public function test_people_print_view_keeps_portrait_as_the_default_for_narrow_tables(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->get(route('people.index', [
                'columns' => ['name', 'email'],
            ]));

        $response->assertOk()
            ->assertDontSee('data-crm-print-orientation="landscape"', false)
            ->assertSee('data-selectable="true"', false)
            ->assertSee('crm-print-header', false);
    }
}
