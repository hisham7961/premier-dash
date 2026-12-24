<?php

declare(strict_types=1);

/*
 * What every part of the strategic center says in the same words: why it is closed, what a profile lacks,
 * what a statement rests on. Each part keeps its own sentences in `strategy_<part>.php`.
 */
return [
    'not_saved' => 'Nothing was changed.',
    'not_found' => 'That was not found.',

    'closed' => [
        'strategy_is_off' => 'The strategic center is not turned on here. What was recorded in it is kept, and somebody who administers the center can turn it on.',
        'part_of_the_books' => 'You hold only some of the books of this company. What the center concludes rests on all of them, so it opens to whoever holds every one.',
        'name_the_companies' => 'Name the companies to put side by side, or ask for all of yours.',
    ],

    'problems' => [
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
        'excluded' => 'Not one of ours',
        'rejected' => 'Turned down',
        'merged' => 'The same as another',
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
        'not_read_yet' => 'The strategic center does not read this figure.',
    ],

    'books' => [
        'not_connected' => 'The strategic center does not read the books of this company.',
    ],

    'score' => [
        'nobody_said' => 'Nothing is known about this part.',
        'not_weighed_yet' => 'This has not been scored.',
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
