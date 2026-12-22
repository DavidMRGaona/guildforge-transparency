<?php

declare(strict_types=1);

return [
    'requests' => [
        'label' => 'Requests for documentation',
        'category' => 'The documents asked of the board, what for, when and the answer',
        'purpose' => 'Honouring the members\' right to see the association\'s documentation',
        'record' => 'Request for documentation',
        'fields' => [
            'document' => 'Document',
            'purpose' => 'What for',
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
    'board' => [
        'label' => 'Positions on the board of directors',
        'category' => 'The positions on the board, with the published name and their dates',
        'purpose' => 'Telling members who makes up the board and keeping its history',
        'record' => 'Position on the board of directors',
        'fields' => [
            'position' => 'Position',
            'name' => 'Published name',
            'starts_on' => 'Start',
            'ends_on' => 'End',
        ],
        'erased_name' => 'Name erased',
        // Read right after “Until <date>, if it were erased today.”
        'kept' => 'The association keeps the history of its board: the name stays for :count year after leaving the position.|The association keeps the history of its board: the name stays for :count years after leaving the position.',
        'kept_while_held' => 'This is the earliest possible date, the one that would apply if the position ended today. The association keeps the history of its board: the name stays while the position is held and for :count year after leaving it.|This is the earliest possible date, the one that would apply if the position ended today. The association keeps the history of its board: the name stays while the position is held and for :count years after leaving it.',
    ],
];
