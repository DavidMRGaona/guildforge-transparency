<?php

declare(strict_types=1);

return [
    'title' => 'Transparency',

    'permissions' => [
        'manage' => 'Manage the transparency portal',
        'manage_description' => 'Manage the documents, the association rules (statutes and internal rules), the board of directors, the requests for documentation and the settings of the transparency portal from the panel, drafts included. Reading the portal needs no permission: only association members can.',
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
    'rules' => [
        'kinds' => [
            'statutes' => 'Statutes',
            'internal_rules' => 'Internal rules',
        ],
        'statuses' => [
            'draft' => 'Draft',
            'proposed' => 'Proposed',
            'in_force' => 'In force',
            'repealed' => 'Repealed',
        ],
        'refusals' => [
            'empty' => 'Paste the whole text of the rules.',
            'too_long' => 'The text is too long: :max characters at most.',
            'no_articles' => 'No article was recognised. Each article must start on a new line with «Artículo 1.», «Art. 1.» or «Artículo primero.».',
            'too_many_articles' => 'There are too many articles: :max at most.',
        ],
        'version_refusals' => [
            'text_locked' => 'The text of a version in force or repealed can no longer change.',
            'wrong_status' => 'This version is no longer in the status this change needs. Reload the page.',
            'assembly_date_missing' => 'Give the date of the assembly.',
            'another_proposal' => 'Another version of this kind is already proposed. Withdraw it or bring it into force first.',
            'approval_date_missing' => 'Give the date the assembly approved it.',
            'approval_in_the_future' => 'The approval date cannot be later than today.',
            'older_than_the_version_in_force' => 'The version in force was approved after that date. To keep an old version, record it as repealed.',
            'approval_after_the_version_in_force' => 'A repealed version cannot have been approved after the version in force.',
            'repeal_after_the_version_in_force' => 'A repealed version cannot be repealed after the version in force was approved.',
            'approval_before_a_repealed_version' => 'The version in force cannot have been approved before a repealed version.',
            'name_taken' => 'Another version of this kind already has that name.',
            'registration_not_applicable' => 'Only the statutes are inscribed in the register.',
            'registration_before_approval' => 'The registration cannot be earlier than the approval.',
            'registration_in_the_future' => 'The registration date cannot be later than today.',
            'repeal_date_missing' => 'Give the repeal date.',
            'repeal_before_approval' => 'The repeal cannot be earlier than the approval.',
            'repeal_in_the_future' => 'The repeal date cannot be later than today.',
            'not_deletable' => 'Only drafts and proposals can be deleted: what was in force is part of the association\'s history.',
        ],
        'preview' => [
            'empty' => 'Paste the text to see what is recognised.',
            'articles' => '{1} :count article|[2,*] :count articles',
            'headings' => '{1} :count heading|[2,*] :count headings',
            'summary' => ':articles recognised.',
            'summary_with_headings' => ':articles recognised under :headings.',
            'ignored_at_start' => 'Not part of any article and not kept, at the start of the text:',
            'ignored_after' => 'Not part of any article and not kept, after «:heading»:',
            'more_lines' => '(and :count more lines)',
            'more_ignored' => 'And :count more lines elsewhere that will not be kept either.',
            'numbering' => 'Numbering out of order or skipping some, check: :gaps.',
            'numbering_gap' => ':label after :after',
            'long_paragraphs' => 'Some paragraphs are longer than :max characters and will be shown cut: :labels.',
            'repeated' => 'Some articles are repeated, check the numbering: :labels.',
            'empty_articles' => 'Articles without text: :labels.',
        ],
        'resource' => [
            'navigation' => 'Association rules',
            'model' => [
                'singular' => 'version of the rules',
                'plural' => 'versions of the rules',
            ],
            'sections' => [
                'version' => 'Version',
                'dates' => 'Dates',
                'text' => 'Text',
                'preview' => 'What was recognised',
            ],
            'fields' => [
                'name' => 'Name',
                'kind' => 'Kind',
                'status' => 'Status',
                'date' => 'Date',
                'articles' => 'Articles',
                'updated_at' => 'Updated',
                'assembly_on' => 'Date of the assembly',
                'approved_on' => 'Approved by the assembly on',
                'registered_on' => 'Inscribed in the register on',
                'repealed_on' => 'Repealed on',
            ],
            'helpers' => [
                'name' => 'To tell versions apart, for instance «Statutes of 2019» or «2027 reform».',
                'assembly_on' => 'Members will read it as «Proposal for the assembly of …».',
                'registered_on' => 'Optional: the day the register of associations inscribed this version.',
                'text' => 'Paste the whole text. Each article starts on a new line with «Artículo 1.», «Art. 1.» or «Artículo primero.», followed by its title if it has one, and its text goes below. Titles, chapters and sections («TÍTULO I», «CAPÍTULO II. Fines») group the articles. Lists start with «-», «a)» or «1.». No formatting: web addresses become links.',
                'text_internal_rules' => 'In the internal rules, each rule may also start with «Norma 1.» or «Regla 1.». A plain numbering («1. Socios») is not recognised as a rule: lists are written that way.',
                'text_locked' => 'The text of a version in force or repealed can no longer change; its dates can.',
                'preview' => 'Check it before saving: members will read it this way.',
                'date' => 'The assembly\'s for a proposal; the approval\'s for a version in force or repealed.',
            ],
        ],
        'portal' => [
            'description' => ':rules of the association, for its members.',
        ],
        'actions' => [
            'confirmation' => 'I understand this change cannot be undone',
            'not_found' => 'This version no longer exists.',
            'propose' => [
                'label' => 'Propose for an assembly',
                'heading' => 'Propose for an assembly',
                'description' => 'Members can read it on the portal before voting on it. You can withdraw it until it is approved.',
                'submit' => 'Propose',
                'done' => 'Version proposed',
            ],
            'withdraw' => [
                'label' => 'Withdraw the proposal',
                'heading' => 'Withdraw the proposal',
                'description' => 'It becomes a draft again and members no longer see it.',
                'done' => 'Proposal withdrawn',
            ],
            'bring_into_force' => [
                'label' => 'Bring into force',
                'heading' => 'Bring into force',
                'replaces' => 'The version in force, «:name», will be repealed on this one\'s approval date.',
                'first' => 'It will be the version in force members read.',
                'submit' => 'Bring into force',
                'done' => 'Version in force',
            ],
            'repeal' => [
                'label' => 'Repeal',
                'heading' => 'Repeal without a replacement',
                'description' => 'It stops being in force with no other version taking its place. Members can still read it as repealed.',
                'submit' => 'Repeal',
                'done' => 'Version repealed',
            ],
            'record_as_repealed' => [
                'label' => 'Record as repealed',
                'heading' => 'Record an old version',
                'description' => 'To keep earlier versions of the rules: it is kept as repealed, with its dates, and the version in force does not change.',
                'submit' => 'Record',
                'done' => 'Version recorded as repealed',
            ],
            'delete' => [
                'description' => 'This version and its text are deleted. Only drafts and proposals can be deleted.',
            ],
        ],
    ],
];
