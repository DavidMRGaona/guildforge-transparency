<?php

declare(strict_types=1);

return [
    'title' => 'Transparency',

    'permissions' => [
        'manage' => 'Manage the transparency portal',
        'manage_description' => 'Change the settings of the transparency portal from the panel. Reading the portal needs no permission: only association members can.',
    ],

    'portal' => [
        'description' => 'What the association makes available to its members.',
    ],

    'members_only' => [
        'title' => 'This section is for members only',
        'body' => 'The transparency portal is reserved for the members of the association.',
    ],

    'settings' => [
        'navigation' => 'Transparency',
        'title' => 'Transparency',
        'saved' => 'Settings saved',
        'sections' => [
            'portal' => 'Portal',
            'portal_description' => 'What members see at /transparencia.',
        ],
        'fields' => [
            'introduction' => 'Introduction',
        ],
        'helpers' => [
            'introduction' => 'Plain text shown at the top of the portal. Separate paragraphs with a blank line; web addresses become links. Left empty, nothing is shown.',
        ],
    ],
];
