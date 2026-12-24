<?php

declare(strict_types=1);

/*
 * Looking on the web for where the law of a place is published, and what somebody makes of what turns up.
 */
return [
    'not_saved' => 'Nothing was changed.',

    'state' => [
        'waiting' => 'Waiting its turn',
        'running' => 'Searching',
        'done' => 'Finished',
        'stopped' => 'Stopped',
    ],

    'why' => [
        'at_the_limit' => 'The spending limit of the assistant does not cover a search, so nothing was looked for.',
        'no_spending_limit' => 'No spending limit of the assistant applied to whoever asked, so nothing was looked for.',
        'research_stands_still' => 'All research on the web was paused when its turn came, so nothing was looked for.',
        'no_model_connected' => 'The assistant was no longer connected when its turn came.',
        'no_model_that_searches' => 'No model that searches the web was allowed to be asked any more.',
        'no_answer' => 'The model did not answer, so nothing was found.',
        'it_did_not_search' => 'The model named pages without returning one it had searched, so none of them was kept. Whoever administers the assistant can check that its provider searches the web for it.',
        'the_company_does_not_want_it' => 'The company it was asked for no longer wants it looked for or paid for, so nothing was looked for.',
        'place_switched_off' => 'This place was switched off before its turn came, so nothing was looked for.',
        'cut_off' => 'The work was cut off before anything was written down.',
        'not_allowed_any_more' => 'Whoever asked may no longer ask for this, so nothing was looked for.',
        'paid_research_is_off' => 'Paid research was switched off before its turn came.',
    ],

    'left_out' => [
        'only_in_its_words' => 'Written by the model and not returned by the search',
        'not_an_address' => 'Not an address anybody could open',
        'only_forwards' => 'Leads on to a page whose own address was not given',
        'beyond_the_first' => 'More than one search keeps',
    ],

    'find' => [
        'proposed' => 'Waiting for a decision',
        'taken_up' => 'Entered',
        'set_aside' => 'Set aside',
        'removed' => 'Entered, and removed since',
    ],

    'problems' => [
        'the_company_does_not_want_it' => 'This company’s own settings leave this place or subject out.',
        'paid_research_is_off' => 'Paid research is switched off. Whoever keeps the settings of the centre can switch it on.',
        'no_model_connected' => 'The assistant is not connected to any model.',
        'no_model_that_searches' => 'None of the models connected is recorded as one that searches the web.',
        'no_price_for_a_search' => 'What a web search costs is not recorded for the model, so no spending limit could hold it.',
        'no_spending_limit' => 'No spending limit of the assistant applies to you. A search is only made under one.',
        'research_stands_still' => 'All research on the web is paused, so nothing is searched until somebody lets it go on.',
        'searched_already' => 'This subject is being looked for already. What turns up appears here.',
        'taken_up_already' => 'Somebody has entered this one already.',
    ],
];
