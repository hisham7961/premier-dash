<?php

declare(strict_types=1);

/*
 * What every part of the strategic center says in the same words: why it is closed, what a profile lacks,
 * what a statement rests on. Each part keeps its own sentences in `strategy_<part>.php`.
 */
return [
    'not_saved' => 'Nothing was changed.',
    'not_found' => 'That was not found.',
    'not_a_public_page' => 'Give the full address of a page anybody can open, beginning with https://.',

    'closed' => [
        'strategy_is_off' => 'The strategic center is not turned on here. What was recorded in it is kept, and somebody who administers the center can turn it on.',
        'part_of_the_books' => 'You hold only some of the books of this company. What the center concludes rests on all of them, so it opens to whoever holds every one.',
        'name_the_companies' => 'Name the companies to put side by side, or ask for all of yours.',
    ],

    'problems' => [
        'words_hold_other_numbers' => 'The answer of the model held numbers it was not given, so it was not kept.',
        'nothing_changes' => 'These are the weights that hold already.',
        'every_part_a_weight' => 'Give every part of the score one weight, and no other.',
        'weight_out_of_range' => 'A weight is more than 0 and at most 1000.',
        'coverage_out_of_range' => 'The share that has to be known is between 0 and 100.',
        'other_weights_hold' => 'Other weights were approved in the meantime. Propose the change again on top of them.',
        'not_permitted' => 'You may not do this for this company.',
        'center_is_off' => 'The strategic center is off for everybody. Turn it on first, and then for each company.',
        'strategy_is_off' => 'The strategic center is off for this company, so nothing is approved in it now.',
        'state_moved' => 'What you were asked about has changed since. Read it again before you decide.',
        'unknown' => 'What this was asked about is not there any more.',
        'tasks_not_connected' => 'No task could be opened.',
    ],

    'standing' => [
        'verified_internal' => 'From the company’s own records',
        'owner_stated' => 'Stated by the company',
        'observed_public' => 'Seen on a public page',
        'inferred' => 'Concluded from other facts',
        'estimated' => 'Estimated',
        'unknown' => 'Not known',
        'conflicting' => 'Sources disagree',
    ],

    'confidence' => [
        'high' => 'High',
        'medium' => 'Medium',
        'low' => 'Low',
        'unknown' => 'Not known',
    ],

    // Why something is as sure as it is. A part adds its own beside these.
    'because' => [
        'own_records' => 'It comes from the company’s own records.',
        'several_sources' => 'Several sources that do not depend on each other say the same.',
        'one_source' => 'Only one source says it.',
        'sources_disagree' => 'The sources disagree.',
        'old' => 'What it rests on is old.',
        'inputs_missing' => 'Some of what it takes is not known.',
        'nothing_to_rest_on' => 'There is nothing yet to rest it on.',
    ],

    // Where an outside party stands.
    'party' => [
        'suggested' => 'Suggested',
        'confirmed' => 'Confirmed',
        'excluded' => 'Not followed',
        'rejected' => 'Not what it was taken for',
        'merged' => 'The same as another',
    ],

    // Why somebody who was found is not put into the book, or is looked at twice.
    'party_is_ours' => [
        'address' => 'This address is one of ours.',
        'number' => 'This number is ours.',
        'name' => 'This is our own name or one of our own brands.',
        'company' => 'This is :name, another of our companies.',
        'excluded' => 'The company profile leaves it out.',
        'withheld' => 'Somebody we know already, on grounds that are not open to you.',
        'only_named_like_it' => 'It has a name of ours and an address or number of its own. Somebody has to look whether it is ours.',
    ],
    'party_is_merged' => 'This party was joined to another one in the meantime. Decide about the one it was joined to.',
    'joined' => [
        'followed' => 'Parties that were joined with another and whose records came over: :count.',
        'left' => 'Parties that were joined with another and whose records could not come over: :count. It is tried again tomorrow.',
        'waits' => 'What is kept of :name has not come over to :other, with which it was joined. It is tried again every day.',
    ],
    'party_may_be' => [
        'same_site' => 'Both have the same site.',
        'same_name' => 'Both go by the same name.',
    ],

    'sections' => [
        'identity' => 'Identity',
        'activities' => 'Activities',
        'brands' => 'Brands',
        'offers' => 'Products and services',
        'markets' => 'Markets',
        'segments' => 'Customers',
        'channels' => 'Sales channels',
        'positioning' => 'Positioning',
        'goals' => 'Goals',
        'limits' => 'Limits',
        'exclusions' => 'Exclusions',
        'assets' => 'Digital assets',
        'aliases' => 'Other names',
        'operations' => 'How the company works',
    ],

    'gaps' => [
        'missing' => 'Nothing is written yet under “:section”.',
        'unknown' => 'Something under “:section” is marked as not known.',
        'conflicting' => 'Sources disagree on something under “:section”, and nobody has decided between them.',
        'withheld' => 'Something under “:section” is not open to you.',
    ],

    'readiness' => [
        'ready' => 'The profile says enough for this.',
        'exploratory' => 'The profile leaves things open, so the result is broad.',
        'missing' => 'The profile does not say enough for a result about this company.',
    ],

    'figures' => [
        'as_told' => ':text',
        'no_such_figure' => 'There is no figure of this name.',
        'only_now' => 'This is known only as it stands today, and not for days that have passed.',
        'read_back_to' => 'The books have been read back to :day only, so part of this period is missing.',
        'balance_since' => 'The books have been read back to :day only. What was open before then is missing here.',
        'of_one_of_its_books' => ':name: :text',
        'not_sure' => 'This figure was worked out from what is known, and part of it is not certain.',
        'not_cut_by_own_books' => 'These books are kept here as plain entries, which say nothing by product, customer or place.',
    ],

    'books' => [
        'not_connected' => 'The strategic center does not read the books of this company.',
        'not_added' => 'Its books stand in more than one Odoo account, so there is one figure for each and none for all of them.',
    ],

    'score' => [
        'states' => [
            'proposed' => 'Waits for approval',
            'adopted' => 'Approved',
            'refused' => 'Turned down',
            'withdrawn' => 'Taken back',
        ],
        'a_score' => 'Score',
        'nobody_said' => 'Nothing is known about this part.',
        'no_weight_yet' => 'It was added after these weights were approved. It does not count until somebody gives it a weight.',
        'too_little_known' => 'Only :coverage% of what counts is known, and at least :least% is needed for a score.',
        'not_compared' => [
            'only_one' => 'There is one score so far, so nothing to compare it with.',
            'one_has_no_value' => 'One of the last two scores has no value, because too little was known.',
            'other_weights' => 'The weights changed between the last two scores, so the two are not compared.',
            'other_parts' => 'Different parts were known at the last two times, so the two are not compared.',
            'withheld' => 'One of the last two scores rests on something that is not open to you, so the two are not compared.',
        ],
        'changes' => [
            'weight' => ':part: weight :now instead of :was',
            'coverage' => 'Share that has to be known: :now% instead of :was%',
        ],
    ],

    'law' => [
        'clear' => 'It was looked into, and nothing on record stands in the way.',
        'blocked' => 'Something on record stands in the way.',
        'partly_known' => 'Part of it is on record, and part is still open.',
        'not_researched' => 'Nobody has looked into this in the compliance center.',
        'not_permitted' => 'What the compliance center holds about this is not open to you.',
        'off' => 'The compliance center is turned off for this.',
    ],
];
