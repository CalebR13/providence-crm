<?php

namespace Tests\Feature;

use App\Jobs\DispatchEmailBroadcast;
use App\Jobs\SendEmailBroadcastChunk;
use App\Mail\EmailBroadcastMail;
use App\Models\AppSetting;
use App\Models\EmailBroadcast;
use App\Models\EmailBroadcastRecipient;
use App\Models\EmailTemplate;
use App\Models\Person;
use App\Models\User;
use App\Services\EmailBroadcasts\BroadcastDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\RawMessage;
use Tests\TestCase;

class EmailBroadcastSendTest extends TestCase
{
    use RefreshDatabase;

    private User $sender;

    private EmailTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        config(['email_broadcasts.sender_domains' => ['example.org']]);

        $this->sender = User::factory()->create(['email' => 'staff@example.org']);
        $this->sender->forceFill(['mail_from_name' => 'Pat Sender', 'mail_from_address' => 'pat@example.org'])->save();

        $this->template = EmailTemplate::create([
            'name' => 'Newsletter',
            'source_html' => 'source',
            'html' => '<html><body><p>Hello {{ first_name | default: "friend" }}</p>'
                .'<a href="{{ unsubscribe_url }}">Unsubscribe</a><p>{{ postal_address }}</p></body></html>',
        ]);

        AppSetting::set(AppSetting::BROADCAST_POSTAL_ADDRESS, '123 Main St, Portland OR');
    }

    public function test_send_requirements_list_missing_pieces_and_are_empty_when_ready(): void
    {
        AppSetting::set(AppSetting::BROADCAST_POSTAL_ADDRESS, '');
        $broadcast = $this->broadcast([$this->person('Ann', 'ann@example.com')], [
            'email_template_id' => null,
            'subject' => '',
        ]);
        $dispatcher = app(BroadcastDispatcher::class);

        $errors = implode("\n", $dispatcher->sendRequirementErrors($broadcast));
        $this->assertStringContainsString('Choose a template', $errors);
        $this->assertStringContainsString('Enter a subject', $errors);
        $this->assertStringContainsString('Set the postal address in Settings → General', $errors);
        $this->assertStringContainsString('Send a test', $errors);

        $broadcast->update(['email_template_id' => $this->template->id, 'subject' => 'Hi {{ nickname }}']);
        $this->assertStringContainsString('{{ nickname }}', implode("\n", $dispatcher->sendRequirementErrors($broadcast->fresh())));

        AppSetting::set(AppSetting::BROADCAST_POSTAL_ADDRESS, '123 Main St');
        $broadcast->update(['subject' => 'News for {{ first_name }}']);
        $broadcast = $broadcast->fresh();
        $broadcast->forceFill(['test_sent_at' => now(), 'test_content_hash' => $dispatcher->contentHash($broadcast)])->save();

        $this->assertSame([], $dispatcher->sendRequirementErrors($broadcast->fresh()));

        $noOne = $this->broadcast([$this->person('Gone', 'gone@example.com', ['email'])]);
        $noOne->forceFill(['test_sent_at' => now(), 'test_content_hash' => $dispatcher->contentHash($noOne)])->save();
        $this->assertSame(['No recipients can receive this email.'], $dispatcher->sendRequirementErrors($noOne->fresh()));
    }

    public function test_message_must_match_the_templates_message_area(): void
    {
        $shell = EmailTemplate::create([
            'name' => 'Shell',
            'source_html' => 'source',
            'html' => '<html><body><table><tr><td style="color:#111111">{{ content }}</td></tr></table>'
                .'<a href="{{ unsubscribe_url }}">Unsubscribe</a><p>{{ postal_address }}</p></body></html>',
        ]);
        $dispatcher = app(BroadcastDispatcher::class);

        $empty = $this->broadcast([$this->person('Ann', 'ann@example.com')], ['email_template_id' => $shell->id]);
        $this->assertSame(['Write the message.'], $dispatcher->messageErrors($empty));

        $designed = $this->broadcast([$this->person('Ben', 'ben@example.com')], ['body_markdown' => 'Lost words']);
        $this->assertStringContainsString('has no message area', implode(' ', $dispatcher->messageErrors($designed)));

        $insecure = $this->broadcast([$this->person('Cat', 'cat@example.com')], [
            'email_template_id' => $shell->id,
            'body_markdown' => '![x](http://example.com/x.png)',
        ]);
        $this->assertStringContainsString('https://', implode(' ', $dispatcher->messageErrors($insecure)));

        $badTag = $this->broadcast([$this->person('Dan', 'dan@example.com')], [
            'email_template_id' => $shell->id,
            'body_markdown' => 'Hi {{ nickname }}',
        ]);
        $this->assertStringContainsString('Unknown merge tags in the message: {{ nickname }}', implode(' ', $dispatcher->sendRequirementErrors($badTag)));
    }

    public function test_message_is_sent_in_the_template_and_changing_it_needs_a_new_test(): void
    {
        Mail::fake();
        Queue::fake();
        $shell = EmailTemplate::create([
            'name' => 'Shell',
            'source_html' => 'source',
            'html' => '<html><body><table><tr><td style="color:#111111">{{ content }}</td></tr></table>'
                .'<a href="{{ unsubscribe_url }}">Unsubscribe</a><p>{{ postal_address }}</p></body></html>',
        ]);
        $broadcast = $this->broadcast([$this->person('Ann', 'ann@example.com')], [
            'email_template_id' => $shell->id,
            'body_markdown' => "## Hi {{ first\\_name }}\n\nSee you **Sunday**.",
        ]);
        $dispatcher = app(BroadcastDispatcher::class);

        $dispatcher->sendTest($broadcast, $this->sender);

        Mail::assertSent(EmailBroadcastMail::class, fn (EmailBroadcastMail $mail) => str_contains($mail->rendered->html, '>Hi Ann</h2>')
            && str_contains($mail->rendered->html, 'See you <strong>Sunday</strong>.')
            && str_contains($mail->rendered->text, 'See you Sunday.'));

        $broadcast->refresh()->update(['body_markdown' => 'Changed words']);
        $this->assertStringContainsString('Send a test', implode(' ', $dispatcher->sendRequirementErrors($broadcast->fresh())));

        $dispatcher->sendTest($broadcast->fresh(), $this->sender);
        $dispatcher->queue($broadcast->fresh(), $this->sender);

        $snapshot = (string) $broadcast->fresh()->html_snapshot;
        $this->assertStringContainsString('Changed words</p></td>', $snapshot);
        $this->assertStringNotContainsString('{{ content }}', $snapshot);
    }

    public function test_send_test_mails_the_user_and_records_the_current_content(): void
    {
        Mail::fake();
        $broadcast = $this->broadcast([$this->person('Ann', 'ann@example.com')]);

        app(BroadcastDispatcher::class)->sendTest($broadcast, $this->sender);

        Mail::assertSentCount(1);
        Mail::assertSent(EmailBroadcastMail::class, function (EmailBroadcastMail $mail) {
            return $mail->hasTo('staff@example.org')
                && $mail->rendered->subject === '[TEST] News for Ann'
                && str_contains($mail->rendered->html, 'Hello Ann')
                && str_contains($mail->rendered->html, route('email.unsubscribe.show', 'test'));
        });

        $broadcast->refresh();
        $this->assertNotNull($broadcast->test_sent_at);
        $this->assertSame(app(BroadcastDispatcher::class)->contentHash($broadcast), $broadcast->test_content_hash);
    }

    public function test_queue_is_refused_without_a_test_of_the_current_content(): void
    {
        Mail::fake();
        $broadcast = $this->broadcast([$this->person('Ann', 'ann@example.com')]);
        $dispatcher = app(BroadcastDispatcher::class);

        $this->assertQueueRefused($broadcast);

        $dispatcher->sendTest($broadcast, $this->sender);
        $broadcast->update(['subject' => 'A different subject']);

        $this->assertQueueRefused($broadcast);
        $this->assertSame(EmailBroadcast::STATUS_DRAFT, $broadcast->fresh()->status);
        $this->assertSame(1, Mail::sent(EmailBroadcastMail::class)->count());
    }

    public function test_queue_sends_one_personalized_email_to_each_eligible_recipient(): void
    {
        Mail::fake();
        $ann = $this->person('Ann', 'Ann@Example.com');
        $ben = $this->person('Ben', 'ben@example.com');
        $unsubscribed = $this->person('Cat', 'cat@example.com', ['email']);
        $noEmail = $this->person('Dan', null);
        $broadcast = $this->broadcast([$ann, $ben, $unsubscribed, $noEmail]);
        $dispatcher = app(BroadcastDispatcher::class);
        $dispatcher->sendTest($broadcast, $this->sender);

        $dispatcher->queue($broadcast, $this->sender);

        $sent = Mail::sent(EmailBroadcastMail::class)->reject(fn (EmailBroadcastMail $mail) => str_starts_with($mail->rendered->subject, '[TEST]'));
        $this->assertCount(2, $sent);

        foreach ([[$ann, 'ann@example.com', 'Ann'], [$ben, 'ben@example.com', 'Ben']] as [$person, $address, $name]) {
            $recipient = $broadcast->recipients()->where('person_id', $person->id)->sole();
            $url = route('email.unsubscribe.show', $recipient->unsubscribe_token);
            $mails = $sent->filter(fn (EmailBroadcastMail $mail) => $mail->hasTo($address));

            $this->assertCount(1, $mails);
            $mail = $mails->first();
            $this->assertTrue($mail->hasFrom('pat@example.org', 'Pat Sender'));
            $this->assertTrue($mail->hasReplyTo('pat@example.org'));
            $this->assertSame('News for '.$name, $mail->rendered->subject);
            $this->assertStringContainsString('Hello '.$name, $mail->rendered->html);
            $this->assertStringContainsString('123 Main St, Portland OR', $mail->rendered->html);
            $this->assertStringContainsString(e($url), $mail->rendered->html);
            $this->assertSame('<'.$url.'>', $mail->headers()->text['List-Unsubscribe']);
            $this->assertSame('List-Unsubscribe=One-Click', $mail->headers()->text['List-Unsubscribe-Post']);
            $this->assertSame(['broadcast-'.$broadcast->id], $mail->envelope()->tags);
            $this->assertSame(['broadcast_id' => (string) $broadcast->id, 'recipient_id' => (string) $recipient->id], $mail->envelope()->metadata);
            $this->assertSame(EmailBroadcastRecipient::STATUS_SENT, $recipient->status);
            $this->assertNotNull($recipient->sent_at);
        }

        $broadcast->refresh();
        $this->assertSame(EmailBroadcast::STATUS_SENT, $broadcast->status);
        $this->assertNotNull($broadcast->completed_at);
        $this->assertSame($this->sender->id, (int) $broadcast->sent_by);
        $this->assertSame('pat@example.org', $broadcast->from_address);
        $this->assertNotNull($broadcast->html_snapshot);
        $this->assertSame(2, $broadcast->eligible_count);
        $this->assertSame(2, $broadcast->sent_count);
        $this->assertSame(2, $broadcast->skipped_count);
        $this->assertSame(0, $broadcast->failed_count);
    }

    public function test_running_a_chunk_again_never_sends_twice(): void
    {
        Mail::fake();
        $broadcast = $this->queuedBroadcast([$this->person('Ann', 'ann@example.com'), $this->person('Ben', 'ben@example.com')]);
        $ids = $broadcast->recipients()->pluck('id')->all();
        $this->assertSame(3, Mail::sent(EmailBroadcastMail::class)->count()); // test send + two recipients

        // Even with the broadcast back in "sending", the atomic claim stops repeats.
        $broadcast->update(['status' => EmailBroadcast::STATUS_SENDING]);
        $this->runChunk($broadcast, $ids);
        $this->runChunk($broadcast, $ids);

        $this->assertSame(3, Mail::sent(EmailBroadcastMail::class)->count());
        $this->assertSame(2, $broadcast->recipients()->where('status', EmailBroadcastRecipient::STATUS_SENT)->count());
    }

    public function test_a_transport_error_marks_the_recipient_failed_and_is_not_retried(): void
    {
        $transport = $this->scriptedTransport(['ben@example.com' => new TransportException('Connection refused')]);
        $ann = $this->person('Ann', 'ann@example.com');
        $ben = $this->person('Ben', 'ben@example.com');

        $broadcast = $this->queuedBroadcast([$ann, $ben]);

        $failed = $broadcast->recipients()->where('person_id', $ben->id)->sole();
        $this->assertSame(EmailBroadcastRecipient::STATUS_FAILED, $failed->status);
        $this->assertStringContainsString('Connection refused', $failed->error);
        $this->assertSame(['ann@example.com'], $transport->sentTo);

        $broadcast->refresh();
        $this->assertSame(EmailBroadcast::STATUS_SENT, $broadcast->status);
        $this->assertSame(1, $broadcast->sent_count);
        $this->assertSame(1, $broadcast->failed_count);

        $transport->failures = [];
        $broadcast->update(['status' => EmailBroadcast::STATUS_SENDING]);
        $this->runChunk($broadcast, $broadcast->recipients()->pluck('id')->all());

        $this->assertSame(['ann@example.com'], $transport->sentTo);
        $this->assertSame(EmailBroadcastRecipient::STATUS_FAILED, $failed->fresh()->status);
    }

    public function test_postmark_inactive_recipient_is_skipped_as_suppressed(): void
    {
        $this->scriptedTransport([
            'ben@example.com' => new TransportException('Unable to send an email: You tried to send to recipient(s) that have been marked as inactive. (code 406).'),
        ]);
        $ben = $this->person('Ben', 'ben@example.com');

        $broadcast = $this->queuedBroadcast([$this->person('Ann', 'ann@example.com'), $ben]);

        $recipient = $broadcast->recipients()->where('person_id', $ben->id)->sole();
        $this->assertSame(EmailBroadcastRecipient::STATUS_SKIPPED, $recipient->status);
        $this->assertSame(EmailBroadcastRecipient::SKIP_POSTMARK_SUPPRESSED, $recipient->skip_reason);
        $this->assertStringContainsString('(code 406)', $recipient->error);
        $this->assertSame(0, $broadcast->fresh()->failed_count);
        $this->assertSame(1, $broadcast->fresh()->skipped_count);
    }

    public function test_cancel_skips_pending_recipients_and_stops_sending(): void
    {
        Mail::fake();
        Queue::fake();
        $broadcast = $this->queuedBroadcast([$this->person('Ann', 'ann@example.com'), $this->person('Ben', 'ben@example.com')]);
        Queue::assertPushed(DispatchEmailBroadcast::class);
        $this->assertSame(EmailBroadcast::STATUS_SENDING, $broadcast->fresh()->status);

        $skipped = app(BroadcastDispatcher::class)->cancel($broadcast, $this->sender);

        $this->assertSame(2, $skipped);
        $broadcast->refresh();
        $this->assertSame(EmailBroadcast::STATUS_CANCELLED, $broadcast->status);
        $this->assertNotNull($broadcast->cancelled_at);
        $this->assertSame(2, $broadcast->skipped_count);
        $this->assertSame(2, $broadcast->recipients()->where('skip_reason', EmailBroadcastRecipient::SKIP_CANCELLED)->count());

        // A chunk job already on the queue sends nothing once cancelled, even for a pending row.
        $broadcast->recipients()->limit(1)->update(['status' => EmailBroadcastRecipient::STATUS_PENDING, 'skip_reason' => null]);
        app()->call([new DispatchEmailBroadcast($broadcast->id), 'handle']);
        $this->runChunk($broadcast, $broadcast->recipients()->pluck('id')->all());

        Mail::assertSentCount(1); // the test send only
        $this->assertSame(EmailBroadcast::STATUS_CANCELLED, $broadcast->fresh()->status);

        $this->expectException(ValidationException::class);
        app(BroadcastDispatcher::class)->cancel($broadcast->fresh(), $this->sender);
    }

    public function test_retry_failed_requeues_only_failed_recipients(): void
    {
        $transport = $this->scriptedTransport(['ben@example.com' => new TransportException('Timeout')]);
        $ann = $this->person('Ann', 'ann@example.com');
        $ben = $this->person('Ben', 'ben@example.com');
        $cat = $this->person('Cat', 'cat@example.com', ['email']);
        $dan = $this->person('Dan', 'dan@example.com');
        $broadcast = $this->queuedBroadcast([$ann, $ben, $cat, $dan]);
        $this->assertSame(['ann@example.com', 'dan@example.com'], $transport->sentTo);

        // A row whose send outcome is unknown must never be retried.
        $unknown = $broadcast->recipients()->where('person_id', $dan->id)->sole();
        $unknown->forceFill(['status' => EmailBroadcastRecipient::STATUS_SENDING, 'claimed_at' => now()->subHour()])->save();

        $transport->failures = [];
        $requeued = app(BroadcastDispatcher::class)->retryFailed($broadcast, $this->sender);

        $this->assertSame(1, $requeued);
        $this->assertSame(['ann@example.com', 'dan@example.com', 'ben@example.com'], $transport->sentTo);
        $this->assertSame(EmailBroadcastRecipient::STATUS_SENT, $broadcast->recipients()->where('person_id', $ben->id)->value('status'));
        $this->assertSame(EmailBroadcastRecipient::STATUS_SKIPPED, $broadcast->recipients()->where('person_id', $cat->id)->value('status'));
        $this->assertSame(EmailBroadcastRecipient::STATUS_SENDING, $unknown->fresh()->status);

        $broadcast->refresh();
        $this->assertSame(EmailBroadcast::STATUS_SENT, $broadcast->status);
        $this->assertSame(2, $broadcast->sent_count);
        $this->assertSame(0, $broadcast->failed_count);
    }

    public function test_queued_jobs_read_settings_changed_after_they_were_cached(): void
    {
        AppSetting::set(AppSetting::BROADCAST_POSTAL_ADDRESS, 'Old address');
        AppSetting::query()->where('key', AppSetting::BROADCAST_POSTAL_ADDRESS)->update(['value' => 'New address']);
        $this->assertSame('Old address', AppSetting::broadcastPostalAddress());

        // Queued closures are serialized, so report back through the container.
        dispatch(function (): void {
            app()->instance('test.postal_address_seen_by_job', AppSetting::broadcastPostalAddress());
        });

        $this->assertSame('New address', app('test.postal_address_seen_by_job'));
    }

    private function assertQueueRefused(EmailBroadcast $broadcast): void
    {
        try {
            app(BroadcastDispatcher::class)->queue($broadcast->fresh(), $this->sender);
            $this->fail('Queueing should have been refused.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Send a test', implode("\n", $exception->errors()['broadcast']));
        }
    }

    /**
     * @param  array<int, Person>  $people
     */
    private function queuedBroadcast(array $people): EmailBroadcast
    {
        $broadcast = $this->broadcast($people);
        $dispatcher = app(BroadcastDispatcher::class);
        $dispatcher->sendTest($broadcast, $this->sender);
        $dispatcher->queue($broadcast, $this->sender);

        return $broadcast->fresh();
    }

    /**
     * @param  array<int, int>  $ids
     */
    private function runChunk(EmailBroadcast $broadcast, array $ids): void
    {
        app()->call([new SendEmailBroadcastChunk($broadcast->id, $ids), 'handle']);
    }

    /**
     * Routes broadcast mail through an in-memory transport that throws the
     * given exception for an address and records every other delivery.
     *
     * @param  array<string, \Throwable>  $failures
     */
    private function scriptedTransport(array $failures): object
    {
        $transport = new class extends AbstractTransport
        {
            /** @var array<string, \Throwable> */
            public array $failures = [];

            /** @var list<string> */
            public array $sentTo = [];

            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                $envelope ??= Envelope::create($message);
                $address = $envelope->getRecipients()[0]->getAddress();

                if (isset($this->failures[$address])) {
                    throw $this->failures[$address];
                }

                if (! str_starts_with($address, 'staff@')) {
                    $this->sentTo[] = $address;
                }

                return parent::send($message, $envelope);
            }

            protected function doSend(SentMessage $message): void {}

            public function __toString(): string
            {
                return 'scripted://';
            }
        };
        $transport->failures = $failures;

        Mail::extend('scripted', fn () => $transport);
        config([
            'mail.mailers.scripted' => ['transport' => 'scripted'],
            'email_broadcasts.mailer' => 'scripted',
        ]);

        return $transport;
    }

    private function person(string $firstName, ?string $email, ?array $unsubscribe = null): Person
    {
        return Person::create([
            'first_name' => $firstName,
            'last_name' => 'Tester',
            'email' => $email,
            'unsubscribe' => $unsubscribe,
        ]);
    }

    /**
     * @param  array<int, Person>  $people
     */
    private function broadcast(array $people, array $attributes = []): EmailBroadcast
    {
        $broadcast = EmailBroadcast::create(array_merge([
            'name' => 'Send test',
            'email_template_id' => $this->template->id,
            'subject' => 'News for {{ first_name }}',
            'preheader' => 'This month',
            'status' => EmailBroadcast::STATUS_DRAFT,
            'audience_source' => EmailBroadcast::SOURCE_PEOPLE,
            'recipient_count' => count($people),
            'created_by' => $this->sender->id,
        ], $attributes));

        foreach ($people as $person) {
            EmailBroadcastRecipient::create([
                'email_broadcast_id' => $broadcast->id,
                'person_id' => $person->id,
                'status' => EmailBroadcastRecipient::STATUS_PENDING,
                'unsubscribe_token' => Str::random(40),
            ]);
        }

        return $broadcast;
    }
}
