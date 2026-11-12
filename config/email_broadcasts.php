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

    /*
    |--------------------------------------------------------------------------
    | Message Images
    |--------------------------------------------------------------------------
    |
    | Pictures added to a broadcast's message are uploaded here and linked
    | from the email, so they must stay publicly readable for as long as
    | anyone might open an old email. Bridge never deletes them. Production
    | uses the "broadcast_images" disk (a public Backblaze B2 bucket); local
    | and staging default to the "public" disk. Use a separate directory per
    | environment if several share a bucket.
    |
    */

    'images' => [
        // Production never falls back to the app server's disk: without B2
        // credentials an upload fails visibly instead.
        'disk' => env('EMAIL_BROADCAST_IMAGE_DISK', env('APP_ENV') === 'production' ? 'broadcast_images' : 'public'),
        'directory' => trim((string) env('EMAIL_BROADCAST_IMAGE_DIRECTORY', 'broadcasts'), '/'),
        'max_upload_kb' => 15 * 1024,
        // Stored width; twice the display width so pictures stay sharp on phones.
        'max_width' => 1200,
        // The width attribute Outlook uses; other clients scale with max-width:100%.
        'display_width' => 560,
    ],

];
