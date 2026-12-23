<?php

declare(strict_types=1);

return [

    // The risk a confirmed party leads to. It names the party, so it is read by whoever may see names.
    'risk' => [
        'title' => 'Confirmed to be on a sanctions list: :name',
        'description' => ':who confirmed on :on that :name is the party listed as :listed, reference :reference, on the list of :list, dated :dated. '
            .'Nothing was stopped because of it: payments, deliveries and contracts go on until somebody here stops them. '
            .'Somebody has to find out what the law asks of the company now, and decide whether dealings with this party may go on.',
        'undated' => 'on a day nobody recorded',
    ],

    // Read by people who may not see who it is, so it names nobody.
    'notice' => [
        'title' => 'Somebody :whose deals with was confirmed to be on a sanctions list',
        'with_a_risk' => 'A risk about it is open and nobody is responsible for it yet. Nothing was stopped: payments, deliveries and contracts go on until somebody here stops them.',
        'without_a_risk' => 'No risk about it is on record yet. Open the comparison with the lists to see who it is and to record one. Nothing was stopped by the confirmation.',
    ],
];
