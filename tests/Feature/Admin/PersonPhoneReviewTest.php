<?php

namespace Tests\Feature\Admin;

use App\Models\Church;
use App\Models\Person;
use App\Models\PersonPhoneReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PersonPhoneReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_phone_review_routes_require_system_admin(): void
    {
        $person = Person::create(['first_name' => 'Protected', 'last_name' => 'Person', 'phone' => '5551112222']);
        $this->artisan('phone:inventory-reviews', ['--apply' => true])->assertSuccessful();
        $review = $person->phoneReviews()->firstOrFail();
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.data-quality.phone-reviews.index'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.data-quality.phone-reviews.refresh'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.data-quality.phone-reviews.review', $review), ['decision' => 'mobile'])->assertForbidden();
    }

    public function test_inventory_is_dry_run_by_default_and_apply_is_idempotent(): void
    {
        $church = Church::create(['name' => 'Exact Baptist Church', 'phone' => '555-111-2222']);
        $person = Person::create(['first_name' => 'Exact', 'last_name' => 'Match', 'phone' => '5551112222', 'home_church_id' => $church->id]);

        $this->artisan('phone:inventory-reviews')->assertSuccessful();
        $this->assertDatabaseCount('person_phone_reviews', 0);

        $this->artisan('phone:inventory-reviews', ['--apply' => true])->assertSuccessful();
        $this->artisan('phone:inventory-reviews', ['--apply' => true])->assertSuccessful();

        $this->assertDatabaseCount('person_phone_reviews', 1);
        $review = $person->phoneReviews()->firstOrFail();
        $this->assertSame([$church->id], $review->evidence['exact_church_match_ids']);
        $this->assertSame('5551112222', $person->fresh()->phone);
        $this->assertSame('5551112222', $church->fresh()->phone);

        $this->actingAs($this->systemAdmin())
            ->get(route('admin.data-quality.phone-reviews.index'))
            ->assertOk()
            ->assertSee('Exact linked church match')
            ->assertSee('Exact Baptist Church');
    }

    public function test_admin_can_classify_mobile_and_shared_phone_numbers(): void
    {
        $admin = $this->systemAdmin();
        $mobilePerson = Person::create(['first_name' => 'Mobile', 'last_name' => 'Person', 'phone' => '5551112222']);
        $church = Church::create(['name' => 'Shared Baptist Church']);
        $sharedPerson = Person::create(['first_name' => 'Shared', 'last_name' => 'Person', 'phone' => '5553334444', 'home_church_id' => $church->id]);
        $this->artisan('phone:inventory-reviews', ['--apply' => true])->assertSuccessful();

        $this->actingAs($admin)
            ->post(route('admin.data-quality.phone-reviews.review', $mobilePerson->phoneReviews()->firstOrFail()), ['decision' => 'mobile', 'notes' => 'Confirmed mobile.'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->post(route('admin.data-quality.phone-reviews.review', $sharedPerson->phoneReviews()->firstOrFail()), [
                'decision' => 'shared',
                'phone_type' => 'home',
                'selected_church_id' => $church->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $mobilePerson->refresh();
        $sharedPerson->refresh();
        $this->assertSame('5551112222', $mobilePerson->mobile_phone);
        $this->assertSame('mobile', $mobilePerson->preferred_phone_type);
        $this->assertSame('5551112222', $mobilePerson->phone);
        $this->assertSame('5553334444', $sharedPerson->home_phone);
        $this->assertSame('home', $sharedPerson->preferred_phone_type);
        $this->assertSame('5553334444', $sharedPerson->phone);
        $this->assertSame('5553334444', $church->fresh()->phone);
        $this->assertDatabaseHas('person_phone_reviews', [
            'person_id' => $mobilePerson->id,
            'status' => PersonPhoneReview::STATUS_REVIEWED,
            'decision' => 'mobile',
            'reviewed_by' => $admin->id,
            'notes' => 'Confirmed mobile.',
        ]);
    }

    public function test_church_only_moves_phone_to_selected_linked_blank_church(): void
    {
        $admin = $this->systemAdmin();
        $church = Church::create(['name' => 'Blank Phone Baptist Church']);
        $person = Person::create(['first_name' => 'Church', 'last_name' => 'Only', 'phone' => '5551112222', 'home_church_id' => $church->id]);
        $this->artisan('phone:inventory-reviews', ['--apply' => true])->assertSuccessful();

        $this->actingAs($admin)->post(route('admin.data-quality.phone-reviews.review', $person->phoneReviews()->firstOrFail()), [
            'decision' => 'church_only',
            'selected_church_id' => $church->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNull($person->fresh()->phone);
        $this->assertSame('5551112222', $church->fresh()->phone);
        $this->assertDatabaseHas('person_phone_reviews', ['person_id' => $person->id, 'decision' => 'church_only', 'selected_church_id' => $church->id]);
    }

    public function test_church_only_conflict_changes_nothing_and_leaves_review_pending(): void
    {
        $admin = $this->systemAdmin();
        $church = Church::create(['name' => 'Conflict Baptist Church', 'phone' => '5559990000']);
        $person = Person::create(['first_name' => 'Safe', 'last_name' => 'Conflict', 'phone' => '5551112222', 'home_church_id' => $church->id]);
        $this->artisan('phone:inventory-reviews', ['--apply' => true])->assertSuccessful();
        $review = $person->phoneReviews()->firstOrFail();

        $this->actingAs($admin)->post(route('admin.data-quality.phone-reviews.review', $review), [
            'decision' => 'church_only',
            'selected_church_id' => $church->id,
        ])->assertRedirect()->assertSessionHasErrors('selected_church_id');

        $this->assertSame('5551112222', $person->fresh()->phone);
        $this->assertSame('5559990000', $church->fresh()->phone);
        $this->assertSame(PersonPhoneReview::STATUS_PENDING, $review->fresh()->status);
        $this->assertNull($review->decision);
    }

    public function test_church_only_rejects_a_different_legacy_church_phone(): void
    {
        $church = Church::create(['name' => 'Legacy Conflict Church', 'phone' => '555-1212']);
        $person = Person::create(['first_name' => 'Legacy', 'last_name' => 'Conflict', 'phone' => '5551112222', 'home_church_id' => $church->id]);
        $this->artisan('phone:inventory-reviews', ['--apply' => true])->assertSuccessful();

        $this->actingAs($this->systemAdmin())->post(route('admin.data-quality.phone-reviews.review', $person->phoneReviews()->firstOrFail()), [
            'decision' => 'church_only',
            'selected_church_id' => $church->id,
        ])->assertSessionHasErrors('selected_church_id');

        $this->assertSame('5551112222', $person->fresh()->phone);
        $this->assertSame('5551212', $church->fresh()->phone);
    }

    public function test_changed_person_phone_marks_review_stale(): void
    {
        $person = Person::create(['first_name' => 'Changed', 'last_name' => 'Phone', 'phone' => '5551112222']);
        $this->artisan('phone:inventory-reviews', ['--apply' => true])->assertSuccessful();
        $review = $person->phoneReviews()->firstOrFail();
        $person->update(['phone' => '5553334444']);

        $this->actingAs($this->systemAdmin())
            ->post(route('admin.data-quality.phone-reviews.review', $review), ['decision' => 'mobile'])
            ->assertSessionHasErrors('decision');

        $this->assertSame(PersonPhoneReview::STATUS_STALE, $review->fresh()->status);
    }

    public function test_review_audit_survives_person_deletion(): void
    {
        $person = Person::create(['first_name' => 'Audit', 'last_name' => 'Person', 'phone' => '5551112222']);
        $this->artisan('phone:inventory-reviews', ['--apply' => true])->assertSuccessful();
        $review = $person->phoneReviews()->firstOrFail();

        $person->delete();

        $this->assertDatabaseHas('person_phone_reviews', [
            'id' => $review->id,
            'person_id' => null,
            'phone_snapshot' => '5551112222',
        ]);
        $this->assertSame('Audit Person', $review->fresh()->person_snapshot['name']);
    }

    protected function systemAdmin(): User
    {
        Role::findOrCreate('system_admin');
        $user = User::factory()->create();
        $user->assignRole('system_admin');

        return $user;
    }
}
