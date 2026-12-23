<?php

declare(strict_types=1);

/** Giving somebody a permission for named companies, and why it may be refused. */
return [
    'not_saved' => 'The permission was not given.',

    // What a page or a figure says when it is withheld for want of a permission.
    'missing' => [
        'altogether' => 'It needs the permission “:name”.',
        'for_all_of_these' => 'It needs the permission “:name” for every company shown here, and you hold it for some companies only.',
    ],

    'left_out_of_the_file' => 'Figures on tax are not in this file. They need the permission “:name”.',
    'tax_numbers_left_out' => 'Tax numbers and registrations with tax authorities are not in this file. They need the permission “:name”.',

    'reasons' => [
        'company_taken_away' => 'The company was taken away from this person.',
    ],

    'problems' => [
        'permission_not_given_by_company' => 'This permission always counts for every company its holder reaches. Give it with the role, or for the person.',
        'no_company_named' => 'Choose one company at least.',
        'purpose_too_short' => 'Say what the permission is for, in at least 10 characters.',
        'beginning_has_passed' => 'The first day has already passed. Leave it empty to begin now.',
        'end_has_passed' => 'The last day has already passed.',
        'ends_before_it_begins' => 'The last day is before the first.',
        'given_for_that_time_already' => 'This permission is given for part of that time already. End that one first, or let the new one begin now and take its place.',
        'an_owner_holds_everything' => 'This person is an owner and holds every permission for every company already.',
        'your_own_authority' => 'You cannot give a permission to yourself. Ask a colleague who may.',
        'account_is_switched_off' => 'This account is switched off. Switch it on before giving it a permission.',
        'engaged_and_not_given_authority' => 'This is an outside adviser\'s account. What it may do is set by its engagement, on the advisers page.',
        'held_for_every_company_already' => 'This person holds this permission for every company they reach. To keep it to some of them, switch it off for this person first and then give it here.',
        'company_not_theirs' => 'This person has no access to one of these companies. Give them the company first.',
        'only_an_owner_gives_this' => 'Only an owner gives this permission.',
        'not_yours_to_give' => 'You do not hold this permission for one of these companies, so you cannot give it there.',
        'longer_than_your_own' => 'You hold this permission yourself until an earlier day. You cannot give it for longer.',
        'reason_missing' => 'Say why the permission ends.',
        'already_ended' => 'This permission has already ended.',
    ],
];
