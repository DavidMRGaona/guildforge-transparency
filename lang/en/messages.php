<?php

declare(strict_types=1);

return [
    'title' => 'Transparency',

    'permissions' => [
        'manage' => 'Manage the transparency portal',
        'manage_description' => 'Manage the documents, the board of directors, the requests for documentation and the settings of the transparency portal from the panel, drafts included. Reading the portal needs no permission: only association members can.',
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

    'documents' => [
        'navigation' => 'Transparency',
        'model' => [
            'singular' => 'transparency document',
            'plural' => 'transparency documents',
        ],
        'types' => [
            'minutes' => 'Meeting minutes',
            'notices' => 'Notice of meeting',
            'annual_accounts' => 'Annual accounts',
            'budget' => 'Budget',
            'activity_report' => 'Activity report',
            'other' => 'Other document',
        ],
        'groups' => [
            'minutes' => 'Meeting minutes',
            'notices' => 'Notices of meeting',
            'annual_accounts' => 'Annual accounts',
            'budget' => 'Budgets',
            'activity_report' => 'Activity reports',
            'other' => 'Other documents',
        ],
        'statuses' => [
            'draft' => 'Draft',
            'published' => 'Published',
        ],
        'sections' => [
            'file' => 'File',
        ],
        'fields' => [
            'title' => 'Title',
            'type' => 'Type',
            'document_date' => 'Document date',
            'fiscal_year' => 'Fiscal year',
            'description' => 'Description',
            'status' => 'Status',
            'file' => 'File',
            'replacement_file' => 'Replace the file',
            'current_file' => 'Current file',
        ],
        'helpers' => [
            'document_date' => 'The date of the document itself: the meeting, the notice or the approval.',
            'fiscal_year' => 'The year the accounts, the budget or the report cover.',
            'description' => 'Optional. One sentence of plain text shown below the title.',
            'status' => 'A draft is only seen in the panel. You can unpublish a document without deleting it.',
            'file' => ':kinds, up to :size. Spreadsheets with macros are not accepted. The file name is not kept: members download it with the document title.',
            'replacement_file' => 'Only to change it: the current file is deleted and no earlier version is kept. :kinds, up to :size.',
        ],
        'actions' => [
            'download' => 'Download',
        ],
        'delete' => [
            'description' => 'The document and its file are deleted and cannot be recovered. To keep members from seeing it, unpublish it instead.',
            'confirmation' => 'I understand the document and its file are deleted for good',
            'failed' => 'The document could not be deleted. Please try again later.',
            'impersonating' => 'A document cannot be deleted while impersonating another account.',
        ],
        'unavailable' => [
            'title' => 'The document is not available right now',
        ],
        'notifications' => [
            'download_failed' => 'The file could not be opened. Please try again later.',
        ],
        'validation' => [
            'invalid' => 'Check the title, the date and the fiscal year of the document.',
            'gone' => 'This document no longer exists.',
        ],
        'media' => [
            'source' => 'Transparency documents',
            'role' => 'File',
        ],
    ],

    'board' => [
        'navigation' => 'Board of directors',
        'model' => [
            'singular' => 'board position',
            'plural' => 'board positions',
        ],
        'fields' => [
            'position' => 'Position',
            'display_name' => 'Display name',
            'account' => 'Site account',
            'starts_on' => 'Start',
            'ends_on' => 'End',
            'sort' => 'Order',
        ],
        'helpers' => [
            'position' => 'For example: President, Treasurer, Member at large.',
            'display_name' => 'The name members see. It is kept even if the linked account disappears.',
            'account' => 'Optional. If the person has an account, the portal links their profile for whoever may see it. Search by public name.',
            'ends_on' => 'Leave empty while they hold the position. The last day still counts as in force.',
            'sort' => 'Positions in force are shown from lowest to highest.',
        ],
        'in_force' => 'No end date',
        'linked' => 'Linked',
        'not_linked' => 'No account',
        'account_unavailable' => 'Account unavailable',
        'filters' => [
            'state' => 'State',
            'current' => 'In force',
            'past' => 'Past',
            'upcoming' => 'Upcoming',
        ],
        'delete_description' => 'This position is removed from the board history. To record that it ended, set its end date instead.',
        'delete_confirmation' => 'I understand it is removed from the history and cannot be undone',
        'validation' => [
            'account' => 'That account cannot be linked.',
        ],
    ],
    'requests' => [
        'too_many' => 'Too many requests in a row. Try again later.',
        'subject_type' => 'Request for documentation',
        'sent' => 'Request sent. The board will answer you in writing.',
        'fields' => [
            'document' => 'Document you are asking for',
            'purpose' => 'What you need it for',
        ],
        'mail_category' => [
            'section' => 'Transparency',
            'label' => 'Requests for documentation',
            'description' => 'A notice to the board when a member asks for a document, and to the member when the board closes their request.',
        ],
        'notices' => [
            'a_member' => 'A member',
            'requested' => [
                'notice' => ':member asks for the document «:document»',
                'mail' => [
                    'subject' => 'A member asks for documentation',
                    'greeting' => 'Hello, :name',
                    'body' => ':member asks for the document «:document».',
                    'hint' => 'You can see what it is for and answer in writing from the panel.',
                    'action' => 'See the request',
                ],
            ],
            'closed' => [
                'notice_granted' => 'The board granted your request for the document «:document»',
                'notice_rejected' => 'The board rejected your request for the document «:document»',
                'mail' => [
                    'subject' => 'The board answered your request',
                    'greeting' => 'Hello, :name',
                    'body_granted' => 'The board granted your request for the document «:document».',
                    'body_rejected' => 'The board rejected your request for the document «:document».',
                    'hint' => 'You can read their written answer in the transparency portal. The email carries no files.',
                    'action' => 'Open the portal',
                ],
            ],
        ],
        'panel' => [
            'navigation' => 'Requests for documentation',
            'model' => [
                'singular' => 'request for documentation',
                'plural' => 'requests for documentation',
            ],
            'pending_badge' => 'Pending requests',
            'unknown_member' => 'Member without a public name',
            'fields' => [
                'document' => 'Document',
                'requester' => 'Asked by',
                'purpose' => 'What for',
                'status' => 'Status',
                'response' => 'Answer',
                'created_at' => 'Date',
                'closed_by' => 'Answered by',
                'closed_at' => 'Answered on',
            ],
            'statuses' => [
                'pending' => 'Pending',
                'granted' => 'Granted',
                'rejected' => 'Rejected',
            ],
            'actions' => [
                'close_description' => 'The answer is saved and the member reads it in the portal; they are told you closed it. The portal sends no files: publish the document or hand it over some other way.',
                'response_helper' => 'Plain text. Say what is handed over, where, or why it is rejected.',
                'closed' => 'Request closed',
                'response_empty' => 'Write an answer with some text.',
                'gone' => 'This request no longer exists: the account that made it was anonymized.',
                'already_closed' => 'Somebody else had already closed this request',
                'granted' => [
                    'label' => 'Grant',
                    'heading' => 'Grant the request',
                    'submit' => 'Grant',
                ],
                'rejected' => [
                    'label' => 'Reject',
                    'heading' => 'Reject the request',
                    'submit' => 'Reject',
                ],
            ],
        ],
    ],
];
