<?php

declare(strict_types=1);

/** Giving somebody a permission for named companies, and why it may be refused. */
return [
    'not_saved' => 'The permission was not given.',

    // What a page or a figure says when it is withheld for want of a permission.
    'missing' => [
        'altogether' => 'It needs the permission “:name”.',
        'for_all_of_these' => 'It needs the permission “:name” for every company shown here, and you hold it for some companies only.',
        'several' => 'It needs these permissions, for every company shown here: :names.',
    ],

    'left_out_of_the_file' => 'Figures on tax are not in this file. They need the permission “:name”.',
    'amounts_left_out' => 'The amounts are not in this file. They need the permission “:name”.',
    'tax_numbers_left_out' => 'Tax numbers and registrations with tax authorities are not in this file. They need the permission “:name”.',

    'reasons' => [
        'company_taken_away' => 'The company was taken away from this person.',
    ],

    // The pages of the people and of the roles: what somebody wanted to do, then why they may not.
    'people' => [
        'switched_off_account_has_it' => 'An account that was switched off already has this. Restore that account from the list, or enter something else.',
        'give' => [
            'permission_not_held' => 'You can only grant permissions you hold yourself.',
            'only_an_owner_gives_this' => 'Only an owner gives the permission “:name”.',
        ],
        'role' => [
            'role_beyond_your_own' => 'You can only give somebody a role that holds no more than you do.',
            'only_an_owner_gives_this' => 'This role holds the permission “:name”, which only an owner gives. Ask the owner to assign it.',
        ],
        'company' => [
            'company_not_held' => 'You can only give access to companies you hold yourself. Ask the owner.',
        ],
        'password' => [
            'role_beyond_your_own' => 'This account holds a role that holds more than you do. Ask the owner.',
            'permission_not_held' => 'This account holds a permission you do not, so you cannot set its password. Ask the owner.',
            'only_an_owner_gives_this' => 'This account holds the permission “:name”, which only an owner gives. Only an owner can set its password.',
            'outside_account' => 'This is an outside adviser\'s account. Only an owner can set its password.',
            'reaches_more_than_you' => 'This account reaches a company or a legal entity that you do not. Only an owner can set its password.',
        ],
        'restore' => [
            'role_beyond_your_own' => 'This account holds a role that holds more than you do. Ask the owner.',
            'permission_not_held' => 'This account holds a permission you do not, so you cannot bring it back. Ask the owner.',
            'only_an_owner_gives_this' => 'This account holds the permission “:name”, which only an owner gives. Only an owner can bring it back.',
            'outside_account' => 'This is an outside adviser\'s account. Only an owner can bring it back.',
            'reaches_more_than_you' => 'This account reaches a company or a legal entity that you do not. Only an owner can bring it back.',
        ],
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
        'is_being_let_back_in' => 'This person is being let back into their account now. Give them the permission once that is over.',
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
