<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| The exchange rates an authority publishes, and the day whose rate a limit is compared at
|--------------------------------------------------------------------------
*/

return [
    'not_saved' => 'Nothing was saved. The reasons are below.',
    'not_found' => 'There is no such list of exchange rates here.',

    'rate_on' => ':of = :in on :from',
    'rate_over' => ':of = :in from :from to :to',

    'states' => [
        'proposed' => 'Waiting for a decision',
        'approved' => 'In use',
        'refused' => 'Refused',
        'withdrawn' => 'Taken back',
    ],

    'problems' => [
        'it_was_decided_on' => 'This list was already decided on, so it stays as it is. Take it back and record another.',
        'it_is_not_in_use' => 'This list is not in use, so there is nothing to take back.',
        'there_is_no_such_text' => 'The text you chose is not on record. Choose one of the texts on this page.',
        'the_text_is_of_another_place' => 'The text you chose was published for another place. Choose one of this place or of a place it belongs to.',
        'its_text_is_not_accepted' => 'The text these rates were read from is not accepted. Accept it on the page of its source first.',
        'nobody_compared_its_text' => 'Nobody has compared the text these rates were read from with the original. Compare it on the page of its source first.',
        'a_rate_is_between_two_currencies' => 'A rate is between two different currencies. One of these names the same currency twice.',
        'it_ends_before_it_begins' => 'The rate of :pair from :day ends before it begins. Correct its last day.',
        'two_rates_for_one_day' => 'The list has two rates of :pair for :day. Keep the one that holds on that day.',
        'another_list_has_that_day' => 'Another list in use has a rate of :pair for :day. Take that list back first, or leave the day out of this one.',
    ],

    // Where a rate cannot be found, what was looked for.
    'whose' => 'The approved rule takes the exchange rates the authority publishes, so a rate from the books is not used in their place. Record them on the page of the place.',

    // A forecast has no rate of a day that has not come.
    'months_to_come_at' => 'For the months to come, the rate of :day is taken.',

    // What a scenario supposes has no days of its own.
    'supposed_at' => 'A limit whose rule names an exchange rate is compared in its own currency. What is supposed has no day of its own yet, so the rate of :day is taken.',
    'supposed_comes_to' => 'In the currency of the limit, what is supposed comes to :amount.',

    'converted' => [
        'on_the_day' => 'Each amount is brought into the currency of the limit at the exchange rate of its own day.',
        'period_end' => 'The total is brought into the currency of the limit at the exchange rate of the last day of the period.',
        'named_day' => 'The total is brought into the currency of the limit at the exchange rate of :day, the day the rule names.',
        'authority_on_the_day' => 'Each amount is brought into the currency of the limit at the rate the authority publishes for its own day.',
        'authority_period_end' => 'The total is brought into the currency of the limit at the rate the authority publishes for the last day of the period.',
        'authority_named_day' => 'The total is brought into the currency of the limit at the rate the authority publishes for :day, the day the rule names.',
    ],
];
