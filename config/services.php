<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'pipedrive' => [
        'api_key' => env('PIPEDRIVE_API_KEY'),
    ],

    'events_nwbbc' => [
        'url' => env('EVENTS_NWBBC_URL', 'https://events.nwbbc.com'),
        'api_key' => env('EVENTS_NWBBC_API_KEY'),
        'contract_version' => env('EVENTS_NWBBC_CONTRACT_VERSION', 'legacy'),
    ],

    'coda' => [
        'api_url' => env('CODA_API_URL', 'https://coda.io/apis/v1'),
        'api_token' => env('CODA_API_TOKEN'),
        'old_paths_doc_id' => env('CODA_OLD_PATHS_DOC_ID'),
        'old_paths_prospects_table_id' => env('CODA_OLD_PATHS_PROSPECTS_TABLE_ID'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
