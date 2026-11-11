<?php

namespace Tests\Feature;

use App\Models\EmailBroadcast;
use App\Models\EmailBroadcastRecipient;
use App\Models\Person;
use App\Models\User;
use App\Services\EmailBroadcasts\BroadcastEligibility;
use App\Services\EmailBroadcasts\SenderIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class EmailBroadcastEligibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_skip_reason_is_decided_from_current_person_data(): void
    {
        $eligible = $this->person('  Eligible@Example.com ');
        $noEmail = $this->person(null);
        $blankEmail = $this->person('   ');
        $invalid = $this->person('not-an-email');
        $placeholder = $this->person('NoEmail@Example.com');
        $unsubscribedList = $this->person('list@example.com', ['email']);
        $unsubscribedCapitalized = $this->person('capital@example.com', ['Email']);
        $unsubscribedPipedrive = $this->person('pipedrive@example.com', ['63']);
        $mailOnly = $this->person('mail-only@example.com', ['64', 'sms']);
        $unclear = $this->person('unclear@example.com', ['value' => '1']);
        $shared = $this->person('Shared@example.com');
        $sharedLater = $this->person('shared@EXAMPLE.com');

        $broadcast = $this->broadcast([
            $sharedLater, $eligible, $noEmail, $blankEmail, $invalid, $placeholder, $unsubscribedList,
            $unsubscribedCapitalized, $unsubscribedPipedrive, $mailOnly, $unclear, $shared,
        ]);
        $deletedPersonRecipient = $this->recipient($broadcast, null);
        $recipientIds = $broadcast->recipients()->pluck('id', 'person_id');

        $evaluation = app(BroadcastEligibility::class)->evaluate($broadcast);
        $decisions = $evaluation['decisions'];
        $decisionFor = fn (Person $person) => $decisions[(int) $recipientIds[$person->id]];

        $this->assertSame(['email' => 'eligible@example.com', 'skip_reason' => null], $decisionFor($eligible));
        $this->assertSame(['email' => null, 'skip_reason' => EmailBroadcastRecipient::SKIP_NO_EMAIL], $decisionFor($noEmail));
        $this->assertSame(['email' => null, 'skip_reason' => EmailBroadcastRecipient::SKIP_NO_EMAIL], $decisionFor($blankEmail));
        $this->assertSame(['email' => null, 'skip_reason' => EmailBroadcastRecipient::SKIP_NO_EMAIL], $decisions[$deletedPersonRecipient->id]);
        $this->assertSame(EmailBroadcastRecipient::SKIP_INVALID_EMAIL, $decisionFor($invalid)['skip_reason']);
        $this->assertSame(EmailBroadcastRecipient::SKIP_INVALID_EMAIL, $decisionFor($placeholder)['skip_reason']);
        $this->assertSame(EmailBroadcastRecipient::SKIP_UNSUBSCRIBED, $decisionFor($unsubscribedList)['skip_reason']);
        $this->assertSame(EmailBroadcastRecipient::SKIP_UNSUBSCRIBED, $decisionFor($unsubscribedCapitalized)['skip_reason']);
        $this->assertSame(EmailBroadcastRecipient::SKIP_UNSUBSCRIBED, $decisionFor($unsubscribedPipedrive)['skip_reason']);
        $this->assertSame(['email' => 'mail-only@example.com', 'skip_reason' => null], $decisionFor($mailOnly));
        $this->assertSame(EmailBroadcastRecipient::SKIP_UNCLEAR_UNSUBSCRIBE_FLAG, $decisionFor($unclear)['skip_reason']);
        $this->assertSame(['email' => 'shared@example.com', 'skip_reason' => null], $decisionFor($shared));
        $this->assertSame(['email' => 'shared@example.com', 'skip_reason' => EmailBroadcastRecipient::SKIP_DUPLICATE_EMAIL], $decisionFor($sharedLater));

        $expectedSummary = [
            'total' => 13,
            'eligible' => 3,
            'skipped' => [
                EmailBroadcastRecipient::SKIP_NO_EMAIL => 3,
                EmailBroadcastRecipient::SKIP_INVALID_EMAIL => 2,
                EmailBroadcastRecipient::SKIP_UNSUBSCRIBED => 3,
                EmailBroadcastRecipient::SKIP_UNCLEAR_UNSUBSCRIBE_FLAG => 1,
                EmailBroadcastRecipient::SKIP_DUPLICATE_EMAIL => 1,
            ],
        ];
        $this->assertSame($expectedSummary, $evaluation['summary']);
        $this->assertSame($expectedSummary, app(BroadcastEligibility::class)->summarize($broadcast));
        $this->assertSame(13, EmailBroadcastRecipient::query()->where('status', EmailBroadcastRecipient::STATUS_PENDING)->whereNull('email')->count());
    }

    public function test_a_person_unsubscribed_through_an_invalid_address_counts_as_invalid_first(): void
    {
        $person = $this->person('n/a', ['email']);
        $broadcast = $this->broadcast([$person]);

        $this->assertSame(
            [EmailBroadcastRecipient::SKIP_INVALID_EMAIL => 1],
            app(BroadcastEligibility::class)->summarize($broadcast)['skipped'],
        );
    }

    public function test_finalize_writes_statuses_and_emails_and_only_touches_pending_rows(): void
    {
        $eligible = $this->person('Ready@Example.com');
        $unsubscribed = $this->person('gone@example.com', ['email']);
        $noEmail = $this->person(null);
        $alreadySent = $this->person('sent@example.com');
        $alreadySkipped = $this->person('another@example.com');
        $broadcast = $this->broadcast([$eligible, $unsubscribed, $noEmail, $alreadySent, $alreadySkipped]);

        $broadcast->recipients()->where('person_id', $alreadySent->id)->update([
            'status' => EmailBroadcastRecipient::STATUS_SENT,
            'email' => 'original@example.com',
        ]);
        $broadcast->recipients()->where('person_id', $alreadySkipped->id)->update([
            'status' => EmailBroadcastRecipient::STATUS_SKIPPED,
            'skip_reason' => EmailBroadcastRecipient::SKIP_CANCELLED,
        ]);

        $summary = DB::transaction(fn () => app(BroadcastEligibility::class)->finalize($broadcast));

        $this->assertSame([
            'total' => 3,
            'eligible' => 1,
            'skipped' => [
                EmailBroadcastRecipient::SKIP_NO_EMAIL => 1,
                EmailBroadcastRecipient::SKIP_UNSUBSCRIBED => 1,
            ],
        ], $summary);

        $rows = $broadcast->recipients()->get()->keyBy('person_id');
        $this->assertSame([EmailBroadcastRecipient::STATUS_PENDING, 'ready@example.com', null], $this->rowState($rows[$eligible->id]));
        $this->assertSame([EmailBroadcastRecipient::STATUS_SKIPPED, 'gone@example.com', EmailBroadcastRecipient::SKIP_UNSUBSCRIBED], $this->rowState($rows[$unsubscribed->id]));
        $this->assertSame([EmailBroadcastRecipient::STATUS_SKIPPED, null, EmailBroadcastRecipient::SKIP_NO_EMAIL], $this->rowState($rows[$noEmail->id]));
        $this->assertSame([EmailBroadcastRecipient::STATUS_SENT, 'original@example.com', null], $this->rowState($rows[$alreadySent->id]));
        $this->assertSame([EmailBroadcastRecipient::STATUS_SKIPPED, null, EmailBroadcastRecipient::SKIP_CANCELLED], $this->rowState($rows[$alreadySkipped->id]));

        $this->assertSame(['total' => 1, 'eligible' => 1, 'skipped' => []], app(BroadcastEligibility::class)->summarize($broadcast));
    }

    public function test_finalize_handles_audiences_larger_than_one_update_chunk(): void
    {
        $people = collect(range(1, 260))->map(fn (int $index) => $this->person($index % 2 === 0 ? "person{$index}@example.com" : null));
        $broadcast = $this->broadcast($people->all());

        $summary = app(BroadcastEligibility::class)->finalize($broadcast);

        $this->assertSame(260, $summary['total']);
        $this->assertSame(130, $summary['eligible']);
        $this->assertSame(130, $broadcast->recipients()->where('status', EmailBroadcastRecipient::STATUS_SKIPPED)->where('skip_reason', EmailBroadcastRecipient::SKIP_NO_EMAIL)->count());
        $this->assertSame(130, $broadcast->recipients()->where('status', EmailBroadcastRecipient::STATUS_PENDING)->whereNotNull('email')->count());
    }

    public function test_eligible_recipients_are_returned_in_person_order_with_a_limit(): void
    {
        $first = $this->person('first@example.com');
        $this->person(null);
        $second = $this->person('second@example.com');
        $this->person('FIRST@example.com');
        $third = $this->person('third@example.com');
        $people = Person::query()->orderBy('id')->get();
        $broadcast = $this->broadcast($people->reverse()->all());

        $recipients = app(BroadcastEligibility::class)->eligibleRecipients($broadcast, 2);

        $this->assertSame([$first->id, $second->id], $recipients->pluck('person_id')->map(fn ($id) => (int) $id)->all());
        $this->assertTrue($recipients->every(fn (EmailBroadcastRecipient $recipient) => $recipient->relationLoaded('person')));
        $this->assertSame('first@example.com', $recipients->first()->person->email);

        $this->assertSame(
            [$first->id, $second->id, $third->id],
            app(BroadcastEligibility::class)->eligibleRecipients($broadcast)->pluck('person_id')->map(fn ($id) => (int) $id)->all(),
        );
    }

    public function test_sender_identity_uses_the_users_address_only_for_allowed_domains(): void
    {
        config([
            'email_broadcasts.sender_domains' => ['nwbbc.com'],
            'mail.from.address' => 'bridge@nwbbc.com',
            'mail.from.name' => 'Bridge',
        ]);

        $allowed = SenderIdentity::for($this->user('Pat Recruiter', 'pat@NWBBC.com'));
        $this->assertSame('Pat Recruiter', $allowed->fromName);
        $this->assertSame('pat@NWBBC.com', $allowed->fromAddress);
        $this->assertSame('pat@NWBBC.com', $allowed->replyTo);

        $external = SenderIdentity::for($this->user('Sam Volunteer', 'sam@gmail.com'));
        $this->assertSame('Sam Volunteer', $external->fromName);
        $this->assertSame('bridge@nwbbc.com', $external->fromAddress);
        $this->assertSame('sam@gmail.com', $external->replyTo);

        $invalid = SenderIdentity::for($this->user('Broken Address', 'not-an-address'));
        $this->assertSame('bridge@nwbbc.com', $invalid->fromAddress);
        $this->assertNull($invalid->replyTo);

        config(['email_broadcasts.sender_domains' => []]);
        $noneAllowed = SenderIdentity::for($this->user('Pat Recruiter', 'pat@nwbbc.com'));
        $this->assertSame('bridge@nwbbc.com', $noneAllowed->fromAddress);
        $this->assertSame('pat@nwbbc.com', $noneAllowed->replyTo);
    }

    private function rowState(EmailBroadcastRecipient $recipient): array
    {
        return [$recipient->status, $recipient->email, $recipient->skip_reason];
    }

    private function person(?string $email, ?array $unsubscribe = null): Person
    {
        static $counter = 0;
        $counter++;

        return Person::create([
            'first_name' => 'Person',
            'last_name' => 'Number '.$counter,
            'email' => $email,
            'unsubscribe' => $unsubscribe,
        ]);
    }

    /**
     * @param  array<int, Person>  $people
     */
    private function broadcast(array $people): EmailBroadcast
    {
        $broadcast = EmailBroadcast::create([
            'name' => 'Eligibility test',
            'status' => EmailBroadcast::STATUS_DRAFT,
            'audience_source' => EmailBroadcast::SOURCE_PEOPLE,
            'recipient_count' => count($people),
        ]);

        foreach ($people as $person) {
            $this->recipient($broadcast, $person->id);
        }

        return $broadcast;
    }

    private function recipient(EmailBroadcast $broadcast, ?int $personId): EmailBroadcastRecipient
    {
        return EmailBroadcastRecipient::create([
            'email_broadcast_id' => $broadcast->id,
            'person_id' => $personId,
            'status' => EmailBroadcastRecipient::STATUS_PENDING,
            'unsubscribe_token' => Str::random(40),
        ]);
    }

    private function user(string $name, string $address): User
    {
        $user = User::factory()->create();
        $user->forceFill(['mail_from_name' => $name, 'mail_from_address' => $address])->save();

        return $user;
    }
}
