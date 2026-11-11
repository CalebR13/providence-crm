<?php

namespace Tests\Feature;

use App\Models\EmailBroadcast;
use App\Models\EmailBroadcastRecipient;
use App\Models\EmailTemplate;
use App\Models\Person;
use App\Models\SegmentScope;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailBroadcastAudienceCaptureTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_explicit_selection_captures_a_draft_and_redirects_to_compose(): void
    {
        $first = $this->person('Explicit', 'One');
        $second = $this->person('Explicit', 'Two');
        $this->person('Explicit', 'Unselected');
        $user = $this->broadcaster();

        $response = $this->actingAs($user)
            ->post(route('people.bulk-broadcast'), [
                'selection_mode' => 'explicit',
                'ids' => [$second->id, $first->id, $first->id],
            ])
            ->assertSessionHasNoErrors();

        $broadcast = EmailBroadcast::query()->sole();
        $response
            ->assertRedirect(route('broadcasts.edit', $broadcast))
            ->assertSessionHas('status', 'Captured 2 people. Choose a template, preview, and send a test.');

        $this->assertSame(EmailBroadcast::STATUS_DRAFT, $broadcast->status);
        $this->assertSame(EmailBroadcast::SOURCE_PEOPLE, $broadcast->audience_source);
        $this->assertSame(['2 selected people'], $broadcast->audience_summary);
        $this->assertSame($user->id, (int) $broadcast->created_by);
        $this->assertSame(2, $broadcast->recipient_count);
        $this->assertNotNull($broadcast->audience_captured_at);
        $this->assertStringStartsWith('Untitled broadcast – People – ', $broadcast->name);
        $this->assertNull($broadcast->email_template_id);

        $recipients = $broadcast->recipients()->orderBy('person_id')->get();
        $this->assertSame([$first->id, $second->id], $recipients->pluck('person_id')->map(fn ($id) => (int) $id)->all());
        $this->assertTrue($recipients->every(fn (EmailBroadcastRecipient $recipient) => $recipient->status === EmailBroadcastRecipient::STATUS_PENDING));
        $this->assertSame(2, $recipients->pluck('unsubscribe_token')->unique()->count());
        $this->assertTrue($recipients->every(fn (EmailBroadcastRecipient $recipient) => strlen($recipient->unsubscribe_token) === 40));
    }

    public function test_people_all_selection_applies_filters_exclusions_and_filter_labels(): void
    {
        $included = $this->person('Filtered', 'Included');
        $excluded = $this->person('Filtered', 'Excluded');
        $this->person('Other', 'Person');

        $this->actingAs($this->broadcaster())
            ->post(route('people.bulk-broadcast'), [
                'selection_mode' => 'all',
                'search' => 'Filtered',
                'exclude_ids' => [$excluded->id],
                'filter_labels' => ['Search: Filtered', '', ['nested']],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $broadcast = EmailBroadcast::query()->sole();
        $this->assertSame([$included->id], $broadcast->recipients()->pluck('person_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(['Search: Filtered', 'Excluded 1'], $broadcast->audience_summary);
        $this->assertSame(1, $broadcast->recipient_count);
    }

    public function test_all_selection_without_filter_labels_falls_back_to_a_generic_summary(): void
    {
        $this->person('Anyone', 'Here');

        $this->actingAs($this->broadcaster())
            ->post(route('people.bulk-broadcast'), ['selection_mode' => 'all'])
            ->assertRedirect();

        $this->assertSame(['All matching people'], EmailBroadcast::query()->sole()->audience_summary);
    }

    public function test_recruiting_all_selection_respects_recruiting_filters(): void
    {
        $first = $this->recruit('Engaged', 'One', 'engaged');
        $second = $this->recruit('Engaged', 'Two', 'engaged');
        $excluded = $this->recruit('Engaged', 'Excluded', 'engaged');
        $this->recruit('Aware', 'Prospect', 'aware');
        $this->person('Not', 'Recruit');

        $this->actingAs($this->broadcaster())
            ->post(route('recruiting.bulk-broadcast'), [
                'selection_mode' => 'all',
                'interest_levels' => ['Engaged'],
                'exclude_ids' => [$excluded->id],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $broadcast = EmailBroadcast::query()->sole();
        $this->assertSame(EmailBroadcast::SOURCE_RECRUITING, $broadcast->audience_source);
        $this->assertSame(
            [$first->id, $second->id],
            $broadcast->recipients()->orderBy('person_id')->pluck('person_id')->map(fn ($id) => (int) $id)->all(),
        );
    }

    public function test_guest_speaker_capture_handles_metric_subqueries(): void
    {
        $speaker = $this->person('Guest', 'Speaker');
        $speaker->guestSpeakerProfile()->create(['bio' => 'Conference speaker']);
        $this->person('Directory', 'Contact');

        $this->actingAs($this->broadcaster())
            ->post(route('segments.guest-speakers.bulk-broadcast'), ['selection_mode' => 'all'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $broadcast = EmailBroadcast::query()->sole();
        $this->assertSame(EmailBroadcast::SOURCE_GUEST_SPEAKERS, $broadcast->audience_source);
        $this->assertSame([$speaker->id], $broadcast->recipients()->pluck('person_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_capture_requires_the_broadcast_permission(): void
    {
        $person = $this->person('No', 'Permission');

        $this->actingAs(User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create())
            ->post(route('people.bulk-broadcast'), ['selection_mode' => 'explicit', 'ids' => [$person->id]])
            ->assertForbidden();

        $this->actingAs(User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create())
            ->post(route('recruiting.bulk-broadcast'), ['selection_mode' => 'all'])
            ->assertForbidden();

        $this->assertSame(0, EmailBroadcast::query()->count());
    }

    public function test_people_capture_only_includes_people_the_user_can_see(): void
    {
        $visible = $this->person('Visible', 'Contact');
        $hidden = $this->recruit('Hidden', 'Recruit', 'engaged');
        $user = $this->broadcaster();
        $user->syncSegmentScopes([SegmentScope::ACADEMIC]);

        $this->actingAs($user->fresh())
            ->post(route('people.bulk-broadcast'), [
                'selection_mode' => 'explicit',
                'ids' => [$visible->id, $hidden->id],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame([$visible->id], EmailBroadcast::query()->sole()->recipients()->pluck('person_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_empty_and_oversized_selections_are_rejected(): void
    {
        $first = $this->person('Cap', 'One');
        $second = $this->person('Cap', 'Two');
        $this->person('Cap', 'Three');
        config(['email_broadcasts.max_recipients' => 2]);

        $this->actingAs($this->broadcaster())
            ->from(route('people.index'))
            ->post(route('people.bulk-broadcast'), ['selection_mode' => 'all', 'search' => 'Cap'])
            ->assertRedirect(route('people.index'))
            ->assertSessionHasErrors(['broadcast' => 'A broadcast can include at most 2 people. 3 are selected; narrow the list and try again.']);

        $this->actingAs($this->broadcaster())
            ->from(route('people.index'))
            ->post(route('people.bulk-broadcast'), ['selection_mode' => 'all', 'search' => 'Nobody matches'])
            ->assertRedirect(route('people.index'))
            ->assertSessionHasErrors(['broadcast' => 'Select at least one person to email.']);

        $this->actingAs($this->broadcaster())
            ->from(route('people.index'))
            ->post(route('people.bulk-broadcast'), ['selection_mode' => 'explicit'])
            ->assertRedirect(route('people.index'))
            ->assertSessionHasErrors(['selection' => 'Select at least one person.']);

        $this->assertSame(0, EmailBroadcast::query()->count());
        $this->assertSame(0, EmailBroadcastRecipient::query()->count());

        $this->actingAs($this->broadcaster())
            ->post(route('people.bulk-broadcast'), ['selection_mode' => 'explicit', 'ids' => [$first->id, $second->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, EmailBroadcast::query()->sole()->recipient_count);
    }

    public function test_capture_preselects_the_most_recently_updated_active_template(): void
    {
        $person = $this->person('Template', 'Person');
        $older = $this->template('Older', now()->subDays(2));
        $latest = $this->template('Latest', now()->subDay());
        $archived = $this->template('Archived', now());
        $archived->forceFill(['archived_at' => now()])->save();
        EmailTemplate::query()->whereKey($archived->id)->update(['updated_at' => now()->addMinute()]);

        $this->actingAs($this->broadcaster())
            ->post(route('people.bulk-broadcast'), ['selection_mode' => 'explicit', 'ids' => [$person->id]])
            ->assertSessionHasNoErrors();

        $broadcast = EmailBroadcast::query()->sole();
        $this->assertSame($latest->id, (int) $broadcast->email_template_id);
        $this->assertSame('Latest subject', $broadcast->subject);
        $this->assertSame('Latest preheader', $broadcast->preheader);
        $this->assertNotSame($older->id, (int) $broadcast->email_template_id);
    }

    public function test_send_email_action_renders_only_for_permitted_users(): void
    {
        $this->person('Directory', 'Person');
        $this->recruit('Recruiting', 'Person', 'engaged');
        $permitted = $this->broadcaster();
        $notPermitted = User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create();

        foreach (['people.index' => 'people.bulk-broadcast', 'recruiting.index' => 'recruiting.bulk-broadcast'] as $indexRoute => $broadcastRoute) {
            $response = $this->actingAs($permitted)->get(route($indexRoute))->assertOk()->assertSee('Send email');
            $this->assertStringContainsString(route($broadcastRoute, [], false), str_replace('\/', '/', $response->getContent()));

            $response = $this->actingAs($notPermitted)->get(route($indexRoute))->assertOk()->assertDontSee('submitBulkBroadcast()', false);
            $this->assertStringNotContainsString(route($broadcastRoute, [], false), str_replace('\/', '/', $response->getContent()));
        }
    }

    private function person(string $firstName, string $lastName): Person
    {
        return Person::create([
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);
    }

    private function recruit(string $firstName, string $lastName, string $stage): Person
    {
        $person = $this->person($firstName, $lastName);
        $person->recruitingProfile()->create(['engagement_stage' => $stage]);

        return $person;
    }

    private function template(string $name, mixed $updatedAt): EmailTemplate
    {
        $template = EmailTemplate::create([
            'name' => $name,
            'subject' => $name.' subject',
            'preheader' => $name.' preheader',
            'source_html' => '<p>'.$name.'</p>',
            'html' => '<p>'.$name.'</p>',
        ]);
        EmailTemplate::query()->whereKey($template->id)->update(['updated_at' => $updatedAt]);

        return $template->fresh();
    }

    private function broadcaster(): User
    {
        return User::factory()->withPermissions([PermissionCatalog::PEOPLE_EDIT, PermissionCatalog::BROADCASTS_SEND])->create();
    }
}
