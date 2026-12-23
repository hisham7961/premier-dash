<?php

declare(strict_types=1);

/*
 * Forms of company, as the approved rules of a place describe them.
 */
return [
    // Whether what a study intends to hold from abroad could be held in this form.
    'answer' => [
        'fits' => 'The share you intend is within the limit.',
        'above_the_limit' => 'The share you intend is above the limit.',
        'wants_a_local_partner' => 'It needs a partner from the place, so you could not hold all of it.',
        'not_said' => 'No approved rule says how much of it may be held from abroad.',
        'not_from_abroad' => 'The owners are from the place, so a limit on ownership from abroad is not about them.',
        'owners_are_mixed' => 'Some owners are from the place and some are not. How much each would hold is not part of this study.',
    ],

    // Where an authority is known from.
    'authority_standing' => [
        'named_in_an_accepted_text' => 'Named in an accepted text',
        'text_not_accepted' => 'The text it is named in is not accepted',
        'no_text_named' => 'No text recorded',
    ],
];
