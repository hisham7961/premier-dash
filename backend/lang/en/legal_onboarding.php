<?php

declare(strict_types=1);

/** Entering a company, a part at a time. */
return [
    'not_saved' => 'Nothing was saved. Some of this needs another look.',
    'not_found' => 'Nobody has begun entering that company.',

    'ways' => [
        'in_odoo' => 'It runs on Odoo here',
        'without_odoo' => 'It is not on Odoo',
        'planned' => 'It does not exist yet',
        'brought_in' => 'Brought in from Odoo',
    ],

    'what' => [
        'in_odoo' => 'Choose the company in Odoo. That the two are one company is confirmed in a step of its own, by somebody else where there is one. Until then none of its figures are read here.',
        'without_odoo' => 'It is registered and its books are kept somewhere else. No Odoo company is made for it.',
        'planned' => 'It is being formed. It owes nothing here and becomes a registered company when the registrar\'s document is on file.',
    ],

    'problems' => [
        // Entering a company saves it the way any later change to it does, and is refused in the same words.
        ...(require __DIR__.'/legal_entities.php')['problems'],
    ],
];
