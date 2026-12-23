<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| A profit taxed in more than one place
|--------------------------------------------------------------------------
|
| What somebody records about one place for a period, and what an approved rule makes of it. The words
| of `measure` stand inside a sentence, after "by" or in a list.
|
*/

return [
    'not_saved' => 'Nothing was saved. The reasons are listed.',
    'not_found' => 'That figure is not on record.',

    'measure' => [
        'profit' => 'the profit earned there',
        'sales' => 'sales',
        'wages' => 'wages',
        'property' => 'property',
        'people' => 'the number of people',
    ],

    // The same as a list and a form name them.
    'label' => [
        'profit' => 'Profit earned there',
        'sales' => 'Sales',
        'wages' => 'Wages',
        'property' => 'Property',
        'people' => 'People employed',
    ],

    // What the approved rule of a place says, for whoever records the figures it asks for.
    'says' => [
        'whole_profit' => 'The whole profit is taxed here.',
        'own_result' => 'What was earned here is taxed here, and nothing else.',
        'before_adjustments' => 'The profit in the books is divided by :measures. The adjustments for tax are then made to the part that is taxed here.',
        'after_adjustments' => 'The profit is divided by :measures, once the adjustments for tax have been made to all of it.',
        'alone' => ':measure',
        'weighed' => ':measure (:weight of :parts)',
    ],

    // Why nothing says how much of the profit a place taxes.
    'no_rule' => [
        'abroad' => 'No approved rule says how much of the profit is taxed here.',
        'one_of_several' => 'No approved rule says how the profit is divided between this place and the others of the same country.',
        'taxes_the_whole' => 'No approved rule divides the profit here, so the whole of it is taxed.',
        'taxes_nothing' => 'No approved rule states a tax on profit here.',
    ],

    'problems' => [
        'not_these_books' => 'These books are not verified as belonging to this legal entity.',
        'currency_not_said' => 'Nothing says which currency this company keeps its books in. Record it on the company’s page first.',
        'not_a_place' => 'That place is not on record.',
        'already_recorded' => 'This was already recorded for this place and period. Correct that figure instead of adding another.',
        'no_longer_stands' => 'Somebody has corrected or taken out this figure in the meantime. Read it again first.',
        'the_whole_profit_is_in_the_books' => 'The whole profit is read from the books. Give only what was earned in this place.',
        'needs_the_whole' => 'Give the total for all places together as well. Without it the share of this place is not known.',
        'below_nought' => 'Only a profit can be below nought.',
        'more_than_the_whole' => 'What is in this place cannot be more than the total for all places.',
        'more_decimals_than_the_currency_has' => 'The amount has more decimal places than the currency of these books.',
        'people_to_two_places' => 'A number of people has two decimal places at most.',
        'a_correction_says_why' => 'Say why the figure is corrected.',
    ],
];
