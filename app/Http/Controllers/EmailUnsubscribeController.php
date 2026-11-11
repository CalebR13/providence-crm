<?php

namespace App\Http\Controllers;

use App\Models\EmailBroadcastRecipient;
use App\Services\EmailBroadcasts\BroadcastDispatcher;
use App\Services\EmailBroadcasts\EmailOptOutService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Public unsubscribe pages for broadcast recipients. GET only confirms, so
 * link scanners never unsubscribe anyone; POST unsubscribes, including RFC
 * 8058 one-click requests from mail clients (no session or CSRF token).
 */
class EmailUnsubscribeController extends Controller
{
    public function show(string $token): View
    {
        if ($token === BroadcastDispatcher::TEST_UNSUBSCRIBE_TOKEN) {
            return view('email-unsubscribe.test');
        }

        $recipient = $this->recipient($token);
        $person = $recipient->person;
        $alreadyUnsubscribed = $recipient->unsubscribed_at !== null || ($person?->isUnsubscribedFrom('email') ?? false);

        return view('email-unsubscribe.show', [
            'token' => $token,
            'maskedEmail' => $this->mask($recipient->email ?: $person?->email),
            'alreadyUnsubscribed' => $alreadyUnsubscribed,
        ]);
    }

    public function store(Request $request, string $token, EmailOptOutService $optOut): View
    {
        if ($token === BroadcastDispatcher::TEST_UNSUBSCRIBE_TOKEN) {
            return view('email-unsubscribe.test');
        }

        $recipient = $this->recipient($token);
        $oneClick = str_contains((string) $request->getContent(), 'List-Unsubscribe=One-Click')
            || $request->input('List-Unsubscribe') === 'One-Click';

        $optOut->unsubscribe($recipient, $oneClick ? 'one_click' : 'broadcast_link');

        return view('email-unsubscribe.done', [
            'maskedEmail' => $this->mask($recipient->email ?: $recipient->person?->email),
        ]);
    }

    private function recipient(string $token): EmailBroadcastRecipient
    {
        return EmailBroadcastRecipient::query()
            ->where('unsubscribe_token', $token)
            ->with('person')
            ->firstOrFail();
    }

    /**
     * j•••@example.com — enough for the reader to recognize their address
     * without exposing it to anyone holding the link.
     */
    private function mask(?string $email): ?string
    {
        $email = trim((string) $email);

        if (! str_contains($email, '@')) {
            return null;
        }

        $local = Str::before($email, '@');
        $domain = Str::afterLast($email, '@');

        return Str::substr($local, 0, 1).'•••@'.$domain;
    }
}
