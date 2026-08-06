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
        ],
    ],
];
