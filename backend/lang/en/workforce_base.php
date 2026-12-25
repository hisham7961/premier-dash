<?php

declare(strict_types=1);

/*
 * Why an office is closed, and what stood in the way of an act on one. Each piece keeps its own sentences in
 * `workforce_<piece>.php`.
 */
return [
    'not_saved' => 'Nothing was changed.',
    'not_found' => 'That was not found.',

    'closed' => [
        'off' => 'The workforce center is not turned on here. What was recorded in it is kept, and somebody who administers the center can turn it on.',
        'part_of_the_books' => 'You hold only some of the books behind this office. What is concluded in it rests on all of them, so it opens to whoever holds every one.',
        'not_permitted' => 'You may not open this office.',
        'not_there' => 'That was not found.',
    ],

    'problems' => [
        'not_permitted' => 'You may not do this for this office.',
        'center_is_off' => 'The workforce center is off for everybody. Turn it on first, and then for each office.',
        'office_is_off' => 'The office is off, so there is nothing to pause or stop in it.',
        'state_not_known' => 'An office is on, off, paused or stopped.',
        'say_why' => 'Say why the office is to rest. Whoever works in it will read it.',
        'say_why_it_goes_on' => 'Say why the stop is lifted. Whoever works in the office will read it.',
        'name_several_companies' => 'Name at least two companies for a group. They stay the same afterwards.',
        'name_the_group' => 'Give the group a name in Arabic and in English.',
    ],

    // What a record of an office is called where it stands. The same codes as in the database.
    'words' => [
        'office' => [
            'off' => 'Off',
            'on' => 'On',
            'paused' => 'Paused',
            'stopped' => 'Stopped at once',
        ],
        'employee' => [
            'dedicated' => 'Of one company',
            'shared' => 'Shared between companies',
            'group' => 'Of the group',
            'personal' => 'Personal assistant',
        ],
        'deployment' => [
            'draft' => 'Being prepared',
            'testing' => 'Being tested',
            'in_review' => 'Being reviewed',
            'approved' => 'Approved, not started',
            'active' => 'At work',
            'limited' => 'At work with limits',
            'suspended' => 'Suspended',
            'retired' => 'Retired',
        ],
        'version' => [
            'draft' => 'Being prepared',
            'testing' => 'Being tested',
            'in_review' => 'Being reviewed',
            'approved' => 'Approved',
            'refused' => 'Refused',
            'replaced' => 'Replaced by a later one',
        ],
        'part' => [
            'manager' => 'Manager',
            'reviewer' => 'Reviewer',
            'member' => 'Member',
            'expert' => 'Expert',
        ],
        'standing' => [
            'available' => 'Available',
            'busy' => 'Busy',
            'away' => 'Away',
            'off' => 'Not working',
        ],
        'stage' => [
            'requested' => 'Asked for',
            'draft' => 'Being written down',
            'planned' => 'Planned',
            'queued' => 'In the queue',
            'waiting' => 'Waiting for other work',
            'retry_scheduled' => 'Will be tried again',
            'reopened' => 'Opened again',
            'running' => 'Being done',
            'in_review' => 'Being reviewed',
            'stopping' => 'Being stopped',
            'needs_answer' => 'Waiting for an answer',
            'needs_approval' => 'Waiting for approval',
            'blocked' => 'Held up',
            'paused' => 'Paused',
            'failed' => 'Did not succeed',
            'completed' => 'Completed',
            'closed' => 'Closed',
            'cancelled' => 'Cancelled',
        ],
    ],
];
