<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use App\Support\PermissionCatalog;
use App\Support\PersonPhone;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PhoneNumberTest extends TestCase
{
    use RefreshDatabase;

    private function peopleEditor(): User
    {
        return User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create();
    }

    public function test_us_phone_numbers_are_normalized_and_formatted(): void
    {
        $person = Person::create([
            'first_name' => 'Jane',
            'last_name' => 'Helper',
            'profile_selection' => 'none',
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

    public function test_phone_comparison_keys_safely_equate_us_country_code_numbers(): void
    {
        $this->assertSame('5035551212', PhoneNumber::comparisonKey('(503) 555-1212'));
        $this->assertSame('5035551212', PhoneNumber::comparisonKey('+1 503 555 1212'));
        $this->assertSame('+442079460958', PhoneNumber::comparisonKey('+44 20 7946 0958'));
        $this->assertNull(PhoneNumber::comparisonKey('555-1212'));
        $this->assertNull(PhoneNumber::comparisonKey('(503) 555-1212 ext 45'));
    }

    public function test_single_typed_phone_is_normalized_selected_and_materialized(): void
    {
        $person = Person::create([
            'first_name' => 'Mobile',
            'last_name' => 'Person',
            'mobile_phone' => '(503) 555-1212',
        ]);

        $this->assertSame('5035551212', $person->mobile_phone);
        $this->assertSame('503-555-1212', $person->formatted_mobile_phone);
        $this->assertSame(Person::PHONE_TYPE_MOBILE, $person->preferred_phone_type);
        $this->assertSame($person->mobile_phone, $person->phone);
        $this->assertTrue($person->hasTypedPhones());
        $this->assertFalse($person->isPhoneUnclassified());
    }

    public function test_two_typed_phones_materialize_the_preferred_number(): void
    {
        $person = Person::create([
            'first_name' => 'Typed',
            'last_name' => 'Person',
            'mobile_phone' => '503-555-1212',
            'home_phone' => '360-555-1212',
            'preferred_phone_type' => Person::PHONE_TYPE_HOME,
        ]);

        $this->assertSame('3605551212', $person->phone);
        $this->assertSame('360-555-1212', $person->formatted_home_phone);

        $person->phone = '360-555-9999';
        $person->save();

        $this->assertSame('3605559999', $person->home_phone);
        $this->assertSame('5035551212', $person->mobile_phone);
        $this->assertSame('3605559999', $person->phone);
    }

    public function test_clearing_the_legacy_phone_contract_clears_all_typed_numbers(): void
    {
        $person = Person::create([
            'first_name' => 'Typed',
            'last_name' => 'Clear',
            'mobile_phone' => '5035551212',
            'home_phone' => '3605551212',
            'preferred_phone_type' => 'mobile',
        ]);

        $person->fill(PersonPhone::compatibilityAttributes($person, null))->save();

        $this->assertNull($person->phone);
        $this->assertNull($person->mobile_phone);
        $this->assertNull($person->home_phone);
        $this->assertNull($person->preferred_phone_type);
    }

    public function test_two_typed_phones_require_a_valid_preference(): void
    {
        $this->expectException(\LogicException::class);

        Person::create([
            'first_name' => 'Invalid',
            'last_name' => 'Preference',
            'mobile_phone' => '503-555-1212',
            'home_phone' => '360-555-1212',
        ]);
    }

    public function test_legacy_phone_only_rows_remain_unclassified(): void
    {
        $person = Person::create([
            'first_name' => 'Legacy',
            'last_name' => 'Person',
            'phone' => '(503) 555-1212',
        ]);

        $this->assertSame('5035551212', $person->phone);
        $this->assertNull($person->mobile_phone);
        $this->assertNull($person->home_phone);
        $this->assertNull($person->preferred_phone_type);
        $this->assertFalse($person->hasTypedPhones());
        $this->assertTrue($person->isPhoneUnclassified());
    }

    public function test_person_contact_search_includes_both_typed_phone_fields(): void
    {
        $mobile = Person::create([
            'first_name' => 'Mobile',
            'last_name' => 'Search',
            'mobile_phone' => '503-555-1212',
        ]);
        $home = Person::create([
            'first_name' => 'Home',
            'last_name' => 'Search',
            'home_phone' => '360-555-1212',
        ]);

        $this->assertTrue(Person::searchNameContact('503555')->pluck('id')->contains($mobile->id));
        $this->assertTrue(Person::searchNameContact('360555')->pluck('id')->contains($home->id));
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
                'phone' => '(503) 555-1212',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'first_name' => 'Unsafe',
                'last_name' => 'Person',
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
        $response = $this->actingAs($this->peopleEditor())
            ->post(route('people.store'), [
                'first_name' => 'Jane',
                'last_name' => 'Helper',
                'profile_selection' => 'none',
                'phone' => '(503) 555-1212',
                'phone_international' => '0',
            ]);

        $person = Person::where('first_name', 'Jane')->firstOrFail();

        $response->assertRedirect(route('people.show', $person));
        $this->assertSame('5035551212', $person->phone);
    }

    public function test_person_form_rejects_non_ten_digit_us_phone(): void
    {
        $this->actingAs($this->peopleEditor())
            ->post(route('people.store'), [
                'first_name' => 'Jane',
                'last_name' => 'Helper',
                'profile_selection' => 'none',
                'phone' => '555-1212',
                'phone_international' => '0',
            ])
            ->assertSessionHasErrors('phone');
    }

    public function test_person_form_stores_mobile_and_home_with_a_preference(): void
    {
        $response = $this->actingAs($this->peopleEditor())
            ->post(route('people.store'), [
                'first_name' => 'Typed',
                'last_name' => 'Contact',
                'profile_selection' => 'none',
                'mobile_phone' => '503-555-1212',
                'mobile_phone_international' => '0',
                'home_phone' => '360-555-1212',
                'home_phone_international' => '0',
                'preferred_phone_type' => 'home',
            ]);

        $person = Person::where('first_name', 'Typed')->firstOrFail();

        $response->assertRedirect(route('people.show', $person));
        $this->assertSame('5035551212', $person->mobile_phone);
        $this->assertSame('3605551212', $person->home_phone);
        $this->assertSame('home', $person->preferred_phone_type);
        $this->assertSame('3605551212', $person->phone);
    }

    public function test_person_form_requires_preference_when_both_typed_numbers_are_present(): void
    {
        $this->actingAs($this->peopleEditor())
            ->post(route('people.store'), [
                'first_name' => 'Typed',
                'last_name' => 'Contact',
                'profile_selection' => 'none',
                'mobile_phone' => '503-555-1212',
                'mobile_phone_international' => '0',
                'home_phone' => '360-555-1212',
                'home_phone_international' => '0',
            ])
            ->assertSessionHasErrors('preferred_phone_type');
    }

    public function test_profile_phone_editor_classifies_a_legacy_number(): void
    {
        $person = Person::create([
            'first_name' => 'Legacy',
            'last_name' => 'Contact',
            'phone' => '5035551212',
        ]);

        $this->actingAs($this->peopleEditor())
            ->patch(route('people.profile.fields.update', [$person, 'phone']), [
                'mobile_phone' => '503-555-1212',
                'mobile_phone_international' => '0',
                'home_phone' => '',
                'home_phone_international' => '0',
            ])
            ->assertOk();

        $person->refresh();
        $this->assertSame('5035551212', $person->mobile_phone);
        $this->assertSame('mobile', $person->preferred_phone_type);
        $this->assertFalse($person->isPhoneUnclassified());
    }

    public function test_phone_editor_starts_with_one_simple_unclassified_row(): void
    {
        $person = Person::create([
            'first_name' => 'Legacy',
            'last_name' => 'Editor',
            'phone' => '5035551212',
        ]);

        $this->actingAs($this->peopleEditor())
            ->get(route('people.profile.fields.edit', [$person, 'phone']))
            ->assertOk()
            ->assertSee('Phone number')
            ->assertSee('Cell')
            ->assertSee('Home')
            ->assertSee('Add another number')
            ->assertSee('Remove this phone number')
            ->assertDontSee('Unclassified phone:')
            ->assertDontSee('Remove second number')
            ->assertDontSee('Preferred phone');
    }

    public function test_phone_editor_keeps_one_number_unclassified_when_no_type_is_selected(): void
    {
        $person = Person::create(['first_name' => 'One', 'last_name' => 'Number']);

        $this->actingAs($this->peopleEditor())
            ->patch(route('people.profile.fields.update', [$person, 'phone']), [
                'phones' => [[
                    'number' => '503-555-1212',
                    'type' => '',
                    'international' => '0',
                ]],
                'preferred_phone_index' => 0,
                'phone_editor_submitted' => '1',
            ])
            ->assertOk();

        $person->refresh();
        $this->assertSame('5035551212', $person->phone);
        $this->assertNull($person->mobile_phone);
        $this->assertNull($person->home_phone);
        $this->assertTrue($person->isPhoneUnclassified());
    }

    public function test_phone_editor_maps_two_rows_and_the_selected_preference(): void
    {
        $person = Person::create(['first_name' => 'Two', 'last_name' => 'Numbers']);

        $this->actingAs($this->peopleEditor())
            ->patch(route('people.profile.fields.update', [$person, 'phone']), [
                'phones' => [
                    ['number' => '503-555-1212', 'type' => 'mobile', 'international' => '0'],
                    ['number' => '360-555-1212', 'type' => 'home', 'international' => '0'],
                ],
                'preferred_phone_index' => 1,
                'phone_editor_submitted' => '1',
            ])
            ->assertOk();

        $person->refresh();
        $this->assertSame('5035551212', $person->mobile_phone);
        $this->assertSame('3605551212', $person->home_phone);
        $this->assertSame('home', $person->preferred_phone_type);
        $this->assertSame('3605551212', $person->phone);
    }

    public function test_phone_editor_requires_distinct_types_for_two_numbers(): void
    {
        $person = Person::create(['first_name' => 'Invalid', 'last_name' => 'Types']);

        $this->actingAs($this->peopleEditor())
            ->patch(route('people.profile.fields.update', [$person, 'phone']), [
                'phones' => [
                    ['number' => '503-555-1212', 'type' => 'mobile', 'international' => '0'],
                    ['number' => '360-555-1212', 'type' => 'mobile', 'international' => '0'],
                ],
                'preferred_phone_index' => 0,
                'phone_editor_submitted' => '1',
            ])
            ->assertStatus(422)
            ->assertSee('Two phone numbers must be one Cell and one Home.');

        $this->assertNull($person->fresh()->phone);
    }

    public function test_clearing_the_only_visible_phone_row_removes_all_numbers(): void
    {
        $person = Person::create([
            'first_name' => 'Clear',
            'last_name' => 'Editor',
            'mobile_phone' => '5035551212',
        ]);

        $this->actingAs($this->peopleEditor())
            ->patch(route('people.profile.fields.update', [$person, 'phone']), [
                'preferred_phone_index' => 0,
                'phone_editor_submitted' => '1',
            ])
            ->assertOk();

        $person->refresh();
        $this->assertNull($person->phone);
        $this->assertNull($person->mobile_phone);
        $this->assertNull($person->home_phone);
    }

    public function test_removing_the_preferred_card_makes_the_remaining_number_preferred(): void
    {
        $person = Person::create([
            'first_name' => 'Remove',
            'last_name' => 'Preferred',
            'mobile_phone' => '5035551212',
            'home_phone' => '3605551212',
            'preferred_phone_type' => 'mobile',
        ]);

        $this->actingAs($this->peopleEditor())
            ->patch(route('people.profile.fields.update', [$person, 'phone']), [
                'phones' => [
                    1 => ['number' => '360-555-1212', 'type' => 'home', 'international' => '0'],
                ],
                'preferred_phone_index' => 1,
                'phone_editor_submitted' => '1',
            ])
            ->assertOk();

        $person->refresh();
        $this->assertNull($person->mobile_phone);
        $this->assertSame('3605551212', $person->home_phone);
        $this->assertSame('home', $person->preferred_phone_type);
        $this->assertSame('3605551212', $person->phone);
    }

    public function test_person_profile_places_phone_type_after_number_and_labels_related_church_phone_separately(): void
    {
        $church = Church::create(['name' => 'Profile Church', 'phone' => '3605551212']);
        $person = Person::create([
            'first_name' => 'Typed',
            'last_name' => 'Contact',
            'home_church_id' => $church->id,
            'mobile_phone' => '5035551212',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('people.show', $person))
            ->assertOk()
            ->assertSeeInOrder(['503-555-1212', 'Cell'])
            ->assertDontSee('Cell:')
            ->assertSee('Church phone: 360-555-1212');
    }

    public function test_church_profile_and_drawer_label_the_church_phone_after_the_number(): void
    {
        $church = Church::create(['name' => 'Phone Label Church', 'phone' => '3605551212']);
        $user = User::factory()->withPermissions(PermissionCatalog::CHURCHES_VIEW)->create();

        $this->actingAs($user)
            ->get(route('churches.show', $church))
            ->assertOk()
            ->assertSee('360-555-1212</a>', false)
            ->assertSee('>Church</span>', false);

        $this->actingAs($user)
            ->get(route('churches.drawer', $church))
            ->assertOk()
            ->assertSee('360-555-1212</a>', false)
            ->assertSee('>Church</span>', false);
    }

    public function test_preferred_phone_uses_a_star_tooltip_in_profile_drawer_and_editor(): void
    {
        $person = Person::create([
            'first_name' => 'Preferred',
            'last_name' => 'Star',
            'mobile_phone' => '5035551212',
            'home_phone' => '3605551212',
            'preferred_phone_type' => 'mobile',
        ]);
        $user = $this->peopleEditor();

        $this->actingAs($user)
            ->get(route('people.show', $person))
            ->assertOk()
            ->assertSee('title="Preferred"', false)
            ->assertSee('aria-label="Preferred"', false)
            ->assertDontSee('>Preferred</span>', false);

        $this->actingAs($user)
            ->get(route('people.drawer', $person))
            ->assertOk()
            ->assertSee('title="Preferred"', false)
            ->assertSee('aria-label="Preferred"', false)
            ->assertDontSee('>Preferred</span>', false);

        $this->actingAs($user)
            ->get(route('people.profile.fields.edit', [$person, 'phone']))
            ->assertOk()
            ->assertSee("'Preferred' : 'Make preferred'", false)
            ->assertSee(':title="preferredPhone === 0 ? \'Preferred\' : \'Make preferred\'"', false)
            ->assertDontSee('x-text="preferredPhone === 0', false);
    }

    public function test_church_form_allows_international_phone_when_flagged(): void
    {
        $response = $this->actingAs(User::factory()->withPermissions(PermissionCatalog::CHURCHES_EDIT)->create())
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
