<?php

declare(strict_types=1);

// An act outside the platform that a review of the file found to be wanted.
return [
    'task' => [
        'title' => ':act: :about',
        'detail' => [
            'send_a_letter' => 'Somebody approved taking this up. Write the answer and have the exact letter approved. Nothing has been sent.',
            'submit_a_filing' => 'Somebody approved taking this up. Prepare the filing, have the exact file approved and hand it in. Nothing has been handed in.',
            'pay' => 'Somebody approved taking this up. Have the exact sum and the payee approved, and pay from the bank. Nothing has been paid.',
            'sign_a_contract' => 'Somebody approved taking this up. Have the exact version approved and signed. Nothing has been signed.',
            'act_for_the_company' => 'Somebody approved taking this up. Do it with the authority and put the proof on file. Nothing has been done.',
            'share_a_document' => 'Somebody approved taking this up. Choose the papers and have what goes out approved. Nothing has been shared.',
            'change_the_books' => 'Somebody approved asking for this to be put right in Odoo. Nothing here changes it.',
        ],
    ],
    'work' => [
        'due' => [
            'title' => ':what, :period (:place)',
            'detail' => 'A review of the file put this on the list because the duty falls due or is late. Prepare what it asks for, have it approved, hand it in outside and record it with the receipt.',
        ],
        'to_register' => [
            'title' => 'Registration after a limit was passed: :what (:place)',
            'detail' => 'A review of the file put this on the list because a registration limit was passed and the last day to register is near or over. Look at the duty, register with the authority outside, and record the registration with its paper.',
        ],
        'undecided' => [
            'title' => 'Find out whether this applies: :what (:place)',
            'detail' => 'A review of the file could not tell whether this rule applies. The duty says which facts are missing. Record them, and it is judged again.',
        ],
    ],
    'about' => [
        'duty' => ':what, :period',
        'registration' => ':what, ends :day',
        'letter' => 'letter :number, to be answered by :day',
        'contract' => 'contract :number, still a draft',
        'papers' => 'papers an adviser asked for, request :number',
        'finding' => 'audit finding :number in the books',
        'something' => 'a record that is not here any more',
    ],
];
