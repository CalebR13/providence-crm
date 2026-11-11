<?php

return [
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
];
