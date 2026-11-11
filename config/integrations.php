<?php

return [
    'allowed_scopes' => [
        'academic_people.read',
        'academic_people.write',
        'academic_people.transition',
        'academic_people.match',
        'old-paths:occurrences:read',
        'old-paths:speakers:read',
        'old-paths:registrations:write',
        'old-paths:profile-corrections:write',
        'old-paths:receipts:read',
    ],

    'maverick_academic_people' => [
        'contract_version' => 'bridge-maverick-academic-v1',
        'default_page_size' => 50,
        'maximum_page_size' => 100,
        'scopes' => [
            'academic_people.read',
            'academic_people.write',
            'academic_people.transition',
            'academic_people.match',
        ],
    ],

    'maverick_church_creation' => [
        'callback_url' => env('MAVERICK_CHURCH_CREATED_CALLBACK_URL'),
    ],

    'old_paths' => [
        'contract_version' => 'bridge-old-paths-v1',
        'occurrence_schema' => 'bridge-old-paths.occurrence.v1',
        'speaker_feed_schema' => 'bridge-old-paths.speaker-feed.v1',
        'default_page_size' => 50,
        'maximum_page_size' => 100,
        'cursor_ttl_minutes' => 15,
    ],
];
