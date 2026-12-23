<?php

declare(strict_types=1);

/** Giving somebody direct access to one legal entity's records, and why it may be refused. */
return [
    'kind' => [
        'colleague' => 'Somebody who works here',
        'advisor' => 'An adviser from outside the business',
    ],

    'problem' => [
        'kind_unknown' => 'Say whether this person works here or advises from outside.',
        'purpose_too_short' => 'Say what the access is for, in at least 10 characters.',
        'end_has_passed' => 'The last day has already passed.',
        'advisor_needs_an_end' => 'Access for somebody outside the business needs a last day.',
        'end_too_far_away' => 'The last day is further away than access from outside may last. Choose an earlier one and extend it when it is needed.',
        'kind_not_yours_to_give' => 'Your permissions do not cover giving this kind of access.',
        'not_yours_to_hand_on' => 'Your own access to this entity was given to you as an adviser, so you cannot give it to somebody else.',
        'longer_than_your_own' => 'Your own access to this entity ends earlier. You cannot give access that outlasts it.',
        'nobody_signs_in_with_that' => 'No active account signs in with that name. The account has to exist first.',
        'an_owner_reaches_everything' => 'This person is an owner and already reaches every entity.',
        'your_own_access' => 'You cannot change your own access. Ask a colleague who may.',
        'is_being_let_back_in' => 'This person is being let back into their account now. Give them the access once that is over.',
        'already_through_a_company' => 'This person already reaches the entity through a company they hold. Taking that company away has to be enough to end it, so no second access is given.',
        'engaged_and_not_let_in' => 'This is an outside adviser\'s account. Engage them on the advisers page, which also records what for and what it opens.',
        'reason_missing' => 'Say why the access ends.',
        'already_ended' => 'This access has already ended.',
    ],
];
