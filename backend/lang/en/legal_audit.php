<?php

declare(strict_types=1);

/*
 * What an audit of the past says about the duties of a year. It says what is on record and what is not,
 * and never that somebody kept or broke a law.
 */
return [
    // Why what is on record does not settle one.
    'reason' => [
        'a_return_was_turned_down' => 'A return was handed in and turned down, and nothing on record took its place.',
        'it_is_marked_as_done_and_nothing_shows_it' => 'Somebody marked it as done, and nothing on record shows it.',
        'somebody_closed_it_with_a_reason' => 'Somebody closed it and gave a reason, which stands on the duty itself.',
        'a_return_was_prepared_and_not_handed_in' => 'A return was prepared here, and nothing says that it was handed in.',
        'what_is_on_record_is_of_other_days' => 'What is on record is for other days, which only partly cover these.',
        'its_tax_is_on_record_without_a_return' => 'A payment or an assessment of this tax is on record for these days, and no return.',
        'it_was_ended_and_none_followed' => 'It was recorded as ended and none followed. Whether one was still needed is not known.',
        'what_decides_it_is_not_on_record' => 'Whether it was asked for turns on something that is not on record for that time.',
    ],

    // What a year could not be asked about.
    'gap' => [
        'no_rule_of_the_place_was_on_file' => 'No approved rule of :place about returns, renewals or registrations is on file for :days.',
        'the_place_is_switched_off' => ':place is switched off, so its rules were not put to this company.',
    ],

    'limits_are_kept_back' => 'Whether a registration limit was passed says how much was sold, so it is shown to whoever may see the sales of every company of this entity.',
    'registrations_are_kept_back' => 'Whether the company registered for a tax after passing a limit, or again after a registration ended, and on which day, is not said here.',
];
