<?php

namespace Tests\Feature;

use App\Models\EmailBroadcast;
use App\Models\EmailBroadcastRecipient;
use App\Models\EmailTemplate;
use App\Models\Person;
use App\Models\User;
use App\Services\EmailBroadcasts\BroadcastDispatcher;
use App\Services\EmailBroadcasts\RenderedEmail;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;
use Tests\TestCase;

class EmailBroadcastComposeTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_without_the_broadcast_permission_are_forbidden(): void
    {
        $user = User::factory()->create();
        $broadcast = $this->broadcast($this->sender());

        $this->actingAs($user)->get(route('broadcasts.index'))->assertForbidden();
        $this->actingAs($user)->get(route('broadcasts.edit', $broadcast))->assertForbidden();
        $this->actingAs($user)->post(route('broadcasts.send', $broadcast))->assertForbidden();
    }

    public function test_another_users_broadcast_is_forbidden_without_view_all(): void
    {
        $owner = $this->sender();
        $broadcast = $this->broadcast($owner);
        $other = $this->sender();

        $this->actingAs($other)->get(route('broadcasts.edit', $broadcast))->assertForbidden();
        $this->actingAs($other)->get(route('broadcasts.recipients', $broadcast))->assertForbidden();
        $this->actingAs($other)->get(route('broadcasts.preview', $broadcast))->assertForbidden();
        $this->actingAs($other)->patch(route('broadcasts.update', $broadcast), ['name' => 'Hijacked'])->assertForbidden();
        $this->actingAs($other)->delete(route('broadcasts.destroy', $broadcast))->assertForbidden();
        $this->assertModelExists($broadcast);

        $viewer = User::factory()->withPermissions([PermissionCatalog::BROADCASTS_SEND, PermissionCatalog::BROADCASTS_VIEW_ALL])->create();
        $this->mockDispatcher(function (MockInterface $mock) {
            $mock->shouldReceive('contentHash')->andReturn('hash');
            $mock->shouldReceive('sendRequirementErrors')->andReturn([]);
        });

        $this->actingAs($viewer)->get(route('broadcasts.edit', $broadcast))->assertOk();
    }

    public function test_index_lists_only_the_users_own_broadcasts(): void
    {
        $user = $this->sender();
        $this->broadcast($user, ['name' => 'My spring invite']);
        $this->broadcast($this->sender(), ['name' => 'Someone elses invite']);

        $this->actingAs($user)->get(route('broadcasts.index'))
            ->assertOk()
            ->assertSee('My spring invite')
            ->assertDontSee('Someone elses invite');
    }

    public function test_edit_shows_audience_counts_sender_and_preview_recipients(): void
    {
        config(['email_broadcasts.sender_domains' => ['nwbbc.com'], 'mail.from.address' => 'bridge@nwbbc.com']);
        $user = $this->sender();
        $user->forceFill(['email' => 'me@nwbbc.com', 'mail_from_name' => 'Pat Sender', 'mail_from_address' => 'pat@gmail.com'])->save();

        $broadcast = $this->broadcast($user, ['audience_summary' => ['Stage: Prospect']]);
        $this->addRecipient($broadcast, $this->person('Ada', 'ada@example.com'));
        $this->addRecipient($broadcast, $this->person('Bea', 'bea@example.com'));
        $this->addRecipient($broadcast, $this->person('Cal', 'cal@example.com', ['email']));
        $this->addRecipient($broadcast, $this->person('Dee', null));

        $this->mockDispatcher(function (MockInterface $mock) {
            $mock->shouldReceive('contentHash')->andReturn('hash');
            $mock->shouldReceive('sendRequirementErrors')->andReturn(['Send a test of the current content.']);
        });

        $this->actingAs($user)->get(route('broadcasts.edit', $broadcast))
            ->assertOk()
            ->assertSee('Stage: Prospect')
            ->assertSeeInOrder(['data-testid="audience-eligible"', '2'], false)
            ->assertSee('Unsubscribed from email')
            ->assertSee('No email address')
            ->assertSee(route('broadcasts.recipients', [$broadcast, 'reason' => 'unsubscribed']), false)
            ->assertSee('Pat Sender')
            ->assertSee('bridge@nwbbc.com')
            ->assertSee('pat@gmail.com')
            ->assertSee('Ada Person — ada@example.com')
            ->assertDontSee('Cal Person — cal@example.com')
            ->assertSee('Send test to me@nwbbc.com')
            ->assertSee('No test sent yet')
            ->assertSee('Send a test of the current content.')
            ->assertSee(route('broadcasts.preview', $broadcast), false);
    }

    public function test_edit_reports_whether_the_last_test_matches_current_content(): void
    {
        $user = $this->sender();
        $broadcast = $this->broadcast($user, ['test_sent_at' => now()->subMinutes(5), 'test_content_hash' => 'old']);

        $this->mockDispatcher(function (MockInterface $mock) {
            $mock->shouldReceive('contentHash')->andReturn('old', 'new');
            $mock->shouldReceive('sendRequirementErrors')->andReturn([]);
        });

        $this->actingAs($user)->get(route('broadcasts.edit', $broadcast))->assertSee('matches current content');
        $this->actingAs($user)->get(route('broadcasts.edit', $broadcast))->assertSee('Content changed since the last test');
    }

    public function test_non_draft_edit_redirects_to_show_and_draft_show_redirects_to_edit(): void
    {
        $user = $this->sender();
        $sent = $this->broadcast($user, ['status' => EmailBroadcast::STATUS_SENT]);
        $draft = $this->broadcast($user);

        $this->actingAs($user)->get(route('broadcasts.edit', $sent))->assertRedirect(route('broadcasts.show', $sent));
        $this->actingAs($user)->get(route('broadcasts.show', $draft))->assertRedirect(route('broadcasts.edit', $draft));
    }

    public function test_show_renders_counts_and_polls_only_while_sending(): void
    {
        $user = $this->sender();
        // Viewing a sending broadcast recomputes its counters from the recipient rows.
        $sending = $this->broadcast($user, ['status' => EmailBroadcast::STATUS_SENDING]);
        $skipped = $this->addRecipient($sending, $this->person('Eve', 'eve@example.com'));
        $skipped->update(['status' => EmailBroadcastRecipient::STATUS_SKIPPED, 'skip_reason' => EmailBroadcastRecipient::SKIP_UNSUBSCRIBED]);
        $this->addRecipient($sending, $this->person('Pending', 'pending@example.com'));
        foreach (['Fail One', 'Fail Two'] as $name) {
            $this->addRecipient($sending, $this->person($name, str($name)->slug().'@example.com'))
                ->update(['status' => EmailBroadcastRecipient::STATUS_FAILED, 'error' => 'Timed out']);
        }

        $this->actingAs($user)->get(route('broadcasts.show', $sending))
            ->assertOk()
            ->assertSee('hx-trigger="every 5s"', false)
            ->assertSee('Retry failed (2)')
            ->assertSee('Cancel sending')
            ->assertSee('Unsubscribed from email');

        $sent = $this->broadcast($user, ['status' => EmailBroadcast::STATUS_SENT]);
        $this->actingAs($user)->get(route('broadcasts.show', $sent))
            ->assertOk()
            ->assertDontSee('hx-trigger="every 5s"', false)
            ->assertDontSee('Cancel sending');

        $this->actingAs($user)->get(route('broadcasts.progress', $sending))->assertOk()->assertSee('broadcast-progress');
    }

    public function test_viewing_a_sending_broadcast_completes_it_when_only_stale_rows_remain(): void
    {
        $user = $this->sender();
        $broadcast = $this->broadcast($user, ['status' => EmailBroadcast::STATUS_SENDING]);
        $this->addRecipient($broadcast, $this->person('Sent', 'sent@example.com'))
            ->update(['status' => EmailBroadcastRecipient::STATUS_SENT, 'sent_at' => now()]);
        $this->addRecipient($broadcast, $this->person('Stuck', 'stuck@example.com'))
            ->update(['status' => EmailBroadcastRecipient::STATUS_SENDING, 'claimed_at' => now()->subHour()]);

        $this->actingAs($user)->get(route('broadcasts.progress', $broadcast))
            ->assertOk()
            ->assertDontSee('hx-trigger="every 5s"', false);

        $broadcast->refresh();
        $this->assertSame(EmailBroadcast::STATUS_SENT, $broadcast->status);
        $this->assertSame(1, $broadcast->sent_count);
        $this->assertNotNull($broadcast->completed_at);
    }

    public function test_update_saves_and_copies_template_defaults_into_blank_fields(): void
    {
        $user = $this->sender();
        $broadcast = $this->broadcast($user);
        $template = $this->template('Open house', ['subject' => 'Hi {{ first_name }}', 'preheader' => 'Join us']);

        $this->actingAs($user)->patch(route('broadcasts.update', $broadcast), [
            'name' => 'Spring open house',
            'email_template_id' => $template->id,
            'subject' => '',
            'preheader' => '',
        ])->assertRedirect(route('broadcasts.edit', $broadcast))->assertSessionHasNoErrors()->assertSessionHas('status');

        $broadcast->refresh();
        $this->assertSame('Spring open house', $broadcast->name);
        $this->assertSame($template->id, (int) $broadcast->email_template_id);
        $this->assertSame('Hi {{ first_name }}', $broadcast->subject);
        $this->assertSame('Join us', $broadcast->preheader);

        $this->actingAs($user)->patch(route('broadcasts.update', $broadcast), [
            'name' => 'Spring open house',
            'email_template_id' => $template->id,
            'subject' => 'Custom {{ first_name | default: "friend" }}',
            'preheader' => '',
        ])->assertSessionHasNoErrors();

        $broadcast->refresh();
        $this->assertSame('Custom {{ first_name | default: "friend" }}', $broadcast->subject);
        $this->assertNull($broadcast->preheader);
    }

    public function test_update_rejects_archived_templates_and_bad_merge_tags(): void
    {
        $user = $this->sender();
        $broadcast = $this->broadcast($user);
        $archived = $this->template('Old', ['archived_at' => now()]);

        $this->actingAs($user)->patch(route('broadcasts.update', $broadcast), [
            'name' => 'X',
            'email_template_id' => $archived->id,
        ])->assertSessionHasErrors('email_template_id');

        $this->actingAs($user)->patch(route('broadcasts.update', $broadcast), [
            'name' => 'X',
            'subject' => 'Hi {{ nickname }}',
            'preheader' => 'Hi {{ first_name | upper }}',
        ])->assertSessionHasErrors(['subject', 'preheader']);

        $this->assertNull($broadcast->fresh()->email_template_id);
        $this->assertSame('Draft broadcast', $broadcast->fresh()->name);

        // The current template stays selectable after it is archived.
        $kept = $this->template('Kept');
        $broadcast->update(['email_template_id' => $kept->id]);
        $kept->update(['archived_at' => now()]);

        $this->actingAs($user)->patch(route('broadcasts.update', $broadcast), [
            'name' => 'Renamed',
            'email_template_id' => $kept->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $broadcast->fresh()->name);
    }

    public function test_update_saves_the_message_and_rejects_bad_merge_tags_in_it(): void
    {
        $user = $this->sender();
        $broadcast = $this->broadcast($user);

        $this->actingAs($user)->patch(route('broadcasts.update', $broadcast), [
            'name' => 'With message',
            'body_markdown' => "Hi {{ first\\_name }},\r\n\r\n**See you soon.**\r\n",
        ])->assertSessionHasNoErrors();

        $this->assertSame("Hi {{ first_name }},\n\n**See you soon.**", $broadcast->fresh()->body_markdown);

        $this->actingAs($user)->patch(route('broadcasts.update', $broadcast), [
            'name' => 'With message',
            'body_markdown' => 'Hi {{ nickname }} {{ content }}',
        ])->assertSessionHasErrors('body_markdown');

        $this->actingAs($user)->patch(route('broadcasts.update', $broadcast), [
            'name' => 'With message',
            'body_markdown' => '   ',
        ])->assertSessionHasNoErrors();

        $this->assertNull($broadcast->fresh()->body_markdown);
    }

    public function test_edit_shows_the_message_editor_and_warns_when_the_template_has_no_message_area(): void
    {
        $user = $this->sender();
        $broadcast = $this->broadcast($user, [
            'email_template_id' => $this->template('Fully designed')->id,
            'body_markdown' => 'Saved **message**',
        ]);
        $this->mockDispatcher(function (MockInterface $mock) {
            $mock->shouldReceive('contentHash')->andReturn('hash');
            $mock->shouldReceive('sendRequirementErrors')->andReturn([]);
        });

        $this->actingAs($user)->get(route('broadcasts.edit', $broadcast))
            ->assertOk()
            ->assertSee('data-markdown-image-upload-url="'.route('broadcasts.images.store', $broadcast).'"', false)
            ->assertSee('Saved **message**')
            ->assertSee('has no message area');

        $broadcast->update(['email_template_id' => $this->template('Shell', ['html' => '<table><tr><td>{{ content }}</td></tr></table>'])->id]);

        $this->actingAs($user)->get(route('broadcasts.edit', $broadcast))
            ->assertOk()
            ->assertDontSee('has no message area');
    }

    public function test_message_pictures_upload_to_the_image_disk_without_metadata(): void
    {
        Storage::fake('broadcast-test-images');
        config([
            'email_broadcasts.images.disk' => 'broadcast-test-images',
            'email_broadcasts.images.directory' => 'staging/broadcasts',
            'email_broadcasts.images.max_width' => 1200,
        ]);
        $user = $this->sender();
        $broadcast = $this->broadcast($user);

        $response = $this->actingAs($user)
            ->postJson(route('broadcasts.images.store', $broadcast), ['image' => UploadedFile::fake()->image('choir.jpg', 2400, 1600)])
            ->assertOk()
            ->assertJson(['width' => 1200, 'height' => 800]);

        $url = $response->json('url');
        $this->assertMatchesRegularExpression('#/staging/broadcasts/\d{4}/\d{2}/[0-9a-z]{26}-1200x800\.jpg$#', $url);

        $files = Storage::disk('broadcast-test-images')->allFiles();
        $this->assertCount(1, $files);
        [$width, $height, $type] = getimagesizefromstring(Storage::disk('broadcast-test-images')->get($files[0]));
        $this->assertSame([1200, 800, IMAGETYPE_JPEG], [$width, $height, $type]);

        $this->actingAs($user)
            ->postJson(route('broadcasts.images.store', $broadcast), ['image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');

        $this->actingAs($this->sender())
            ->postJson(route('broadcasts.images.store', $broadcast), ['image' => UploadedFile::fake()->image('x.png')])
            ->assertForbidden();

        $broadcast->update(['status' => EmailBroadcast::STATUS_SENT]);
        $this->actingAs($user)
            ->postJson(route('broadcasts.images.store', $broadcast), ['image' => UploadedFile::fake()->image('x.png')])
            ->assertUnprocessable();

        $this->assertCount(1, Storage::disk('broadcast-test-images')->allFiles());
    }

    public function test_update_and_destroy_refuse_non_drafts(): void
    {
        $user = $this->sender();
        $sent = $this->broadcast($user, ['status' => EmailBroadcast::STATUS_SENT, 'name' => 'Sent one']);

        $this->actingAs($user)->patch(route('broadcasts.update', $sent), ['name' => 'Changed'])
            ->assertRedirect(route('broadcasts.show', $sent))
            ->assertSessionHasErrors('broadcast');
        $this->assertSame('Sent one', $sent->fresh()->name);

        $this->actingAs($user)->delete(route('broadcasts.destroy', $sent))->assertSessionHasErrors('broadcast');
        $this->assertModelExists($sent);

        $draft = $this->broadcast($user);
        $recipient = $this->addRecipient($draft, $this->person('Fay', 'fay@example.com'));

        $this->actingAs($user)->delete(route('broadcasts.destroy', $draft))->assertRedirect(route('broadcasts.index'));
        $this->assertModelMissing($draft);
        $this->assertModelMissing($recipient);
    }

    public function test_preview_renders_with_a_csp_and_rejects_foreign_recipients(): void
    {
        $user = $this->sender();
        $broadcast = $this->broadcast($user);
        $own = $this->addRecipient($broadcast, $this->person('Gil', 'gil@example.com'));
        $foreign = $this->addRecipient($this->broadcast($user), $this->person('Hal', 'hal@example.com'));

        $this->mockDispatcher(function (MockInterface $mock) use ($broadcast, $own) {
            $mock->shouldReceive('renderFor')
                ->once()
                ->withArgs(fn ($b, $recipient, $viewer) => $b->is($broadcast) && $recipient?->is($own) && $viewer instanceof User)
                ->andReturn(new RenderedEmail('Subject', '<p>Hello Gil</p>', 'Hello Gil'));
        });

        $this->actingAs($user)->get(route('broadcasts.preview', [$broadcast, 'recipient' => $own->id]))
            ->assertOk()
            ->assertSee('Hello Gil')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; img-src https: data:; style-src 'unsafe-inline'")
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($user)->get(route('broadcasts.preview', [$broadcast, 'recipient' => $foreign->id]))->assertNotFound();
    }

    public function test_send_redirects_to_show_on_success_and_back_to_edit_on_validation_errors(): void
    {
        $user = $this->sender();
        $broadcast = $this->broadcast($user);

        $this->mockDispatcher(function (MockInterface $mock) use ($broadcast) {
            $mock->shouldReceive('queue')->once()->andThrow(ValidationException::withMessages(['broadcast' => 'Send a test of the current content first.']));
            $mock->shouldReceive('queue')->once()->andReturnUsing(function () use ($broadcast) {
                $broadcast->update(['status' => EmailBroadcast::STATUS_SENDING, 'eligible_count' => 12]);
            });
        });

        $this->actingAs($user)->post(route('broadcasts.send', $broadcast))
            ->assertRedirect(route('broadcasts.edit', $broadcast))
            ->assertSessionHasErrors(['broadcast' => 'Send a test of the current content first.']);

        $this->actingAs($user)->post(route('broadcasts.send', $broadcast))
            ->assertRedirect(route('broadcasts.show', $broadcast))
            ->assertSessionHas('status', 'Sending to 12 people.');
    }

    public function test_send_test_flashes_success_and_reports_transport_failures(): void
    {
        $user = $this->sender();
        $broadcast = $this->broadcast($user);
        $recipient = $this->addRecipient($broadcast, $this->person('Ivy', 'ivy@example.com'));

        $this->mockDispatcher(function (MockInterface $mock) use ($recipient) {
            $mock->shouldReceive('sendTest')
                ->once()
                ->withArgs(fn ($b, $sender, $previewAs) => $previewAs?->is($recipient))
                ->ordered();
            $mock->shouldReceive('sendTest')->once()->andThrow(new \RuntimeException('Connection refused'))->ordered();
        });

        $this->actingAs($user)
            ->from(route('broadcasts.edit', $broadcast))
            ->post(route('broadcasts.test', $broadcast), ['recipient_id' => $recipient->id])
            ->assertRedirect(route('broadcasts.edit', $broadcast))
            ->assertSessionHas('status', 'Test sent to '.$user->email.'.');

        $this->actingAs($user)
            ->from(route('broadcasts.edit', $broadcast))
            ->post(route('broadcasts.test', $broadcast))
            ->assertSessionHasErrors(['test' => "Couldn't send the test: Connection refused"]);
    }

    public function test_cancel_and_retry_failed_call_the_dispatcher(): void
    {
        $user = $this->sender();
        $broadcast = $this->broadcast($user, ['status' => EmailBroadcast::STATUS_SENDING]);

        $this->mockDispatcher(function (MockInterface $mock) {
            $mock->shouldReceive('retryFailed')->once()->andReturn(3);
            $mock->shouldReceive('cancel')->once()->andReturn(5);
        });

        $this->actingAs($user)->post(route('broadcasts.retry-failed', $broadcast))
            ->assertRedirect(route('broadcasts.show', $broadcast))
            ->assertSessionHas('status', 'Retrying 3 failed recipients.');

        $this->actingAs($user)->post(route('broadcasts.cancel', $broadcast))
            ->assertRedirect(route('broadcasts.show', $broadcast))
            ->assertSessionHas('status', 'Broadcast cancelled. 5 pending recipients were skipped.');
    }

    public function test_recipients_on_a_draft_filter_by_the_would_be_skip_reason(): void
    {
        $user = $this->sender();
        $broadcast = $this->broadcast($user);
        $this->addRecipient($broadcast, $this->person('Jon', 'jon@example.com'));
        $this->addRecipient($broadcast, $this->person('Kim', 'kim@example.com', ['email']));

        $this->actingAs($user)->get(route('broadcasts.recipients', [$broadcast, 'reason' => 'unsubscribed']))
            ->assertOk()
            ->assertSee('kim@example.com')
            ->assertDontSee('jon@example.com')
            ->assertSee('Unsubscribed from email');

        $this->actingAs($user)->get(route('broadcasts.recipients', [$broadcast, 'reason' => 'eligible']))
            ->assertOk()
            ->assertSee('jon@example.com')
            ->assertDontSee('kim@example.com');
    }

    public function test_recipients_on_a_sent_broadcast_filter_by_status(): void
    {
        $user = $this->sender();
        $broadcast = $this->broadcast($user, ['status' => EmailBroadcast::STATUS_SENT]);
        $this->addRecipient($broadcast, $this->person('Lee', 'lee@example.com'))->update(['status' => EmailBroadcastRecipient::STATUS_SENT, 'email' => 'lee@example.com']);
        $this->addRecipient($broadcast, $this->person('Max', 'max@example.com'))->update(['status' => EmailBroadcastRecipient::STATUS_FAILED, 'email' => 'max@example.com', 'error' => 'Mailbox full']);

        $this->actingAs($user)->get(route('broadcasts.recipients', [$broadcast, 'status' => 'failed']))
            ->assertOk()
            ->assertSee('max@example.com')
            ->assertSee('Mailbox full')
            ->assertDontSee('lee@example.com');
    }

    public function test_navigation_link_is_shown_only_with_the_permission(): void
    {
        $this->actingAs($this->sender())->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('broadcasts.index'), false);

        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('broadcasts.index'), false);
    }

    private function mockDispatcher(callable $expectations): void
    {
        $this->mock(BroadcastDispatcher::class, $expectations);
    }

    private function sender(): User
    {
        return User::factory()->withPermissions(PermissionCatalog::BROADCASTS_SEND)->create();
    }

    private function broadcast(User $owner, array $attributes = []): EmailBroadcast
    {
        return EmailBroadcast::create($attributes + [
            'name' => 'Draft broadcast',
            'status' => EmailBroadcast::STATUS_DRAFT,
            'audience_source' => EmailBroadcast::SOURCE_PEOPLE,
            'audience_captured_at' => now(),
            'created_by' => $owner->id,
        ]);
    }

    private function template(string $name, array $attributes = []): EmailTemplate
    {
        return EmailTemplate::create($attributes + [
            'name' => $name,
            'subject' => $name.' subject',
            'source_html' => '<p>Hi</p>',
            'html' => '<p>Hi</p>',
        ]);
    }

    private function person(string $firstName, ?string $email, ?array $unsubscribe = null): Person
    {
        return Person::create([
            'first_name' => $firstName,
            'last_name' => 'Person',
            'email' => $email,
            'unsubscribe' => $unsubscribe,
        ]);
    }

    private function addRecipient(EmailBroadcast $broadcast, Person $person): EmailBroadcastRecipient
    {
        return EmailBroadcastRecipient::create([
            'email_broadcast_id' => $broadcast->id,
            'person_id' => $person->id,
            'status' => EmailBroadcastRecipient::STATUS_PENDING,
            'unsubscribe_token' => Str::random(40),
        ]);
    }
}
