<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| What a business does, where, and what that brings with it
|--------------------------------------------------------------------------
|
| Why an activity or a market could not be saved, and the two notes that keep a short list from
| reading as a complete one. Each sentence is one a person acts on.
|
*/

return [
    'not_saved' => 'This was not saved. The reasons are listed.',
    'not_found' => 'That record was not found among the ones you can open.',

    'what_is_listed' => 'These are the requirements this platform has approved rules for. A country or an activity with none has not been researched, which does not mean that nothing applies.',
    'approved_is_not_complete' => 'Approved means that at least one rule about the activity was reviewed and is in force. It does not mean that every rule of that country has been read.',

    'problems' => [
        'the_kind_is_not_one_of_ours' => 'Choose what you are recording from the list.',
        'choose_an_activity_from_the_list' => 'Choose the activity from the list. A rule finds an activity by its name on that list, so one typed by hand would never be read.',
        'something_required_is_missing' => 'Something needed is missing. Choose the activity, or give the country.',
        'the_country_is_not_a_code' => 'Give the country as its two-letter code.',
        'the_region_is_not_on_the_register' => 'That region is not on the register of places. Leave it empty, or have the region added first.',
        'not_in_that_country' => 'That region is in another country than the one given. Choose one inside it, or leave the region empty.',
        'it_is_already_on_record_for_that_date' => 'This is already on record for that date. End the earlier one first if its dates have changed.',
        'it_is_already_confirmed' => 'This has already been confirmed.',
        'say_what_it_was_checked_against' => 'Say what you checked it against, such as the licence and its number. A rule relies on this.',
        'it_has_already_ended' => 'This has already ended.',
        'it_ended_before_it_began' => 'The last day is before the first one.',
    ],
];
