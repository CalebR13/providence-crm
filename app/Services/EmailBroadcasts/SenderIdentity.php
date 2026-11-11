<?php

namespace App\Services\EmailBroadcasts;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Who a broadcast is from. A user's own address is only used when its domain
 * is verified for sending; otherwise the app address is used with the user's
 * name, and replies still go to the user.
 */
final class SenderIdentity
{
    public function __construct(
        public readonly string $fromName,
        public readonly string $fromAddress,
        public readonly ?string $replyTo,
    ) {}

    public static function for(User $user): self
    {
        $name = $user->mailFromName();
        $address = trim($user->mailFromAddress());
        $domain = str_contains($address, '@') ? Str::lower(Str::afterLast($address, '@')) : '';
        $allowedDomains = collect((array) config('email_broadcasts.sender_domains', []))
            ->map(fn (mixed $allowed) => Str::lower(trim((string) $allowed)))
            ->filter()
            ->all();

        if ($domain !== '' && in_array($domain, $allowedDomains, true)) {
            return new self($name, $address, $address);
        }

        return new self(
            $name,
            (string) config('mail.from.address'),
            filter_var($address, FILTER_VALIDATE_EMAIL) ? $address : null,
        );
    }
}
