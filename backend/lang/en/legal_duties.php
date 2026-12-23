<?php

declare(strict_types=1);

/** A duty somebody adds to a company, by hand or off a list it keeps. */
return [
    'not_saved' => 'The duty was not added. Some of this needs another look.',
    'not_found' => 'That company was not found.',

    'problems' => [
        'missing' => 'This is needed.',
        'unknown' => 'Nothing you can open matches this.',
        'too_long' => 'This is longer than what is kept here.',
        'not_read' => 'This could not be read. Fill it in again.',
        'not_on_the_list' => 'Choose one from the list.',
        'not_a_date' => 'Write the date as 2026-01-31.',
        'already_recorded' => 'This duty is on record already, so it was not added a second time.',
        'begins_with_an_event' => 'This duty begins with something that happens. Put that on the company\'s record, and the duty follows from it.',
        'no_such_period' => 'This rule has no period of this name.',
        'not_in_force_then' => 'No approved version of this rule was the law in that period.',
        'the_place_is_switched_off' => 'This place is switched off, so no duty is made from its rules. Switch it on first, or add the duty by its own name.',
        'not_settled' => 'Two approved versions of this rule claim the same dates, so which of them is the law is not settled.',
        'no_period_could_be_placed' => 'Nobody has recorded when the company\'s financial year opens, so this period cannot be placed.',
        'nobody_recorded_when_its_periods_begin' => 'The authority gave this registration periods of its own, and nobody has recorded a day one of them begins. Record that day on the registration first.',
        'follows_from_the_rule' => 'The date of this duty follows from its rule. Leave this empty.',
        'needs_the_paper' => 'A date is taken with the document that states it. Choose the document, or leave the date out.',
        'states_a_date' => 'Write the date this document states, or leave the document out.',
    ],

    // How a duty came to be on record.
    'came' => [
        'found_by_a_rule' => 'Found by a rule',
        'added_by_a_person' => 'Added by hand',
        'came_with_a_list' => 'Came with a list the company keeps',
        'read_off_a_record' => 'Read off a document or a licence on record',
        'added_and_found_by_a_rule_since' => 'Added by hand first, and found by a rule since',
    ],

    // Why a duty was closed where nobody closed it.
    'closed' => [
        'did_not_happen' => 'The record it began with was replaced or taken back.',
        'other_periods' => 'Its return is asked for in other periods now.',
        'not_asked_then' => 'By the law and the records as they stand now, it was not asked for then.',
    ],

    // Where the period of a return comes from, when it is not from the rule.
    'period_given' => [
        'month' => 'The authority asks this company for a return every month.',
        'two_months' => 'The authority asks this company for a return every two months.',
        'quarter' => 'The authority asks this company for a return every three months.',
        'four_months' => 'The authority asks this company for a return every four months.',
        'half_year' => 'The authority asks this company for a return every six months.',
        'year' => 'The authority asks this company for a return every year.',
        'days' => 'The authority asks this company for a return every :days days.',
        'on_the_registration' => 'That is written on its registration, and it goes before what the rule says of everybody.',
        'no_first_day' => 'Nobody has recorded a day one of its periods begins, so these days are supposed and no due date is counted from them. Record that day on the registration.',
    ],
];
