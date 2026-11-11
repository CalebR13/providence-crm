<?php

$defaultFromAddress = (string) env('MAIL_FROM_ADDRESS', 'hello@example.com');
$defaultSenderDomain = str_contains($defaultFromAddress, '@')
    ? strtolower(substr($defaultFromAddress, strrpos($defaultFromAddress, '@') + 1))
    : '';

return [

    /*
    |--------------------------------------------------------------------------
    | Broadcast Mailer
    |--------------------------------------------------------------------------
    |
    | Bulk email must go through Postmark's broadcast message stream, never the
    | transactional stream used for invitations. Outside production this falls
    | back to the default mailer, which is Mailpit on DDEV and staging.
    |
    */

    'mailer' => env('EMAIL_BROADCAST_MAILER', env('APP_ENV') === 'production' ? 'postmark_broadcast' : null),

    /*
    |--------------------------------------------------------------------------
    | Sender Domains
    |--------------------------------------------------------------------------
    |
    | A user's own From address is only used when its domain is verified in
    | Postmark. Otherwise the app From address is used with the user's name,
    | and replies go to the user.
    |
    */

    'sender_domains' => array_values(array_filter(array_map(
        fn (string $domain) => strtolower(trim($domain)),
        explode(',', (string) env('EMAIL_BROADCAST_SENDER_DOMAINS', $defaultSenderDomain)),
    ))),

    'queue' => env('EMAIL_BROADCAST_QUEUE', 'default'),

    'chunk_size' => 100,

    'max_recipients' => (int) env('EMAIL_BROADCAST_MAX_RECIPIENTS', 10000),

    'max_template_bytes' => 512 * 1024,

    // Recipients claimed for sending longer ago than this are reported as "unknown".
    'stale_sending_minutes' => 15,

];
