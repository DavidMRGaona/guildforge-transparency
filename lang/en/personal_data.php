<?php

declare(strict_types=1);

return [
    'requests' => [
        'label' => 'Requests to the board',
        'category' => 'The documents and information asked of the board, the details, when and the answer',
        'purpose' => 'Honouring the members\' right to the association\'s documentation and information',
        'record' => 'Request to the board',
        'fields' => [
            'document' => 'What was asked for',
            'purpose' => 'More details',
            'asked_at' => 'Asked on',
            'status' => 'Status',
            'response' => 'The board\'s answer',
            'answered_at' => 'Answered on',
        ],
        'no_answer' => 'No answer',
    ],
    // What whoever closes requests did: never whose request it was nor what it said
    'answered' => [
        'category' => 'The requests answered by whoever manages the portal: outcome and date',
        'purpose' => 'Knowing who on the board answered each request',
        'record' => 'Request answered',
        'fields' => [
            'status' => 'Outcome',
            'answered_at' => 'Date',
        ],
    ],
    'proposals' => [
        'label' => 'Proposals for the agenda',
        'category' => 'The items proposed to the board, why, for which assembly, when and the answer',
        'purpose' => 'Passing the members\' suggestions on to the board and answering them',
        'record' => 'Proposal for the agenda',
        'fields' => [
            'point' => 'Item proposed',
            'reason' => 'Reason',
            'assembly' => 'For',
            'sent_at' => 'Sent on',
            'status' => 'Status',
            'response' => 'The board\'s answer',
            'answered_at' => 'Answered on',
        ],
        'no_answer' => 'No answer',
        // What whoever closes proposals did: never whose proposal it was nor what it said
        'answered' => [
            'category' => 'The proposals answered by whoever manages the portal: outcome and date',
            'purpose' => 'Knowing who on the board answered each proposal',
            'record' => 'Proposal answered',
            'fields' => [
                'status' => 'Outcome',
                'answered_at' => 'Date',
            ],
        ],
    ],
    'board' => [
        'label' => 'Positions on the board of directors',
        'category' => 'The positions on the board, with the published name and their dates',
        'purpose' => 'Telling who makes up the board, to members or to anybody if the association makes it public, and keeping its history',
        'record' => 'Position on the board of directors',
        'fields' => [
            'position' => 'Position',
            'name' => 'Published name',
            'starts_on' => 'Start',
            'ends_on' => 'End',
        ],
        'erased_name' => 'Name erased',
        'erased' => [
            'name' => 'The name was erased when its period was over and cannot be written again.',
            'account' => 'No account can be linked to a position whose name was erased.',
        ],
        'pending' => [
            'column' => 'Waiting to be erased',
            'column_off' => 'Kept without an end date',
            'on' => 'This name will be erased on :date.',
            'next_sweep' => 'This name will be erased in the next daily run.',
            'no_end' => 'This name is waiting to be erased: the period counts from the end date, which is missing.',
            'unknown' => 'This name will be erased once the period in "Former members kept" is over.',
            'off' => 'This name is kept without an end date while the period "Former members kept" is switched off on the Privacy page. If it is switched on again, the name will be erased once the period is over, counted from the end date of the position. If it is already over, in the next daily run.',
            'off_no_end' => 'This name is kept without an end date while the period "Former members kept" is switched off on the Privacy page. If it is switched on again, the period will count from the end date, which is missing.',
            'decides' => 'This date decides when the name is erased. You can correct it until then. Once erased, the name cannot be recovered.',
        ],
        'erase_now' => [
            'label' => 'I understand that the name will be erased and cannot be recovered',
            'helper' => 'With this end date, the name will be erased in the next daily run.',
        ],
        'somebody_elses' => [
            'label' => 'The name is somebody else\'s',
            'helper' => 'Tick it only if you change who holds the position: the new name will not be erased. To fix a typo, leave it unticked.',
            'same_name' => 'Write the other person\'s name or untick this box.',
        ],
        // Read right after “Until <date>, if it were erased today.”
        'kept' => 'The association keeps the history of its board: the name stays for :count year after leaving the position.|The association keeps the history of its board: the name stays for :count years after leaving the position.',
        'kept_while_held' => 'This is the earliest possible date, the one that would apply if the position ended today. The association keeps the history of its board: the name stays while the position is held and for :count year after leaving it.|This is the earliest possible date, the one that would apply if the position ended today. The association keeps the history of its board: the name stays while the position is held and for :count years after leaving it.',
        // With the period switched off there is no date before it
        'kept_no_end' => 'The association keeps the history of its board and has decided to keep, without an end date, the name of everybody who holds or has held a position. If you want yours deleted, ask the association.',
    ],
];
