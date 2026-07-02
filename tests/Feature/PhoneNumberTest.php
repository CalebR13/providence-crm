<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PhoneNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_us_phone_numbers_are_normalized_and_formatted(): void
    {
        $person = Person::create([
            'first_name' => 'Jane',
            'last_name' => 'Helper',
            'relationship_status' => 'never_attended',
            'phone' => '(503) 555-1212',
        ]);

        $this->assertSame('5035551212', $person->phone);
        $this->assertSame('503-555-1212', $person->formatted_phone);
        $this->assertSame('503-555-1212', PhoneNumber::format('5035551212'));
    }

    public function test_international_phone_numbers_are_stored_with_plus_prefix(): void
    {
        $this->assertSame('+442079460958', PhoneNumber::normalize('+44 20 7946 0958', true));
        $this->assertSame('+442079460958', PhoneNumber::normalize('44 20 7946 0958', true));
        $this->assertSame('+442079460958', PhoneNumber::format('+442079460958'));
    }

    public function test_batch_normalization_handles_us_international_and_unsafe_legacy_values(): void
    {
        $this->assertSame('5035551212', PhoneNumber::normalizeForStorage('(503) 555-1212'));
        $this->assertSame('5035551212', PhoneNumber::normalizeForStorage('1 (503) 555-1212'));
        $this->assertSame('5035551212', PhoneNumber::normalizeForStorage('+1 503 555 1212'));
        $this->assertSame('+442079460958', PhoneNumber::normalizeForStorage('+44 20 7946 0958'));
        $this->assertSame('+442079460958', PhoneNumber::normalizeForStorage('44 20 7946 0958'));
        $this->assertSame('555-1212', PhoneNumber::normalizeForStorage('555-1212'));
        $this->assertSame('(503) 555-1212 ext 45', PhoneNumber::normalizeForStorage('(503) 555-1212 ext 45'));
        $this->assertSame('1234567890123456', PhoneNumber::normalizeForStorage('1234567890123456'));
    }

    public function test_phone_backfill_migration_normalizes_existing_people_and_church_numbers(): void
    {
        DB::table('people')->insert([
            [
                'first_name' => 'Raw',
                'last_name' => 'Person',
                'relationship_status' => 'never_attended',
                'phone' => '(503) 555-1212',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'first_name' => 'Unsafe',
                'last_name' => 'Person',
                'relationship_status' => 'never_attended',
                'phone' => '555-1212',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('churches')->insert([
            'name' => 'International Church',
            'phone' => '+44 20 7946 0958',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = include database_path('migrations/2026_07_02_000500_normalize_existing_phone_numbers.php');
        $migration->up();

        $this->assertDatabaseHas('people', [
            'first_name' => 'Raw',
            'phone' => '5035551212',
        ]);
        $this->assertDatabaseHas('people', [
            'first_name' => 'Unsafe',
            'phone' => '555-1212',
        ]);
        $this->assertDatabaseHas('churches', [
            'name' => 'International Church',
            'phone' => '+442079460958',
        ]);
    }

    public function test_person_form_stores_default_us_phone_as_ten_digits(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->post(route('people.store'), [
                'first_name' => 'Jane',
                'last_name' => 'Helper',
                'relationship_status' => 'never_attended',
                'phone' => '503-555-1212',
                'phone_international' => '0',
            ]);

        $person = Person::where('first_name', 'Jane')->firstOrFail();

        $response->assertRedirect(route('people.show', $person));
        $this->assertSame('5035551212', $person->phone);
    }

    public function test_person_form_rejects_non_ten_digit_us_phone(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('people.store'), [
                'first_name' => 'Jane',
                'last_name' => 'Helper',
                'relationship_status' => 'never_attended',
                'phone' => '555-1212',
                'phone_international' => '0',
            ])
            ->assertSessionHasErrors('phone');
    }

    public function test_church_form_allows_international_phone_when_flagged(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->post(route('churches.store'), [
                'name' => 'International Baptist Church',
                'phone' => '+44 20 7946 0958',
                'phone_international' => '1',
            ]);

        $church = Church::where('name', 'International Baptist Church')->firstOrFail();

        $response->assertRedirect(route('churches.show', $church));
        $this->assertSame('+442079460958', $church->phone);
        $this->assertSame('+442079460958', $church->formatted_phone);
    }
}
