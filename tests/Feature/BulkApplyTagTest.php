<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\Tag;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BulkApplyTagTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_bulk_apply_tag_handles_explicit_selection_without_duplicate_pivots(): void
    {
        $tag = $this->tag('Follow Up');
        $first = $this->person('Tag', 'Existing');
        $second = $this->person('Tag', 'New');
        $unselected = $this->person('Tag', 'Unselected');

        $first->tags()->attach($tag, ['source' => 'manual']);

        $this->actingAs($this->peopleEditor())
            ->post(route('people.bulk-apply-tag'), [
                'selection_mode' => 'explicit',
                'ids' => [$first->id, $second->id],
                'bulk_tag_id' => $tag->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Applied Follow Up to 2 people.');

        $this->assertDatabaseHas('taggables', [
            'tag_id' => $tag->id,
            'taggable_type' => Person::class,
            'taggable_id' => $first->id,
            'source' => 'manual',
        ]);
        $this->assertDatabaseHas('taggables', [
            'tag_id' => $tag->id,
            'taggable_type' => Person::class,
            'taggable_id' => $second->id,
            'source' => 'bulk',
        ]);
        $this->assertDatabaseMissing('taggables', [
            'tag_id' => $tag->id,
            'taggable_type' => Person::class,
            'taggable_id' => $unselected->id,
        ]);
        $this->assertSame(2, DB::table('taggables')->where('tag_id', $tag->id)->count());
    }

    public function test_people_bulk_apply_tag_uses_filtered_all_selection_and_rejects_inactive_tags(): void
    {
        $activeTag = $this->tag('Filtered People');
        $inactiveTag = $this->tag('Inactive People', Tag::STATUS_INACTIVE);
        $included = $this->person('Filtered', 'Included');
        $excluded = $this->person('Filtered', 'Excluded');
        $outside = $this->person('Other', 'Person');

        $this->actingAs($this->peopleEditor())
            ->post(route('people.bulk-apply-tag'), [
                'selection_mode' => 'all',
                'search' => 'Filtered',
                'exclude_ids' => [$excluded->id],
                'bulk_tag_id' => $activeTag->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Applied Filtered People to 1 person.');

        $this->assertTagged($included, $activeTag);
        $this->assertNotTagged($excluded, $activeTag);
        $this->assertNotTagged($outside, $activeTag);

        $this->actingAs($this->peopleEditor())
            ->post(route('people.bulk-apply-tag'), [
                'selection_mode' => 'explicit',
                'ids' => [$outside->id],
                'bulk_tag_id' => $inactiveTag->id,
            ])
            ->assertSessionHasErrors('bulk_tag_id');

        $this->assertNotTagged($outside, $inactiveTag);
    }

    public function test_bulk_apply_tag_action_renders_on_people_and_segment_tables(): void
    {
        $personTag = $this->tag('Table Action Tag', Tag::STATUS_ACTIVE, Tag::SCOPE_PERSON);
        $recruitingTag = $this->tag('Recruiting Table Tag', Tag::STATUS_ACTIVE, Tag::SCOPE_RECRUITING);
        $ministryTag = $this->tag('Ministry Table Tag', Tag::STATUS_ACTIVE, Tag::SCOPE_MINISTRY);
        $speakerTag = $this->tag('Speaker Table Tag', Tag::STATUS_ACTIVE, Tag::SCOPE_GUEST_SPEAKER);
        $this->person('Directory', 'Person');
        $recruit = $this->person('Recruiting', 'Person');
        $recruit->recruitingProfile()->create(['engagement_stage' => 'engaged']);
        $minister = $this->person('Ministry', 'Person');
        $minister->ministryProfile()->create(['primary_role' => 'pastor']);
        $speaker = $this->person('Speaker', 'Person');
        $speaker->guestSpeakerProfile()->create(['bio' => 'Conference speaker']);
        $user = $this->peopleEditor();

        collect([
            route('people.index') => [route('people.bulk-apply-tag', [], false), $personTag->name],
            route('recruiting.index') => [route('recruiting.bulk-apply-tag', [], false), $recruitingTag->name],
            route('segments.ministry.index') => [route('segments.ministry.bulk-apply-tag', [], false), $ministryTag->name],
            route('segments.guest-speakers.index') => [route('segments.guest-speakers.bulk-apply-tag', [], false), $speakerTag->name],
        ])->each(function (array $expected, string $indexRoute) use ($user): void {
            [$bulkRoute, $tagName] = $expected;
            $response = $this->actingAs($user)
                ->get($indexRoute)
                ->assertOk()
                ->assertSee('Apply tag')
                ->assertSee($tagName);

            $this->assertStringContainsString($bulkRoute, str_replace('\/', '/', $response->getContent()));
        });

        $response = $this->actingAs($user)
            ->get(route('recruiting.index'))
            ->assertOk()
            ->assertSee('Change stage')
            ->assertSee('Change Stage');

        $this->assertStringContainsString(route('recruiting.bulk-stage', [], false), str_replace('\/', '/', $response->getContent()));
    }

    public function test_recruiting_bulk_apply_tag_uses_filtered_all_selection_with_exclusions(): void
    {
        $tag = $this->tag('Recruiting Follow Up', Tag::STATUS_ACTIVE, Tag::SCOPE_RECRUITING);
        $first = $this->person('Engaged', 'One');
        $first->recruitingProfile()->create(['engagement_stage' => 'engaged']);
        $second = $this->person('Engaged', 'Two');
        $second->recruitingProfile()->create(['engagement_stage' => 'engaged']);
        $excluded = $this->person('Engaged', 'Excluded');
        $excluded->recruitingProfile()->create(['engagement_stage' => 'engaged']);
        $otherStage = $this->person('Aware', 'Prospect');
        $otherStage->recruitingProfile()->create(['engagement_stage' => 'aware']);

        $this->actingAs($this->peopleEditor())
            ->post(route('recruiting.bulk-apply-tag'), [
                'selection_mode' => 'all',
                'interest_levels' => ['Engaged'],
                'exclude_ids' => [$excluded->id],
                'bulk_tag_id' => $tag->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Applied Recruiting Follow Up to 2 people.');

        $this->assertProfileTagged($first->recruitingProfile, $tag);
        $this->assertProfileTagged($second->recruitingProfile, $tag);
        $this->assertProfileNotTagged($excluded->recruitingProfile, $tag);
        $this->assertProfileNotTagged($otherStage->recruitingProfile, $tag);
    }

    public function test_ministry_bulk_apply_tag_is_scoped_to_ministry_people(): void
    {
        $tag = $this->tag('Ministry Call', Tag::STATUS_ACTIVE, Tag::SCOPE_MINISTRY);
        $minister = $this->person('Ministry', 'Worker');
        $minister->ministryProfile()->create(['primary_role' => 'pastor']);
        $notMinister = $this->person('Directory', 'Only');

        $this->actingAs($this->peopleEditor())
            ->post(route('segments.ministry.bulk-apply-tag'), [
                'selection_mode' => 'explicit',
                'ids' => [$minister->id, $notMinister->id],
                'bulk_tag_id' => $tag->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Applied Ministry Call to 1 person.');

        $this->assertProfileTagged($minister->ministryProfile, $tag);
        $this->assertProfileNotTagged($notMinister->ministryProfile, $tag);
    }

    public function test_guest_speaker_bulk_apply_tag_is_scoped_to_guest_speakers(): void
    {
        $tag = $this->tag('Speaker Follow Up', Tag::STATUS_ACTIVE, Tag::SCOPE_GUEST_SPEAKER);
        $speaker = $this->person('Guest', 'Speaker');
        $speaker->guestSpeakerProfile()->create(['bio' => 'Conference speaker']);
        $notSpeaker = $this->person('Directory', 'Contact');

        $this->actingAs($this->peopleEditor())
            ->post(route('segments.guest-speakers.bulk-apply-tag'), [
                'selection_mode' => 'explicit',
                'ids' => [$speaker->id, $notSpeaker->id],
                'bulk_tag_id' => $tag->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Applied Speaker Follow Up to 1 person.');

        $this->assertProfileTagged($speaker->guestSpeakerProfile, $tag);
        $this->assertProfileNotTagged($notSpeaker->guestSpeakerProfile, $tag);
    }

    private function person(string $firstName, string $lastName): Person
    {
        return Person::create([
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);
    }

    private function peopleEditor(): User
    {
        return User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create();
    }

    private function tag(string $name, string $status = Tag::STATUS_ACTIVE, string $scope = Tag::SCOPE_PERSON): Tag
    {
        return Tag::create([
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'status' => $status,
            'type' => $scope,
        ]);
    }

    private function assertTagged(Person $person, Tag $tag): void
    {
        $this->assertDatabaseHas('taggables', [
            'tag_id' => $tag->id,
            'taggable_type' => Person::class,
            'taggable_id' => $person->id,
        ]);
    }

    private function assertNotTagged(Person $person, Tag $tag): void
    {
        $this->assertDatabaseMissing('taggables', [
            'tag_id' => $tag->id,
            'taggable_type' => Person::class,
            'taggable_id' => $person->id,
        ]);
    }

    private function assertProfileTagged(mixed $profile, Tag $tag): void
    {
        $this->assertNotNull($profile);
        $this->assertDatabaseHas('taggables', [
            'tag_id' => $tag->id,
            'taggable_type' => $profile::class,
            'taggable_id' => $profile->id,
        ]);
    }

    private function assertProfileNotTagged(mixed $profile, Tag $tag): void
    {
        if (! $profile) {
            return;
        }

        $this->assertDatabaseMissing('taggables', [
            'tag_id' => $tag->id,
            'taggable_type' => $profile::class,
            'taggable_id' => $profile->id,
        ]);
    }
}
