<?php

namespace Tests\Feature;

use App\Models\EmailBroadcast;
use App\Models\EmailBroadcastRecipient;
use App\Models\Person;
use App\Models\PersonChangeEvent;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class EmailBroadcastUnsubscribeTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_only_confirms_with_a_masked_address(): void
    {
        $person = $this->person('jordan@example.com');
        $recipient = $this->recipient($person, 'jordan@example.com');

        $this->get(route('email.unsubscribe.show', $recipient->unsubscribe_token))
            ->assertOk()
            ->assertSee('j•••@example.com')
            ->assertDontSee('jordan@example.com')
            ->assertSee('action="'.route('email.unsubscribe.store', $recipient->unsubscribe_token).'"', false);

        $this->assertFalse($person->fresh()->isUnsubscribedFrom('email'));
        $this->assertNull($recipient->fresh()->unsubscribed_at);
        $this->assertSame(0, PersonChangeEvent::query()->count());
    }

    public function test_post_unsubscribes_everyone_with_the_address_and_records_history(): void
    {
        $person = $this->person('Shared@Example.com', ['sms']);
        $household = $this->person('shared@example.COM');
        $other = $this->person('other@example.com');
        $recipient = $this->recipient($person, 'shared@example.com');

        $this->post(route('email.unsubscribe.store', $recipient->unsubscribe_token))
            ->assertOk()
            ->assertSeeText("You're unsubscribed");

        $this->assertSame(['sms', 'email'], $person->fresh()->unsubscribe);
        $this->assertSame(['email'], $household->fresh()->unsubscribe);
        $this->assertFalse($other->fresh()->isUnsubscribedFrom('email'));
        $this->assertNotNull($recipient->fresh()->unsubscribed_at);
        $this->assertSame(1, $recipient->broadcast->fresh()->unsubscribed_count);

        $event = PersonChangeEvent::query()->where('person_id', $person->id)->sole();
        $this->assertSame('email_unsubscribed', $event->event_type);
        $this->assertSame('Unsubscribed from email broadcasts via "Spring update".', $event->summary);
        $this->assertSame('unsubscribe', $event->field);
        $this->assertSame(['value' => ['sms']], $event->old_value);
        $this->assertSame(['value' => ['sms', 'email']], $event->new_value);
        $this->assertSame('broadcast_link', $event->source);
        $this->assertSame($recipient->email_broadcast_id, (int) $event->subject_id);
        $this->assertSame(1, PersonChangeEvent::query()->where('person_id', $household->id)->count());
    }

    public function test_history_shows_the_subject_as_the_recipient_saw_it(): void
    {
        $person = $this->person('tagged@example.com');
        $recipient = $this->recipient($person, 'tagged@example.com');
        $recipient->broadcast->update(['subject' => 'News for {{ first_name | default: "friend" }}']);

        $this->post(route('email.unsubscribe.store', $recipient->unsubscribe_token))->assertOk();

        $this->assertSame(
            'Unsubscribed from email broadcasts via "News for Unsub".',
            PersonChangeEvent::query()->where('person_id', $person->id)->sole()->summary,
        );
    }

    public function test_one_click_post_works_without_a_session(): void
    {
        $person = $this->person('oneclick@example.com');
        $recipient = $this->recipient($person, 'oneclick@example.com');

        $this->call(
            'POST',
            route('email.unsubscribe.store', $recipient->unsubscribe_token),
            server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'],
            content: 'List-Unsubscribe=One-Click',
        )->assertOk();

        $this->assertTrue($person->fresh()->isUnsubscribedFrom('email'));
        $this->assertSame('one_click', PersonChangeEvent::query()->where('person_id', $person->id)->value('source'));
    }

    public function test_the_route_is_exempt_from_csrf(): void
    {
        $this->assertContains(
            'email/unsubscribe/*',
            app(PreventRequestForgery::class)->getExcludedPaths(),
        );
    }

    public function test_unknown_token_is_not_found(): void
    {
        $this->get(route('email.unsubscribe.show', 'not-a-real-token'))->assertNotFound();
        $this->post(route('email.unsubscribe.store', 'not-a-real-token'))->assertNotFound();
    }

    public function test_repeating_does_nothing(): void
    {
        $person = $this->person('again@example.com');
        $recipient = $this->recipient($person, 'again@example.com');
        $url = route('email.unsubscribe.store', $recipient->unsubscribe_token);

        $this->post($url)->assertOk();
        $unsubscribedAt = $recipient->fresh()->unsubscribed_at;
        $this->travel(5)->minutes();
        $this->post($url)->assertOk();

        $this->assertSame(['email'], $person->fresh()->unsubscribe);
        $this->assertSame(1, PersonChangeEvent::query()->count());
        $this->assertTrue($recipient->fresh()->unsubscribed_at->equalTo($unsubscribedAt));

        $this->get(route('email.unsubscribe.show', $recipient->unsubscribe_token))
            ->assertOk()
            ->assertSee('already unsubscribed');
    }

    public function test_the_test_token_never_changes_anything(): void
    {
        $person = $this->person('tester@example.com');
        $this->recipient($person, 'tester@example.com');

        $this->get(route('email.unsubscribe.show', 'test'))->assertOk()->assertSee('This was a test email');
        $this->post(route('email.unsubscribe.store', 'test'))->assertOk()->assertSee('This was a test email');

        $this->assertFalse($person->fresh()->isUnsubscribedFrom('email'));
        $this->assertSame(0, PersonChangeEvent::query()->count());
        $this->assertSame(0, EmailBroadcastRecipient::query()->whereNotNull('unsubscribed_at')->count());
    }

    private function person(string $email, ?array $unsubscribe = null): Person
    {
        return Person::create([
            'first_name' => 'Unsub',
            'last_name' => Str::random(6),
            'email' => $email,
            'unsubscribe' => $unsubscribe,
        ]);
    }

    private function recipient(Person $person, string $email): EmailBroadcastRecipient
    {
        $broadcast = EmailBroadcast::create([
            'name' => 'Spring',
            'subject' => 'Spring update',
            'status' => EmailBroadcast::STATUS_SENT,
            'audience_source' => EmailBroadcast::SOURCE_PEOPLE,
        ]);

        return EmailBroadcastRecipient::create([
            'email_broadcast_id' => $broadcast->id,
            'person_id' => $person->id,
            'email' => $email,
            'status' => EmailBroadcastRecipient::STATUS_SENT,
            'unsubscribe_token' => Str::random(40),
        ]);
    }
}
