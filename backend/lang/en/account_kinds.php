<?php

declare(strict_types=1);

/* What is said about the kind of an expense account where Odoo does not say it. */
return [
    'not_saved' => 'Nothing was changed.',
    'not_found' => 'This account, or what was proposed for it, was not found.',
    'waits' => 'It does not count yet. Somebody else has to approve it.',
    'note' => 'Odoo gives no kind for these accounts. The amount stays in the net profit and stands beside the operating expenses until a kind is approved. If Odoo says the kind later, what Odoo says counts.',

    'state' => [
        'proposed' => 'Waiting for approval',
        'approved' => 'Approved',
        'refused' => 'Not approved',
        'replaced' => 'Replaced',
        'withdrawn' => 'Taken back',
    ],
    'replaced_because' => [
        'classification' => 'Another kind was approved for some of its days.',
        'source' => 'Odoo says the kind of this account itself now.',
    ],

    'problems' => [
        'no_kind_stands_on_these_days' => 'No kind is approved for this account on these days, so there is none to take back.',
        'odoo_says_the_kind_itself' => 'Odoo says what kind of expense this account is for, and what Odoo says counts.',
        'some_of_these_days_are_closed' => 'Some of these days are in a period whose close was approved. Choose days after it, or reopen the period first.',
        'a_change_is_already_waiting' => 'A kind was proposed for this account already and waits for approval.',
        'changed_since_it_was_asked' => 'What was proposed has been decided or changed since. Look at it as it stands now.',
    ],
];
